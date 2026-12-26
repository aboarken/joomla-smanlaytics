<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics;

use Joomla\CMS\Language\Text;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Builds report content as titled tables. The same tables feed the printable page, CSV and Excel,
 * so every format shows the same figures.
 *
 * Cells hold raw values (numbers stay numbers); the printable page formats them.
 *
 * @since  0.10.0
 */
final class ReportBuilder
{
    public const TYPES = ['overview', 'comparison', 'account', 'engagement', 'growth', 'advertising'];

    /**
     * Report periods and the date preset each uses. Daily: yesterday; weekly: the last 7 days;
     * monthly: the last calendar month.
     */
    public const PERIODS = ['daily', 'weekly', 'monthly', 'last30', 'last90', 'custom'];

    private const PERIOD_PRESETS = [
        'daily'   => 'yesterday',
        'weekly'  => 'last7',
        'monthly' => 'last_month',
        'last30'  => 'last30',
        'last90'  => 'last90',
        'custom'  => 'custom',
    ];

    private const ENGAGEMENT_KEYS = ['core.engagements', 'core.reactions', 'core.comments', 'core.shares', 'core.saves'];

    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    /**
     * The filter a saved report covers right now.
     *
     * @param   array<string, mixed>  $config
     */
    public static function filterFor(string $period, array $config, \DateTimeZone $timezone, ?\DateTimeImmutable $now = null): AnalyticsFilter
    {
        $preset = self::PERIOD_PRESETS[$period] ?? 'last30';
        [$start, $end, $used] = DateRangePresets::resolve($preset, (string) ($config['from'] ?? ''), (string) ($config['to'] ?? ''), $timezone, $now);
        $provider = (string) ($config['provider'] ?? '');
        $account  = (int) ($config['account'] ?? 0);

        return new AnalyticsFilter(
            $start,
            $end,
            $provider !== '' ? [$provider] : [],
            $account > 0 ? [$account] : [],
            !empty($config['include_paid']),
            $used
        );
    }

    /**
     * @return  list<array{title: string, head: list<string>, rows: list<list<string|int|float|null>>, kinds?: list<string>}>
     */
    public function build(string $type, AnalyticsFilter $filter): array
    {
        return match ($type) {
            'comparison' => [$this->platformMatrix($filter)],
            'account'    => [$this->accountMatrix($filter)],
            'engagement' => [
                $this->summary($filter, self::ENGAGEMENT_KEYS),
                $this->engagementRate($filter),
                $this->daily($filter, self::ENGAGEMENT_KEYS),
            ],
            'growth'     => [$this->growth($filter), $this->daily($filter, ['core.followers'], 'platform')],
            'advertising' => $this->advertising($filter),
            default      => [$this->summary($filter), $this->platformMatrix($filter), $this->topPosts($filter)],
        };
    }

    /**
     * Every stored value in long format, for data exports. Rows are produced one at a time.
     *
     * @return  array{title: string, head: list<string>, rows: iterable<list<string|int|float|null>>}
     */
    public function dailyLong(AnalyticsFilter $filter): array
    {
        return [
            'title' => Text::_('COM_SMANLAYTICS_REPORT_SECTION_DAILY_DATA'),
            'head'  => [
                Text::_('COM_SMANLAYTICS_HEADING_DATE'),
                Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'),
                Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'),
                Text::_('COM_SMANLAYTICS_HEADING_METRIC_KEY'),
                Text::_('COM_SMANLAYTICS_HEADING_METRIC'),
                Text::_('COM_SMANLAYTICS_HEADING_VALUE'),
                Text::_('COM_SMANLAYTICS_HEADING_KIND'),
                Text::_('COM_SMANLAYTICS_HEADING_ORIGIN'),
                Text::_('COM_SMANLAYTICS_HEADING_CURRENCY'),
            ],
            'rows'  => $this->dailyLongRows($filter),
        ];
    }

    /**
     * @return  \Generator<int, list<string|float>>
     */
    private function dailyLongRows(AnalyticsFilter $filter): \Generator
    {
        $accounts  = $this->analytics->accounts($filter);
        $platforms = [];
        $labels    = [];

        foreach ($this->analytics->dailyRows($filter) as $r) {
            $account = $accounts[(int) $r->account_id] ?? null;

            if ($account === null) {
                continue;
            }

            $key = (string) $r->metric_key;

            yield [
                substr((string) $r->metric_date, 0, 10),
                $platforms[$account['provider']] ??= Presentation::platformLabel($account['provider']),
                $account['name'],
                $key,
                $labels[$key] ??= Presentation::metricLabel($key),
                (float) $r->value,
                (string) $r->kind,
                (string) $r->origin,
                AnalyticsService::isMoney($key) ? $account['currency'] : '',
            ];
        }
    }

