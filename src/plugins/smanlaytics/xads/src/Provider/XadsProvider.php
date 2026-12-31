<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_xads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Xads\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\CollectsNoticesTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricDefinition;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\SetupStep;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderNoticesInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ResponseData;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Paid X figures from the X Ads API v12 (see docs/providers/xads.md for sources).
 *
 * X reports spend, link clicks and video views per campaign, not per account, for at most 7 days at a
 * time. Account figures are the sum of the campaigns that were active.
 *
 * @since  1.1.0
 */
final class XadsProvider extends AbstractOAuth2Provider implements
    AnalyticsProviderInterface,
    SetupGuideInterface,
    ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    /**
     * Stops reading a list of ad accounts if the platform never ends it.
     */
    private const MAX_PAGES = 100;

    private const ADS = 'https://ads-api.x.com/12';
    private const API = 'https://api.x.com/2';

    private const WINDOW_DAYS = 7;
    private const ENTITIES    = 20;

    /**
     * X has no lifetime totals; campaign totals are added up over this many days.
     */
    private const CAMPAIGN_DAYS = 28;

    /**
     * Response field => [metric key, divisor, unit].
     *
     * @var array<string, array{0: string, 1: float, 2: string}>
     */
    private const METRICS = [
        'impressions'               => ['core.impressions', 1.0, 'count'],
        'url_clicks'                => ['core.clicks', 1.0, 'count'],
        'engagements'               => ['core.engagements', 1.0, 'count'],
        'video_total_views'         => ['core.video_views', 1.0, 'count'],
        'billed_charge_local_micro' => ['ads.spend', 1000000.0, 'currency'],
    ];

    /**
     * Ad accounts of the token used last: X allows only 5 such requests per 15 minutes.
     *
     * @var array{0: string, 1: list<array<string, mixed>>}|null
     */
    private ?array $accountList = null;

    /**
     * Active campaigns of the period read last.
     *
     * @var array{0: string, 1: array<string, list<string>>}|null
     */
    private ?array $activeList = null;

    public function getKey(): string
    {
        return 'xads';
    }

    public function getName(): string
    {
        return 'X (Ads)';
    }

    /**
     * X corrects billing data for up to 14 days.
     */
    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_PAID,
            ['ads.read', 'offline.access'],
            true,
            true,
            'https://docs.x.com/x-ads-api/introduction',
            true,
            refetchDays: 14,
            maxRangeDays: self::WINDOW_DAYS
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_XADS_SETUP_1', [
                'X Developer Console' => 'https://console.x.com/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_XADS_SETUP_2'),
            new SetupStep('PLG_SMANLAYTICS_XADS_SETUP_3', [
                'X Developer Console' => 'https://console.x.com/',
                'App settings (X guide)' => 'https://docs.x.com/fundamentals/developer-apps',
            ]),
            new SetupStep('PLG_SMANLAYTICS_XADS_SETUP_4'),
            new SetupStep('PLG_SMANLAYTICS_XADS_SETUP_5', [
                'Ads API Access Form' => 'https://docs.x.com/forms/ads-api-access',
                'Step-by-step guide (X)' => 'https://docs.x.com/x-ads-api/getting-started/step-by-step-guide',
            ]),
            new SetupStep('PLG_SMANLAYTICS_XADS_SETUP_6', permissions: [
                'ads.read' => 'PLG_SMANLAYTICS_XADS_PERMISSION_1',
                'offline.access' => 'PLG_SMANLAYTICS_XADS_PERMISSION_2',
            ], note: 'PLG_SMANLAYTICS_XADS_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_XADS_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['ads-api.x.com', 'api.x.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://x.com/i/oauth2/authorize';
    }

    protected function getTokenEndpoint(): string
    {
        return self::API . '/oauth2/token';
    }

    protected function getTokenEndpointAuthMethod(): string
    {
        return self::AUTH_CLIENT_SECRET_BASIC;
    }

    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        foreach (array_filter(['refresh_token' => $token->refreshToken, 'access_token' => $token->accessToken]) as $hint => $value) {
            [$form, $headers] = $this->clientAuthentication($app, ['token' => (string) $value, 'token_type_hint' => $hint]);
            $this->api()->postForm(self::API . '/oauth2/revoke', $form, $headers);
        }
    }

    /**
     * The user ID comes with the access rights on an ad account; no other permission is needed.
     */
    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $first = $this->accounts($token)[0]['id'] ?? null;

        if ($first === null) {
            throw new ApiException('This X user has no access to an ad account.', ApiException::PERMISSION);
        }

        $access = $this->ads($token, '/accounts/' . rawurlencode((string) $first) . '/authenticated_user_access');

        return new ProviderIdentity((string) ($access['data']['user_id'] ?? ''), 'X Ads');
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $accounts = [];

        foreach ($this->accounts($token) as $row) {
            $id          = (string) $row['id'];
            $timezone    = (string) ($row['timezone'] ?? '');
            $instruments = $this->all($token, '/accounts/' . rawurlencode($id) . '/funding_instruments', ['with_deleted' => 'true']);
            $currencies  = array_values(array_unique(array_filter(array_column($instruments, 'currency'))));

            $accounts[] = new AccountDescriptor(
                $id,
                'ad_account',
                (string) ($row['name'] ?? '') ?: $id,
                $id,
                '',
                null,
                \in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : 'UTC',
                \count($currencies) === 1 ? strtoupper($currencies[0]) : '',
                'x',
                // Money in several currencies cannot be added up.
                ['campaign_days' => self::CAMPAIGN_DAYS, 'mixed_currencies' => \count($currencies) > 1]
            );
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $row = $this->ads($account->token, '/accounts/' . rawurlencode($account->externalId))['data'] ?? [];

        return (string) ($row['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($row['name'] ?? ''))
            : new ConnectionStatus(false, 'The ad account was not returned for this authorization.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::METRICS as $field => [$key, , $unit]) {
            $definitions[] = new MetricDefinition($key, MetricKind::Counter, $field, $unit, Capabilities::ORIGIN_PAID);
        }

        return $definitions;
    }

    /**
     * Days follow the time zone of each ad account.
     */
    public function getReportingTimezone(): string
    {
        return 'UTC';
    }

    public function getDataLatencyDays(): int
    {
        return 0;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $totals = [];

        $add = static function (string $id, string $date, string $key, float $value) use (&$totals): void {
            $totals[$date][$key] = ($totals[$date][$key] ?? 0.0) + $value;
        };
        $this->campaignDays($account, $range->startDate(), $range->endDate(), $add);

        ksort($totals);
        $fields = array_combine(array_column(self::METRICS, 0), array_keys(self::METRICS));
        $values = [];

        foreach ($totals as $date => $metrics) {
            foreach ($metrics as $key => $value) {
                $values[] = new MetricValue($key, (string) $date, $value, MetricKind::Counter, $fields[$key], Capabilities::ORIGIN_PAID);
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        return [];
    }

    /**
     * Campaigns take the place of posts. X gives no start time, so the creation time is used.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $data  = $this->ads($account->token, '/accounts/' . rawurlencode($account->externalId) . '/campaigns', ['count' => 1000]
            + ($cursor !== null ? ['cursor' => $cursor] : []));
        $items = [];

        foreach ($data['data'] ?? [] as $campaign) {
            if (empty($campaign['id'])) {
                continue;
            }

            $created = ResponseData::time($campaign['created_at'] ?? null);
            $name    = mb_substr((string) ($campaign['name'] ?? ''), 0, 200);
            $items[] = new PostItem((string) $campaign['id'], 'campaign', $name, '', $created);
        }

        $next = $data['next_cursor'] ?? null;

        return new PostPage($items, \is_string($next) && $next !== '' ? $next : null);
    }

    /**
     * Totals of the last 28 complete days. A campaign without activity in them has zeros: X answers null
     * for it and documents that null and 0 are equivalent (docs.x.com/x-ads-api/analytics).
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $today  = new \DateTimeImmutable('today', $this->timezone($account));
        $keys   = array_column(self::METRICS, 0);
        $keys   = empty($account->params['mixed_currencies']) ? $keys : array_diff($keys, ['ads.spend']);
        $totals = array_fill_keys(array_map('strval', $externalIds), array_fill_keys($keys, 0.0));
        $start  = $today->modify('-' . self::CAMPAIGN_DAYS . ' days')->format('Y-m-d');

        $add = static function (string $id, string $date, string $key, float $value) use (&$totals): void {
            if (isset($totals[$id])) {
                $totals[$id][$key] += $value;
            }
        };
        $this->campaignDays($account, $start, $today->modify('-1 day')->format('Y-m-d'), $add, $externalIds);

        $result = [];

        foreach ($totals as $id => $values) {
            $result[] = new PostMetrics((string) $id, $values);
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * Reads the daily figures of every campaign that was active between two days (inclusive). Each value
     * is handed over as it arrives, because large accounts have too many to hold in memory.
     *
     * @param   callable(string, string, string, float): void  $add   Gets campaign ID, date, metric key and value.
     * @param   list<string>|null                              $only  Campaign IDs, or null for all.
     */
    private function campaignDays(AccountContext $account, string $from, string $to, callable $add, ?array $only = null): void
    {
        // X applies today's UTC offset to all days, also across a change of daylight-saving time.
        $offset = new \DateTimeZone((new \DateTimeImmutable('now', $this->timezone($account)))->format('P'));
        $start  = new \DateTimeImmutable($from . ' 00:00:00', $offset);
        $stop   = (new \DateTimeImmutable($to . ' 00:00:00', $offset))->modify('+1 day');

        foreach ($this->activeCampaigns($account, $start, $stop) as $placement => $ids) {
            $ids = $only === null ? $ids : array_values(array_intersect($ids, $only));

            foreach (array_chunk($ids, self::ENTITIES) as $chunk) {
                for ($day = $start; $day < $stop; $day = $end) {
                    $end  = min($day->modify('+' . self::WINDOW_DAYS . ' days'), $stop);
                    $data = $this->ads($account->token, '/stats/accounts/' . rawurlencode($account->externalId), [
                        'entity'        => 'CAMPAIGN',
                        'entity_ids'    => implode(',', $chunk),
                        'start_time'    => $this->utc($day),
                        'end_time'      => $this->utc($end),
                        'granularity'   => 'DAY',
                        'metric_groups' => 'ENGAGEMENT,BILLING,VIDEO',
                        'placement'     => $placement,
                    ]);

                    foreach ($data['data'] ?? [] as $entity) {
                        $this->entityDays($account, $entity, $day, $add);
                    }
                }
            }
        }
    }

    /**
     * @param   array<string, mixed>                           $entity  One element of "data"; each metric holds one value per day, or null.
     * @param   callable(string, string, string, float): void  $add
     */
    private function entityDays(AccountContext $account, array $entity, \DateTimeImmutable $first, callable $add): void
    {
        foreach ($entity['id_data'] ?? [] as $segment) {
            foreach (self::METRICS as $field => [$key, $divisor]) {
                if ($key === 'ads.spend' && !empty($account->params['mixed_currencies'])) {
                    continue;
                }

                foreach ($segment['metrics'][$field] ?? [] as $i => $value) {
                    if (is_numeric($value)) {
                        $date = $first->modify('+' . (int) $i . ' days')->format('Y-m-d');
                        $add((string) ($entity['id'] ?? ''), $date, $key, (float) $value / $divisor);
                    }
                }
            }
        }
    }

    /**
     * Campaigns with activity between two moments, per placement. X lists them by the hour in which a
     * change was recorded, which can be later than the activity, so everything up to now is read.
     *
     * @return  array<string, list<string>>
     */
    private function activeCampaigns(AccountContext $account, \DateTimeImmutable $start, \DateTimeImmutable $stop): array
    {
        $now = new \DateTimeImmutable(gmdate('Y-m-d H:00:00'), new \DateTimeZone('UTC'));
        $key = hash('sha256', $account->token->accessToken)
            . implode('|', [$account->externalId, $this->utc($start), $this->utc($stop), $this->utc($now)]);

        // Campaign totals are read in several calls for the same days.
        if ($this->activeList !== null && $this->activeList[0] === $key) {
            return $this->activeList[1];
        }

        $active = [];

        for ($from = $start; $from < $now; $from = $to) {
            $to   = min($from->modify('+84 days'), $now);
            $data = $this->ads($account->token, '/stats/accounts/' . rawurlencode($account->externalId) . '/active_entities', [
                'entity'     => 'CAMPAIGN',
                'start_time' => $this->utc($from),
                'end_time'   => $this->utc($to),
            ]);

            foreach ($data['data'] ?? [] as $row) {
                if (
                    empty($row['entity_id'])
                    || (ResponseData::time($row['activity_start_time'] ?? null) ?? $now) >= $stop
                    || (ResponseData::time($row['activity_end_time'] ?? null) ?? $now) < $start
                ) {
                    continue;
                }

                foreach (array_intersect($row['placements'] ?? [], ['ALL_ON_TWITTER', 'SPOTLIGHT', 'TREND']) as $placement) {
                    $active[$placement][(string) $row['entity_id']] = true;
                }
            }
        }

        $this->activeList = [$key, array_map(static fn (array $ids): array => array_map('strval', array_keys($ids)), $active)];

        return $this->activeList[1];
    }

    /**
     * @return  list<array<string, mixed>>
     */
    private function accounts(TokenSet $token): array
    {
        $id = hash('sha256', $token->accessToken);

        if ($this->accountList === null || $this->accountList[0] !== $id) {
            $rows              = $this->all($token, '/accounts');
            $this->accountList = [$id, array_values(array_filter($rows, static fn (array $r): bool => !empty($r['id']) && empty($r['deleted'])))];
        }

        return $this->accountList[1];
    }

    /**
     * All rows of a paged list.
     *
     * @param   array<string, string|int>  $query
     *
     * @return  list<array<string, mixed>>
     */
    private function all(TokenSet $token, string $path, array $query = []): array
    {
        $rows   = [];
        $cursor = null;
        $pages  = 0;

        do {
            $last   = $cursor;
            $data   = $this->ads($token, $path, $query + ['count' => 1000] + ($cursor !== null ? ['cursor' => $cursor] : []));
            $rows   = array_merge($rows, array_values($data['data'] ?? []));
            $cursor = $data['next_cursor'] ?? null;
        } while (\is_string($cursor) && $cursor !== '' && $cursor !== $last && ++$pages < self::MAX_PAGES);

        if ($pages === self::MAX_PAGES) {
            $this->cutOff('rows of ' . $path);
        }

        return $rows;
    }

    private function utc(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private function timezone(AccountContext $account): \DateTimeZone
    {
        return new \DateTimeZone(\in_array($account->timezone, \DateTimeZone::listIdentifiers(), true) ? $account->timezone : 'UTC');
    }

    /**
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function ads(TokenSet $token, string $path, array $query = []): array
    {
        return $this->api()->get(self::ADS . $path, $query, $this->bearer($token))->json();
    }
}
