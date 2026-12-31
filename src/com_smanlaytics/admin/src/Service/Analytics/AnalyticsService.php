<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics;

use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Reads stored analytics for dashboards, charts and reports.
 *
 * Values are combined according to what they measure (the metric kind stored with each value):
 *
 * - counter (impressions, reactions, views …): summed over the days of the range;
 * - gauge (followers …): the latest value in the range; growth is the last minus the first value;
 * - unique (reach …): the average daily value, because daily unique counts cannot be added up;
 * - ratio (rates): never combined across accounts or days.
 *
 * Totals across accounts are only formed for normalized metrics ("core.*"); each total says how many
 * accounts contributed, so a total is never presented as covering accounts that do not report it.
 * Paid (advertising) values are left out unless the filter includes them.
 *
 * @since  0.10.0
 */
final class AnalyticsService
{
    /**
     * Metric kinds whose values can be combined into totals.
     */
    private const COMBINABLE = ['counter', 'gauge', 'unique'];

    /**
     * @param   (\Closure(string): mixed)|null           $cacheGet    Returns the cached string, or false.
     * @param   (\Closure(string, string): mixed)|null   $cachePut
     * @param   (\Closure(): mixed)|null                 $cacheClear
     */
    /**
     * Results of this request.
     *
     * @var array<string, array<mixed>>
     */
    private array $memory = [];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly ?\Closure $cacheGet = null,
        private readonly ?\Closure $cachePut = null,
        private readonly ?\Closure $cacheClear = null
    ) {
    }

    /**
     * Discards cached results; called whenever stored analytics change.
     */
    public function flush(): void
    {
        $this->memory = [];

        if ($this->cacheClear !== null) {
            ($this->cacheClear)();
        }
    }

    /**
     * Accounts the filter covers (connected accounts only; unpublished accounts keep their history).
     *
     * "provider" is the social platform the account belongs to (its network), so an ad account is
     * grouped, filtered and coloured together with the platform's organic accounts.
     *
     * @return  array<int, array{id: int, provider: string, name: string, timezone: string, currency: string, campaign_days: int}>
     */
    public function accounts(AnalyticsFilter $filter): array
    {
        return $this->remember('accounts', $filter, [], function () use ($filter): array {
            $pending = 'pending';
            $query   = $this->db->createQuery()
                ->select($this->db->quoteName(['id', 'network', 'name', 'timezone', 'currency', 'params']))
                ->from($this->db->quoteName('#__smanlaytics_accounts'))
                ->where($this->db->quoteName('status') . ' <> :pending')
                ->bind(':pending', $pending)
                ->order($this->db->quoteName('network') . ', ' . $this->db->quoteName('name'));

            if ($filter->providers) {
                $query->whereIn($this->db->quoteName('network'), $filter->providers, ParameterType::STRING);
            }

            if ($filter->accountIds) {
                $query->whereIn($this->db->quoteName('id'), $filter->accountIds);
            }

            $accounts = [];

            foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
                $accounts[(int) $row->id] = [
                    'id'       => (int) $row->id,
                    'provider' => (string) $row->network,
                    'name'     => (string) $row->name,
                    'timezone' => (string) $row->timezone,
                    'currency' => (string) $row->currency,
                    'campaign_days' => (int) (json_decode((string) $row->params, true)['campaign_days'] ?? 0),
                ];
            }

            return $accounts;
        });
    }

    /**
     * Metrics stored for the covered accounts in the range.
     *
     * @return  list<array{key: string, kind: string, origin: string, accounts: int}>
     */
    public function metrics(AnalyticsFilter $filter): array
    {
        return $this->remember('metrics', $filter, [], function () use ($filter): array {
            $query = $this->metricQuery($filter);

            if ($query === null) {
                return [];
            }

            $query->select([
                $this->db->quoteName('metric_key'),
                $this->db->quoteName('kind'),
                $this->db->quoteName('origin'),
                'COUNT(DISTINCT ' . $this->db->quoteName('account_id') . ') AS ' . $this->db->quoteName('accounts'),
            ])
                ->group($this->db->quoteName(['metric_key', 'kind', 'origin']))
                ->order($this->db->quoteName('metric_key'));

            return array_map(static fn (object $r): array => [
                'key'      => (string) $r->metric_key,
                'kind'     => (string) $r->kind,
                'origin'   => (string) $r->origin,
                'accounts' => (int) $r->accounts,
            ], $this->db->setQuery($query)->loadObjectList());
        });
    }

    /**
     * Per account and metric: the combined value for the range.
     *
     * @param   list<string>  $keys  Empty: every metric.
     *
     * @return  array<int, array<string, array{kind: string, origin: string, value: float, first: float, last: float, points: int}>>
     */
    public function perAccount(AnalyticsFilter $filter, array $keys = []): array
    {
        return $this->remember('perAccount', $filter, $keys, function () use ($filter, $keys): array {
            $query = $this->metricQuery($filter, $keys);

            if ($query === null) {
                return [];
            }

            $query->select($this->db->quoteName(['account_id', 'metric_key', 'metric_date', 'value', 'kind', 'origin']))
                ->order($this->db->quoteName(['account_id', 'metric_key', 'metric_date']));

            $result = [];

            foreach ($this->rows($query) as $row) {
                $account = (int) $row->account_id;
                $key     = (string) $row->metric_key;
                $value   = (float) $row->value;

                if (!isset($result[$account][$key])) {
                    $result[$account][$key] = [
                        'kind'   => (string) $row->kind,
                        'origin' => (string) $row->origin,
                        'value'  => 0.0,
                        'first'  => $value,
                        'last'   => $value,
                        'points' => 0,
                        'sum'    => 0.0,
                    ];
                }

                $entry           = &$result[$account][$key];
                $entry['last']   = $value;
                $entry['points']++;
                $entry['sum']   += $value;
                unset($entry);
            }

            foreach ($result as &$metrics) {
                foreach ($metrics as &$m) {
                    $m['value'] = match ($m['kind']) {
                        'counter' => $m['sum'],
                        'gauge'   => $m['last'],
                        'unique'  => $m['sum'] / max(1, $m['points']),
                        default   => $m['last'],
                    };
                    unset($m['sum']);
                }
                unset($m);
            }
            unset($metrics);

            return $result;
        });
    }

    /**
     * Totals across the covered accounts, for normalized metrics only.
     *
     * @return  array<string, array{kind: string, value: float, accounts: int, growth: float|null, growthAccounts: int}>
     */
    public function totals(AnalyticsFilter $filter): array
    {
        $totals = [];

        foreach ($this->perAccount($filter) as $metrics) {
            foreach ($metrics as $key => $m) {
                if (!str_starts_with($key, 'core.') || !\in_array($m['kind'], self::COMBINABLE, true)) {
                    continue;
                }

                $totals[$key] ??= ['kind' => $m['kind'], 'value' => 0.0, 'accounts' => 0, 'growth' => null, 'growthAccounts' => 0];
                $totals[$key]['value'] += $m['value'];
                $totals[$key]['accounts']++;

                if ($m['kind'] === 'gauge' && $m['points'] >= 2) {
                    $totals[$key]['growth'] = ($totals[$key]['growth'] ?? 0.0) + ($m['last'] - $m['first']);
                    $totals[$key]['growthAccounts']++;
                }
            }
        }

        ksort($totals);

        return $totals;
    }

    /**
     * Engagement rate: engagements divided by impressions, over the accounts that report both.
     *
     * @return  array{rate: float, accounts: int}|null
     */
    public function engagementRate(AnalyticsFilter $filter): ?array
    {
        $engagements = 0.0;
        $impressions = 0.0;
        $accounts    = 0;

        foreach ($this->perAccount($filter, ['core.engagements', 'core.impressions']) as $metrics) {
            if (isset($metrics['core.engagements'], $metrics['core.impressions']) && $metrics['core.impressions']['value'] > 0) {
                $engagements += $metrics['core.engagements']['value'];
                $impressions += $metrics['core.impressions']['value'];
                $accounts++;
            }
        }

        return $accounts > 0 ? ['rate' => $engagements / $impressions, 'accounts' => $accounts] : null;
    }

    /**
     * One metric per platform: the combined value and the number of accounts reporting it.
     *
     * @return  array<string, array{value: float, accounts: int}>
     */
    public function byPlatform(AnalyticsFilter $filter, string $key): array
    {
        $accounts = $this->accounts($filter);
        $result   = [];

        foreach ($this->perAccount($filter, [$key]) as $accountId => $metrics) {
            if (!isset($metrics[$key], $accounts[$accountId]) || !\in_array($metrics[$key]['kind'], self::COMBINABLE, true)) {
                continue;
            }

            $provider = $accounts[$accountId]['provider'];
            $result[$provider] ??= ['value' => 0.0, 'accounts' => 0];
            $result[$provider]['value'] += $metrics[$key]['value'];
            $result[$provider]['accounts']++;
        }

        arsort($result);

        return $result;
    }

    /**
     * Daily values of one metric, grouped by platform, by account or as one total line.
     *
     * Gauges (followers) are carried forward per account between snapshots, so a group's line does
     * not dip on a day one account was not synchronised; before an account's first value in the range
     * it contributes nothing. Ratios are only returned per account.
     *
     * @return  array{dates: list<string>, kind: string, series: array<string, array{label: string, provider: string, values: list<float|null>}>}
     */
    public function series(AnalyticsFilter $filter, string $key, string $groupBy = 'platform'): array
    {
        return $this->remember('series', $filter, [$key, $groupBy], function () use ($filter, $key, $groupBy): array {
            $dates = [];

            for ($d = $filter->start; $d <= $filter->end; $d = $d->modify('+1 day')) {
                $dates[] = $d->format('Y-m-d');
            }

            $empty    = ['dates' => $dates, 'kind' => '', 'series' => []];
            $accounts = $this->accounts($filter);
            $query    = $this->metricQuery($filter, [$key]);

            if ($query === null) {
                return $empty;
            }

            $query->select($this->db->quoteName(['account_id', 'metric_date', 'value', 'kind']));

            $byAccount = [];
            $kind      = '';

            foreach ($this->rows($query) as $row) {
                $byAccount[(int) $row->account_id][substr((string) $row->metric_date, 0, 10)] = (float) $row->value;
                $kind = (string) $row->kind;
            }

            if (!$byAccount) {
                return $empty;
            }

            // Rates cannot be combined, and money only within one currency.
            if ($kind === 'ratio' || (self::isMoney($key) && !$this->sameCurrency($accounts, array_keys($byAccount)))) {
                $groupBy = 'account';
            }

            $series  = [];
            $members = [];
            $counted = [];

            foreach ($byAccount as $accountId => $values) {
                if (!isset($accounts[$accountId])) {
                    continue;
                }

                $account = $accounts[$accountId];
                [$group, $label] = match ($groupBy) {
                    'account' => ['a' . $accountId, $account['name']],
                    'total'   => ['total', ''],
                    default   => [$account['provider'], $account['provider']],
                };

                $series[$group] ??= [
                    'label'    => $label,
                    'provider' => $groupBy === 'total' ? '' : $account['provider'],
                    'values'   => array_fill(0, \count($dates), null),
                ];
                $carry = null;
                $members[$group] = ($members[$group] ?? 0) + 1;

                foreach ($dates as $i => $date) {
                    $value = $values[$date] ?? null;

                    if ($kind === 'gauge') {
                        $value = $value ?? $carry;
                        $carry = $value;
                    }

                    if ($value !== null) {
                        $series[$group]['values'][$i] = ($series[$group]['values'][$i] ?? 0.0) + $value;
                        $counted[$group][$i]          = ($counted[$group][$i] ?? 0) + 1;
                    }
                }
            }

            // A level (followers) of several accounts is only a total once all of them have a value.
            // Before that the line would jump on the day another account starts reporting.
            if ($kind === 'gauge') {
                foreach ($series as $group => $data) {
                    foreach ($data['values'] as $i => $value) {
                        if ($value !== null && ($counted[$group][$i] ?? 0) < ($members[$group] ?? 0)) {
                            $series[$group]['values'][$i] = null;
                        }
                    }
                }
            }

            ksort($series);

            return ['dates' => $dates, 'kind' => $kind, 'series' => $series];
        });
    }

    /**
     * Posts published in the range, ranked by the latest stored value of one metric.
     *
     * @return  list<array{id: int, title: string, permalink: string, post_type: string, published_at: string,
     *                     provider: string, account: string, value: float}>
     */
    public function topPosts(AnalyticsFilter $filter, string $key, int $limit = 10): array
    {
        return $this->remember('topPosts', $filter, [$key, $limit], function () use ($filter, $key, $limit): array {
            $accountIds = array_keys($this->accounts($filter));

            if (!$accountIds) {
                return [];
            }

            // published_at is stored in UTC; the period is in the administrator's time zone.
            $utc    = new \DateTimeZone('UTC');
            $from   = $filter->start->setTime(0, 0)->setTimezone($utc)->format('Y-m-d H:i:s');
            $to     = $filter->end->modify('+1 day')->setTime(0, 0)->setTimezone($utc)->format('Y-m-d H:i:s');
            $latest = $this->db->createQuery()
                ->select([$this->db->quoteName('post_id'), $this->maxAs('capture_date', 'captured')])
                ->from($this->db->quoteName('#__smanlaytics_post_metrics'))
                ->where($this->db->quoteName('metric_key') . ' = :key1')
                // Only the posts in question; the table holds every capture of every account.
                ->where($this->db->quoteName('post_id') . ' IN (SELECT ' . $this->db->quoteName('id')
                    . ' FROM ' . $this->db->quoteName('#__smanlaytics_posts')
                    . ' WHERE ' . $this->db->quoteName('account_id') . ' IN (' . implode(',', array_map('intval', $accountIds)) . ')'
                    . ' AND ' . $this->db->quoteName('published_at') . ' >= ' . $this->db->quote($from)
                    . ' AND ' . $this->db->quoteName('published_at') . ' < ' . $this->db->quote($to) . ')')
                ->group($this->db->quoteName('post_id'));

            $query = $this->db->createQuery()
                ->select([
                    $this->db->quoteName('p.id'),
                    $this->db->quoteName('p.title'),
                    $this->db->quoteName('p.permalink'),
                    $this->db->quoteName('p.post_type'),
                    $this->db->quoteName('p.published_at'),
                    $this->db->quoteName('a.network', 'provider'),
                    $this->db->quoteName('a.name', 'account'),
                    $this->db->quoteName('pm.value'),
                ])
                ->from($this->db->quoteName('#__smanlaytics_posts', 'p'))
                ->join('INNER', $this->db->quoteName('#__smanlaytics_accounts', 'a'), $this->equals('a.id', 'p.account_id'))
                ->join('INNER', '(' . $latest . ') ' . $this->db->quoteName('l'), $this->equals('l.post_id', 'p.id'))
                ->join(
                    'INNER',
                    $this->db->quoteName('#__smanlaytics_post_metrics', 'pm'),
                    $this->db->quoteName('pm.post_id') . ' = ' . $this->db->quoteName('p.id')
                        . ' AND ' . $this->db->quoteName('pm.capture_date') . ' = ' . $this->db->quoteName('l.captured')
                        . ' AND ' . $this->db->quoteName('pm.metric_key') . ' = :key2'
                )
                ->whereIn($this->db->quoteName('p.account_id'), $accountIds)
                ->where($this->db->quoteName('p.post_type') . ' <> ' . $this->db->quote('campaign'))
                ->where($this->db->quoteName('p.published_at') . ' >= :from')
                ->where($this->db->quoteName('p.published_at') . ' < :to')
                ->order($this->db->quoteName('pm.value') . ' DESC')
                ->bind(':key1', $key)
                ->bind(':key2', $key)
                ->bind(':from', $from)
                ->bind(':to', $to)
                ->setLimit(max(1, min(100, $limit)));

            return array_map(static fn (object $r): array => [
                'id'           => (int) $r->id,
                'title'        => (string) $r->title,
                'permalink'    => (string) $r->permalink,
                'post_type'    => (string) $r->post_type,
                'published_at' => (string) $r->published_at,
                'provider'     => (string) $r->provider,
                'account'      => (string) $r->account,
                'value'        => (float) $r->value,
            ], $this->db->setQuery($query)->loadObjectList());
        });
    }

    /**
     * Ad campaigns of the covered accounts with their latest stored totals, newest first. "days" is the number of
     * recent days the totals cover, or 0 for the whole campaign.
     *
     * @return  list<array{id: int, name: string, started: string, account_id: int, provider: string, account: string,
     *                     currency: string, days: int, metrics: array<string, float>}>
     */
    public function campaigns(AnalyticsFilter $filter, int $limit = 100): array
    {
        return $this->remember('campaigns', $filter, [$limit], function () use ($filter, $limit): array {
            $accounts = $this->accounts($filter);

            if (!$accounts) {
                return [];
            }

            $type  = 'campaign';
            $query = $this->db->createQuery()
                ->select($this->db->quoteName(['id', 'account_id', 'title', 'published_at']))
                ->from($this->db->quoteName('#__smanlaytics_posts'))
                ->whereIn($this->db->quoteName('account_id'), array_keys($accounts))
                ->where($this->db->quoteName('post_type') . ' = :type')
                // Campaigns that never ran on this platform have no figures here.
                ->where('EXISTS (SELECT 1 FROM ' . $this->db->quoteName('#__smanlaytics_post_metrics', 'pm')
                    . ' WHERE ' . $this->db->quoteName('pm.post_id') . ' = ' . $this->db->quoteName('#__smanlaytics_posts.id') . ')')
                ->bind(':type', $type)
                ->order($this->db->quoteName('published_at') . ' DESC, ' . $this->db->quoteName('id') . ' DESC')
                ->setLimit(max(1, min(500, $limit)));

            $campaigns = [];

            foreach ($this->db->setQuery($query)->loadObjectList() as $r) {
                $account = $accounts[(int) $r->account_id];

                $campaigns[(int) $r->id] = [
                    'id'         => (int) $r->id,
                    'name'       => (string) $r->title,
                    'started'    => substr((string) $r->published_at, 0, 10),
                    'account_id' => (int) $r->account_id,
                    'provider'   => $account['provider'],
                    'account'    => $account['name'],
                    'currency'   => $account['currency'],
                    'days'       => $account['campaign_days'],
                    'metrics'    => [],
                ];
            }

            if (!$campaigns) {
                return [];
            }

            $lastSync = $this->lastSyncDates(array_keys($accounts));

            // Only each campaign's latest capture. The IDs are integers, so they need no binding in both parts.
            $ids    = implode(',', array_keys($campaigns));
            $latest = $this->db->createQuery()
                ->select([$this->db->quoteName('post_id'), $this->maxAs('capture_date', 'captured')])
                ->from($this->db->quoteName('#__smanlaytics_post_metrics'))
                ->where($this->db->quoteName('post_id') . ' IN (' . $ids . ')')
                ->group($this->db->quoteName('post_id'));
            $query  = $this->db->createQuery()
                ->select($this->db->quoteName(['pm.post_id', 'pm.metric_key', 'pm.value', 'pm.capture_date']))
                ->from('(' . $latest . ') ' . $this->db->quoteName('l'))
                ->join(
                    'INNER',
                    $this->db->quoteName('#__smanlaytics_post_metrics', 'pm'),
                    $this->equals('pm.post_id', 'l.post_id') . ' AND ' . $this->equals('pm.capture_date', 'l.captured')
                );

            foreach ($this->rows($query) as $r) {
                $campaign = $campaigns[(int) $r->post_id];

                // "Last 90 days" must not show an old total when the last synchronisation got none.
                if ($campaign['days'] > 0 && substr((string) $r->capture_date, 0, 10) < ($lastSync[$campaign['account_id']] ?? '')) {
                    continue;
                }

                $campaigns[(int) $r->post_id]['metrics'][(string) $r->metric_key] = (float) $r->value;
            }

            return array_values($campaigns);
        });
    }

    /**
     * Day before the last successful synchronisation, per account. One day of tolerance, because figures
     * are dated in the account's time zone and a long synchronisation can pass midnight.
     *
     * @param   list<int>  $accountIds
     *
     * @return  array<int, string>
     */
    private function lastSyncDates(array $accountIds): array
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'last_success_at']))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->whereIn($this->db->quoteName('id'), $accountIds);
        $dates = [];

        foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
            if ($row->last_success_at) {
                $synced                = new \DateTimeImmutable((string) $row->last_success_at, new \DateTimeZone('UTC'));
                $dates[(int) $row->id] = $synced->modify('-1 day')->format('Y-m-d');
            }
        }

        return $dates;
    }

    /**
     * Whether a metric is an amount of money, in the currency of its account.
     */
    public static function isMoney(string $key): bool
    {
        return \in_array($key, ['ads.spend', 'ads.conversion_value'], true);
    }

    /**
     * @param   array<int, array{currency: string}>  $accounts
     * @param   list<int>                            $ids
     */
    private function sameCurrency(array $accounts, array $ids): bool
    {
        $currencies = [];

        foreach ($ids as $id) {
            if (isset($accounts[$id])) {
                $currencies[$accounts[$id]['currency']] = true;
            }
        }

        // Accounts without a known currency can only stand alone.
        return \count($currencies) <= 1 && (!isset($currencies['']) || \count($ids) <= 1);
    }

    /**
     * Post metrics stored for posts of the covered accounts.
     *
     * @return  list<string>
     */
    public function postMetricKeys(AnalyticsFilter $filter): array
    {
        return $this->remember('postMetricKeys', $filter, [], function () use ($filter): array {
            $accountIds = array_keys($this->accounts($filter));

            if (!$accountIds) {
                return [];
            }

            $query = $this->db->createQuery()
                ->select('DISTINCT ' . $this->db->quoteName('pm.metric_key'))
                ->from($this->db->quoteName('#__smanlaytics_post_metrics', 'pm'))
                ->join('INNER', $this->db->quoteName('#__smanlaytics_posts', 'p'), $this->equals('p.id', 'pm.post_id'))
                ->whereIn($this->db->quoteName('p.account_id'), $accountIds)
                ->where($this->db->quoteName('p.post_type') . ' <> ' . $this->db->quote('campaign'))
                ->order($this->db->quoteName('pm.metric_key'));

            return array_values(array_map('strval', $this->db->setQuery($query)->loadColumn()));
        });
    }

    /**
     * The latest audience breakdown of each covered account for the range (captured by the day after its end).
     *
     * @return  array<int, array{captured: string, rows: list<array{dimension: string, value: string, metric: string, amount: float}>}>
     */
    public function audience(AnalyticsFilter $filter): array
    {
        return $this->remember('audience', $filter, [], function () use ($filter): array {
            $accountIds = array_keys($this->accounts($filter));

            if (!$accountIds) {
                return [];
            }

            // A breakdown captured on day D describes the platform's data up to D - 1 (synchronisation
            // asks for complete days), so a period ending on day E uses captures up to E + 1.
            $end    = $filter->end->modify('+1 day')->format('Y-m-d');
            $latest = $this->db->createQuery()
                ->select([$this->db->quoteName('account_id'), $this->maxAs('capture_date', 'captured')])
                ->from($this->db->quoteName('#__smanlaytics_audience'))
                ->where($this->db->quoteName('capture_date') . ' <= :end')
                // Integers inlined: bound values of a subquery are lost when it is embedded as text.
                ->where($this->db->quoteName('account_id') . ' IN (' . implode(',', array_map('intval', $accountIds)) . ')')
                ->group($this->db->quoteName('account_id'));

            $query = $this->db->createQuery()
                ->select($this->db->quoteName(['au.account_id', 'au.capture_date', 'au.dimension', 'au.dim_value', 'au.metric_key', 'au.value']))
                ->from($this->db->quoteName('#__smanlaytics_audience', 'au'))
                ->join(
                    'INNER',
                    '(' . $latest . ') ' . $this->db->quoteName('l'),
                    $this->db->quoteName('l.account_id') . ' = ' . $this->db->quoteName('au.account_id')
                        . ' AND ' . $this->db->quoteName('l.captured') . ' = ' . $this->db->quoteName('au.capture_date')
                )
                ->order(implode(', ', $this->db->quoteName(['au.account_id', 'au.dimension', 'au.metric_key'])))
                ->order($this->db->quoteName('au.value') . ' DESC')
                ->bind(':end', $end);

            $result = [];

            foreach ($this->db->setQuery($query)->loadObjectList() as $r) {
                $id = (int) $r->account_id;
                $result[$id] ??= ['captured' => substr((string) $r->capture_date, 0, 10), 'rows' => []];
                $result[$id]['rows'][] = [
                    'dimension' => (string) $r->dimension,
                    'value'     => (string) $r->dim_value,
                    'metric'    => (string) $r->metric_key,
                    'amount'    => (float) $r->value,
                ];
            }

            return $result;
        });
    }

    /**
     * Daily values in long format (date, account, metric, value), for exports.
     *
     * @return  \Generator<int, object>
     */
    public function dailyRows(AnalyticsFilter $filter): \Generator
    {
        $query = $this->metricQuery($filter);

        if ($query === null) {
            return;
        }

        $query->select($this->db->quoteName(['metric_date', 'account_id', 'metric_key', 'value', 'kind', 'origin']))
            ->order($this->db->quoteName(['metric_date', 'account_id', 'metric_key']));

        yield from $this->rows($query);
    }

    /**
     * Base query on the daily metrics of the covered accounts in the range; null if no account is covered.
     *
     * @param   list<string>  $keys
     */
    private function metricQuery(AnalyticsFilter $filter, array $keys = []): ?QueryInterface
    {
        $accountIds = array_keys($this->accounts($filter));

        if (!$accountIds) {
            return null;
        }

        $start = $filter->startDate();
        $end   = $filter->endDate();
        $query = $this->db->createQuery()
            ->from($this->db->quoteName('#__smanlaytics_metrics_daily'))
            ->whereIn($this->db->quoteName('account_id'), $accountIds)
            ->where($this->db->quoteName('metric_date') . ' >= :start')
            ->where($this->db->quoteName('metric_date') . ' <= :end')
            ->bind(':start', $start)
            ->bind(':end', $end);

        if ($keys) {
            $query->whereIn($this->db->quoteName('metric_key'), $keys, ParameterType::STRING);
        }

        if (!$filter->includePaid) {
            $organic = 'organic';
            $query->where($this->db->quoteName('origin') . ' = :organic')->bind(':organic', $organic);
        }

        return $query;
    }

    private function maxAs(string $column, string $alias): string
    {
        return 'MAX(' . $this->db->quoteName($column) . ') AS ' . $this->db->quoteName($alias);
    }

    private function equals(string $left, string $right): string
    {
        return $this->db->quoteName($left) . ' = ' . $this->db->quoteName($right);
    }

    /**
     * Rows of a query, streamed where the driver supports it (large exports stay out of memory).
     *
     * @return  iterable<object>
     */
    private function rows(QueryInterface $query): iterable
    {
        $this->db->setQuery($query);

        return $this->db instanceof DatabaseDriver ? $this->db->getIterator() : $this->db->loadObjectList();
    }

    /**
     * Returns a result computed earlier in this request or, when caching is on, a cached one; otherwise computes it.
     *
     * @template T of array
     *
     * @param   array<mixed>     $args
     * @param   callable(): T    $compute
     *
     * @return  T
     */
    private function remember(string $name, AnalyticsFilter $filter, array $args, callable $compute): array
    {
        $id = $name . '.' . sha1($filter->key() . '|' . json_encode($args));

        if (isset($this->memory[$id])) {
            return $this->memory[$id];
        }

        // Custom ranges are not written to the cache: their number has no limit.
        if ($this->cacheGet === null || $this->cachePut === null || $filter->preset === 'custom') {
            return $this->memory[$id] = $compute();
        }

        $cached = ($this->cacheGet)($id);

        if (\is_string($cached)) {
            $data = json_decode($cached, true);

            if (\is_array($data)) {
                return $this->memory[$id] = $data;
            }
        }

        $data = $compute();
        ($this->cachePut)($id, (string) json_encode($data, JSON_PRESERVE_ZERO_FRACTION));

        return $this->memory[$id] = $data;
    }
}