    /**
     * Totals of normalized metrics.
     *
     * @param   list<string>  $only
     *
     * @return  array{title: string, head: list<string>, rows: list<list<string|int|float|null>>, kinds: list<string>}
     */
    private function summary(AnalyticsFilter $filter, array $only = []): array
    {
        $totals   = $this->analytics->totals($filter);
        $accounts = \count($this->analytics->accounts($filter));
        $keys     = array_values(array_unique(array_merge(array_intersect(Presentation::CORE_ORDER, array_keys($totals)), array_keys($totals))));
        $rows     = [];
        $kinds    = [];

        foreach ($keys as $key) {
            if ($only && !\in_array($key, $only, true)) {
                continue;
            }

            $t       = $totals[$key];
            $rows[]  = [
                Presentation::metricLabel($key),
                Presentation::aggregateLabel($t['kind']),
                $t['value'],
                $t['accounts'] . ' / ' . $accounts,
                $t['growth'],
            ];
            $kinds[] = $t['kind'];
        }

        return [
            'title' => Text::_('COM_SMANLAYTICS_REPORT_SECTION_SUMMARY'),
            'head'  => [
                Text::_('COM_SMANLAYTICS_HEADING_METRIC'),
                Text::_('COM_SMANLAYTICS_HEADING_AGGREGATE'),
                Text::_('COM_SMANLAYTICS_HEADING_VALUE'),
                Text::_('COM_SMANLAYTICS_HEADING_ACCOUNTS_REPORTING'),
                Text::_('COM_SMANLAYTICS_HEADING_GROWTH'),
            ],
            'rows'  => $rows,
            'kinds' => $kinds,
        ];
    }

    /**
     * Platforms × normalized metrics.
     *
     * @return  array{title: string, head: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function platformMatrix(AnalyticsFilter $filter): array
    {
        $keys = array_values(array_intersect(Presentation::CORE_ORDER, array_keys($this->analytics->totals($filter))));
        $data = [];

        foreach ($keys as $key) {
            foreach ($this->analytics->byPlatform($filter, $key) as $provider => $entry) {
                $data[$provider][$key] = $entry['value'];
            }
        }

        ksort($data);
        $rows = [];

        foreach ($data as $provider => $values) {
            $row = [Presentation::platformLabel($provider)];

            foreach ($keys as $key) {
                $row[] = $values[$key] ?? null;
            }

            $rows[] = $row;
        }

        return [
            'title' => Text::_('COM_SMANLAYTICS_REPORT_SECTION_BY_PLATFORM'),
            'head'  => array_merge([Text::_('COM_SMANLAYTICS_HEADING_PLATFORM')], array_map([Presentation::class, 'metricLabel'], $keys)),
            'rows'  => $rows,
        ];
    }

    /**
     * Accounts × normalized metrics.
     *
     * @return  array{title: string, head: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function accountMatrix(AnalyticsFilter $filter): array
    {
        $accounts   = $this->analytics->accounts($filter);
        $perAccount = $this->analytics->perAccount($filter);
        $keys       = array_values(array_intersect(Presentation::CORE_ORDER, array_keys($this->analytics->totals($filter))));
        $rows       = [];

        foreach ($accounts as $id => $account) {
            if (!isset($perAccount[$id])) {
                continue;
            }

            $row = [$account['name'], Presentation::platformLabel($account['provider'])];

            foreach ($keys as $key) {
                $row[] = isset($perAccount[$id][$key]) ? $perAccount[$id][$key]['value'] : null;
            }

            $rows[] = $row;
        }

        return [
            'title' => Text::_('COM_SMANLAYTICS_REPORT_SECTION_BY_ACCOUNT'),
            'head'  => array_merge(
                [Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'), Text::_('COM_SMANLAYTICS_HEADING_PLATFORM')],
                array_map([Presentation::class, 'metricLabel'], $keys)
            ),
            'rows'  => $rows,
        ];
    }

    /**
     * @return  array{title: string, head: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function engagementRate(AnalyticsFilter $filter): array
    {
        $rate = $this->analytics->engagementRate($filter);

        return [
            'title' => Text::_('COM_SMANLAYTICS_KPI_ENGAGEMENT_RATE'),
            'head'  => [
                Text::_('COM_SMANLAYTICS_HEADING_METRIC'),
                Text::_('COM_SMANLAYTICS_HEADING_VALUE'),
                Text::_('COM_SMANLAYTICS_HEADING_ACCOUNTS_REPORTING'),
            ],
            'rows'  => $rate === null ? [] : [
                [Text::_('COM_SMANLAYTICS_KPI_ENGAGEMENT_RATE'), Presentation::percent($rate['rate']), $rate['accounts']],
            ],
        ];
    }

    /**
     * Follower change per account: first and last value in the range.
     *
     * @return  array{title: string, head: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function growth(AnalyticsFilter $filter): array
    {
        $accounts = $this->analytics->accounts($filter);
        $rows     = [];

        foreach ($this->analytics->perAccount($filter, ['core.followers']) as $id => $metrics) {
            if (!isset($metrics['core.followers'], $accounts[$id])) {
                continue;
            }

            $m      = $metrics['core.followers'];
            $rows[] = [
                $accounts[$id]['name'],
                Presentation::platformLabel($accounts[$id]['provider']),
                $m['first'],
                $m['last'],
                $m['points'] >= 2 ? $m['last'] - $m['first'] : null,
            ];
        }

        return [
            'title' => Text::_('COM_SMANLAYTICS_REPORT_SECTION_GROWTH'),
            'head'  => [
                Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'),
                Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'),
                Text::_('COM_SMANLAYTICS_HEADING_FIRST'),
                Text::_('COM_SMANLAYTICS_HEADING_LAST'),
                Text::_('COM_SMANLAYTICS_HEADING_GROWTH'),
            ],
            'rows'  => $rows,
        ];
    }

    /**
     * Dates × metrics (totals across accounts), or dates × platforms for one metric.
     *
     * @param   list<string>  $keys
     *
     * @return  array{title: string, head: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function daily(AnalyticsFilter $filter, array $keys, string $groupBy = 'total'): array
    {
        $columns = [];
        $head    = [Text::_('COM_SMANLAYTICS_HEADING_DATE')];
        $dates   = [];

        foreach ($keys as $key) {
            $series = $this->analytics->series($filter, $key, $groupBy);
            $dates  = $series['dates'];

            foreach ($series['series'] as $group => $s) {
                $columns[] = $s['values'];
                $head[]    = $groupBy === 'total' ? Presentation::metricLabel($key) : Presentation::platformLabel((string) $s['provider']);
            }
        }

        $rows = [];

        foreach ($dates as $i => $date) {
            $row = [$date];

            foreach ($columns as $values) {
                $row[] = $values[$i];
            }

            $rows[] = $row;
        }

        return ['title' => Text::_('COM_SMANLAYTICS_REPORT_SECTION_DAILY'), 'head' => $head, 'rows' => $columns ? $rows : []];
    }

    /**
     * @return  array{title: string, head: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function topPosts(AnalyticsFilter $filter): array
    {
        $keys = $this->analytics->postMetricKeys($filter);
        $key  = current(array_intersect(['core.video_views', 'core.views', 'core.impressions', 'core.reactions'], $keys)) ?: ($keys[0] ?? '');
        $rows = [];

        if ($key !== '') {
            foreach ($this->analytics->topPosts($filter, $key, 20) as $post) {
                $rows[] = [
                    $post['title'],
                    Presentation::platformLabel($post['provider']),
                    $post['account'],
                    substr($post['published_at'], 0, 10),
                    $post['value'],
                    $post['permalink'],
                ];
            }
        }

        return [
            'title' => Text::sprintf('COM_SMANLAYTICS_TOP_POSTS', $key !== '' ? Presentation::metricLabel($key) : ''),
            'head'  => [
                Text::_('COM_SMANLAYTICS_HEADING_POST'),
                Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'),
                Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'),
                Text::_('COM_SMANLAYTICS_HEADING_PUBLISHED'),
                $key !== '' ? Presentation::metricLabel($key) : Text::_('COM_SMANLAYTICS_HEADING_VALUE'),
                Text::_('COM_SMANLAYTICS_HEADING_LINK'),
            ],
            'rows'  => $rows,
        ];
    }

    /**
     * Organic and paid per platform, spend per currency, ad accounts and campaigns.
     *
     * @return  list<array{title: string, head: list<string>, rows: list<list<string|int|float|null>>}>
     */
    private function advertising(AnalyticsFilter $filter): array
    {
        $ads      = new AdvertisingService($this->analytics);
        $platform = [];

        foreach ($ads->byPlatform($filter) as $provider => $sides) {
            foreach (AdvertisingService::COMPARED as $key) {
                if (isset($sides['organic'][$key]) || isset($sides['paid'][$key])) {
                    $platform[] = [
                        Presentation::platformLabel($provider),
                        Presentation::metricLabel($key),
                        $sides['organic'][$key] ?? null,
                        $sides['paid'][$key] ?? null,
                    ];
                }
            }
        }

        $rate     = static fn (?float $v): ?string => $v === null ? null : Presentation::percent($v);
        $round    = static fn (?float $v): ?float => $v === null ? null : round($v, 2);
        $figures  = static fn (array $r): array => [
            $r['metrics']['ads.spend'] ?? null,
            $r['metrics']['core.impressions'] ?? null,
            $r['metrics']['core.clicks'] ?? null,
            $rate($r['ctr']),
            $round($r['cpc']),
            $round($r['cpm']),
            $r['metrics']['ads.conversions'] ?? null,
        ];
        $head     = array_map([Text::class, '_'], [
            'COM_SMANLAYTICS_METRIC_ADS_SPEND',
            'COM_SMANLAYTICS_METRIC_CORE_IMPRESSIONS',
            'COM_SMANLAYTICS_METRIC_CORE_CLICKS',
            'COM_SMANLAYTICS_ADS_CTR',
            'COM_SMANLAYTICS_ADS_CPC',
            'COM_SMANLAYTICS_ADS_CPM',
            'COM_SMANLAYTICS_METRIC_ADS_CONVERSIONS',
        ]);
        $period   = static fn (int $days): string => $days > 0
            ? Text::sprintf('COM_SMANLAYTICS_ADS_LAST_DAYS', $days)
            : Text::_('COM_SMANLAYTICS_ADS_SINCE_START');
        $currency = [];
        $account  = [];
        $campaign = [];

        foreach ($ads->byCurrency($filter) as $code => $r) {
            $currency[] = array_merge([str_starts_with($code, '#') ? '?' : $code, $r['accounts']], $figures($r));
        }

        foreach ($ads->byAccount($filter) as $r) {
            $account[] = array_merge([$r['name'], Presentation::platformLabel($r['provider']), $r['currency']], $figures($r));
        }

        foreach ($this->analytics->campaigns(AdvertisingService::withPaid($filter)) as $c) {
            $campaign[] = array_merge(
                [$c['name'], Presentation::platformLabel($c['provider']), $c['account'], $c['started'], $period($c['days']), $c['currency']],
                $figures($c + AdvertisingService::rates($c['metrics']))
            );
        }

        $label = static fn (string ...$keys): array => array_map([Text::class, '_'], $keys);

        return [
            [
                'title' => Text::_('COM_SMANLAYTICS_ADS_SECTION_COMPARE'),
                'head'  => $label(
                    'COM_SMANLAYTICS_HEADING_PLATFORM',
                    'COM_SMANLAYTICS_HEADING_METRIC',
                    'COM_SMANLAYTICS_ORIGIN_ORGANIC',
                    'COM_SMANLAYTICS_ORIGIN_PAID'
                ),
                'rows'  => $platform,
            ],
            [
                'title' => Text::_('COM_SMANLAYTICS_ADS_SECTION_CURRENCY'),
                'head'  => array_merge($label('COM_SMANLAYTICS_HEADING_CURRENCY', 'COM_SMANLAYTICS_HEADING_ACCOUNTS'), $head),
                'rows'  => $currency,
            ],
            [
                'title' => Text::_('COM_SMANLAYTICS_ADS_SECTION_ACCOUNTS'),
                'head'  => array_merge(
                    $label('COM_SMANLAYTICS_HEADING_ACCOUNT', 'COM_SMANLAYTICS_HEADING_PLATFORM', 'COM_SMANLAYTICS_HEADING_CURRENCY'),
                    $head
                ),
                'rows'  => $account,
            ],
            [
                'title' => Text::_('COM_SMANLAYTICS_ADS_SECTION_CAMPAIGNS'),
                'head'  => array_merge(
                    $label(
                        'COM_SMANLAYTICS_ADS_CAMPAIGN',
                        'COM_SMANLAYTICS_HEADING_PLATFORM',
                        'COM_SMANLAYTICS_HEADING_ACCOUNT',
                        'COM_SMANLAYTICS_ADS_STARTED',
                        'COM_SMANLAYTICS_ADS_TOTALS_FOR',
                        'COM_SMANLAYTICS_HEADING_CURRENCY'
                    ),
                    $head
                ),
                'rows'  => $campaign,
            ],
        ];
    }
}
