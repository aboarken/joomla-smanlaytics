<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_linkedinads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Linkedinads\Provider;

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
 * Paid LinkedIn figures from the LinkedIn Advertising API (see docs/providers/linkedinads.md for sources).
 *
 * @since  1.1.0
 */
final class LinkedinadsProvider extends AbstractOAuth2Provider implements
    AnalyticsProviderInterface,
    SetupGuideInterface,
    ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    public const API_VERSION = '202611';

    /**
     * Stops reading a list of ad accounts if the platform never ends it.
     */
    private const MAX_PAGES = 100;

    private const REST = 'https://api.linkedin.com/rest';

    /**
     * LinkedIn allows advertising data to be stored for one year.
     */
    private const HISTORY_DAYS = 365;

    /**
     * Campaigns per request, to stay below the 4 KB limit for query strings.
     */
    private const CAMPAIGN_CHUNK = 50;

    /**
     * Response field => [metric key, divisor, unit].
     *
     * @var array<string, array{0: string, 1: float, 2: string}>
     */
    private const METRICS = [
        'impressions'                    => ['core.impressions', 1.0, 'count'],
        'clicks'                         => ['core.clicks', 1.0, 'count'],
        'totalEngagements'               => ['core.engagements', 1.0, 'count'],
        'videoViews'                     => ['core.video_views', 1.0, 'count'],
        'costInLocalCurrency'            => ['ads.spend', 1.0, 'currency'],
        'externalWebsiteConversions'     => ['ads.conversions', 1.0, 'count'],
        'conversionValueInLocalCurrency' => ['ads.conversion_value', 1.0, 'currency'],
        'oneClickLeads'                  => ['linkedinads.leads', 1.0, 'count'],
    ];

    public function getKey(): string
    {
        return 'linkedinads';
    }

    public function getName(): string
    {
        return 'LinkedIn (Ads)';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_PAID,
            ['r_ads', 'r_ads_reporting', 'r_basicprofile'],
            true,
            false,
            'https://learn.microsoft.com/en-us/linkedin/marketing/integrations/ads-reporting/ads-reporting',
            true,
            refetchDays: 30,
            maxStorageDays: self::HISTORY_DAYS,
            staticRedirectUri: true,
            apiSupportedUntil: '2027-11-01'
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_LINKEDINADS_SETUP_1', [
                'Campaign Manager' => 'https://www.linkedin.com/campaignmanager/accounts',
            ]),
            new SetupStep('PLG_SMANLAYTICS_LINKEDINADS_SETUP_2', [
                'Create a LinkedIn app' => 'https://www.linkedin.com/developers/apps/new',
                'Verify the app (LinkedIn help)' => 'https://www.linkedin.com/help/linkedin/answer/a548360',
            ]),
            new SetupStep('PLG_SMANLAYTICS_LINKEDINADS_SETUP_3', [
                'LinkedIn Developer Portal' => 'https://www.linkedin.com/developers/apps',
                'Quick start (LinkedIn guide)' => 'https://learn.microsoft.com/en-us/linkedin/marketing/quick-start',
            ], permissions: [
                'r_basicprofile' => 'PLG_SMANLAYTICS_LINKEDINADS_PERMISSION_1',
                'r_ads' => 'PLG_SMANLAYTICS_LINKEDINADS_PERMISSION_2',
                'r_ads_reporting' => 'PLG_SMANLAYTICS_LINKEDINADS_PERMISSION_3',
            ], note: 'PLG_SMANLAYTICS_LINKEDINADS_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_LINKEDINADS_SETUP_4'),
            new SetupStep('PLG_SMANLAYTICS_LINKEDINADS_SETUP_5', [
                'LinkedIn Developer Portal' => 'https://www.linkedin.com/developers/apps',
                'Redirect URLs (LinkedIn guide)' => 'https://learn.microsoft.com/en-us/linkedin/shared/authentication/authorization-code-flow',
            ]),
            new SetupStep('PLG_SMANLAYTICS_LINKEDINADS_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['www.linkedin.com', 'api.linkedin.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization';
    }

    protected function getTokenEndpoint(): string
    {
        return 'https://www.linkedin.com/oauth/v2/accessToken';
    }

    protected function usesPkce(): bool
    {
        return false;
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me   = $this->api()->get('https://api.linkedin.com/v2/me', [], $this->headers($token))->json();
        $name = trim(($me['localizedFirstName'] ?? '') . ' ' . ($me['localizedLastName'] ?? ''));

        return new ProviderIdentity((string) ($me['id'] ?? ''), $name);
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $accounts = [];
        $page     = '';
        $pages    = 0;

        do {
            $last = $page;
            $data = $this->rest($token, '/adAccounts?q=search&pageSize=1000' . $page);

            foreach ($data['elements'] ?? [] as $row) {
                if (empty($row['id']) || !empty($row['test']) || \in_array($row['status'] ?? '', ['DRAFT', 'PENDING_DELETION', 'REMOVED'], true)) {
                    continue;
                }

                $accounts[] = new AccountDescriptor(
                    (string) $row['id'],
                    'ad_account',
                    (string) ($row['name'] ?? '') ?: (string) $row['id'],
                    (string) $row['id'],
                    '',
                    null,
                    'UTC',
                    strtoupper((string) ($row['currency'] ?? '')),
                    'linkedin'
                );
            }

            $page = $this->nextPage($data);
        } while ($page !== '' && $page !== $last && ++$pages < self::MAX_PAGES);

        if ($pages === self::MAX_PAGES) {
            $this->cutOff('ad accounts');
        }

        return $accounts;
    }

    /**
     * Reads the account itself: the reporting API answers "empty", not "forbidden", without access.
     */
    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $row = $this->rest($account->token, '/adAccounts/' . rawurlencode($account->externalId));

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
     * LinkedIn reports ads by UTC day, whatever the ad account's settings.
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
        $earliest = new \DateTimeImmutable('-' . self::HISTORY_DAYS . ' days', $range->start->getTimezone());
        $start    = max($range->start, $earliest->setTime(0, 0));
        $values   = [];

        for (; $start <= $range->end; $start = $end->modify('+1 day')) {
            $end  = min($start->modify('+89 days'), $range->end);
            $data = $this->rest($account->token, '/adAnalytics?q=analytics&pivot=ACCOUNT&timeGranularity=DAILY'
                . '&dateRange=(start:' . $this->date($start) . ',end:' . $this->date($end) . ')'
                . '&accounts=List(' . rawurlencode('urn:li:sponsoredAccount:' . $account->externalId) . ')'
                . '&fields=' . $this->fields());

            foreach ($data['elements'] ?? [] as $row) {
                $day = $row['dateRange']['start'] ?? null;

                if (!isset($day['year'], $day['month'], $day['day'])) {
                    continue;
                }

                $date = \sprintf('%04d-%02d-%02d', $day['year'], $day['month'], $day['day']);

                foreach ($this->normalize($row) as $key => [$value, $field]) {
                    $values[] = new MetricValue($key, $date, $value, MetricKind::Counter, $field, Capabilities::ORIGIN_PAID);
                }
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        return [];
    }

    /**
     * Campaigns take the place of posts. The cursor is LinkedIn's page token.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $data  = $this->rest($account->token, '/adAccounts/' . rawurlencode($account->externalId) . '/adCampaigns?q=search'
            . '&search=(status:(values:List(ACTIVE,PAUSED,ARCHIVED,COMPLETED,CANCELED)))&pageSize=500'
            . ($cursor !== null ? '&pageToken=' . rawurlencode($cursor) : ''));
        $items = [];

        foreach (ResponseData::rows($data['elements'] ?? null) as $campaign) {
            if (!empty($campaign['test'])) {
                continue;
            }

            $items[] = new PostItem(
                (string) $campaign['id'],
                'campaign',
                mb_substr((string) ($campaign['name'] ?? ''), 0, 200),
                '',
                ResponseData::unixTime($campaign['runSchedule']['start'] ?? null, 1000)
            );
        }

        $next = $data['metadata']['nextPageToken'] ?? null;

        return new PostPage($items, \is_string($next) && $next !== '' ? $next : null);
    }

    /**
     * Totals per campaign. LinkedIn keeps ten years; nine are asked for, because an earlier start is an error.
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $start  = new \DateTimeImmutable('-9 years', new \DateTimeZone('UTC'));
        $result = [];

        foreach (array_chunk(array_filter($externalIds, static fn (string $id): bool => ctype_digit($id)), self::CAMPAIGN_CHUNK) as $ids) {
            $urns = implode(',', array_map(static fn (string $id): string => rawurlencode('urn:li:sponsoredCampaign:' . $id), $ids));
            $data = $this->rest($account->token, '/adAnalytics?q=analytics&pivot=CAMPAIGN&timeGranularity=ALL&dateRange=(start:' . $this->date($start)
                . ')&campaigns=List(' . $urns . ')&fields=' . $this->fields());

            foreach ($data['elements'] ?? [] as $row) {
                if (preg_match('/^urn:li:sponsoredCampaign:(\d+)$/', (string) ($row['pivotValues'][0] ?? ''), $m)) {
                    $result[] = new PostMetrics($m[1], array_map(static fn (array $v): float => $v[0], $this->normalize($row)));
                }
            }
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    private function fields(): string
    {
        return 'dateRange,pivotValues,' . implode(',', array_keys(self::METRICS));
    }

    private function date(\DateTimeImmutable $day): string
    {
        return '(year:' . $day->format('Y') . ',month:' . $day->format('n') . ',day:' . $day->format('j') . ')';
    }

    /**
     * Money arrives as a decimal string in the account's currency.
     *
     * @param   array<string, mixed>  $row
     *
     * @return  array<string, array{0: float, 1: string}>  Metric key => [value, source field].
     */
    private function normalize(array $row): array
    {
        $values = [];

        foreach (self::METRICS as $field => [$key]) {
            if (is_numeric($row[$field] ?? null)) {
                $values[$key] = [(float) $row[$field], $field];
            }
        }

        return $values;
    }

    /**
     * @param   array<mixed>  $data
     */
    private function nextPage(array $data): string
    {
        $next = $data['metadata']['nextPageToken'] ?? null;

        return \is_string($next) && $next !== '' ? '&pageToken=' . rawurlencode($next) : '';
    }

    /**
     * @return  array<string, string>
     */
    private function headers(TokenSet $token): array
    {
        return $this->bearer($token) + ['Linkedin-Version' => self::API_VERSION, 'X-Restli-Protocol-Version' => '2.0.0'];
    }

    /**
     * Rest.li parentheses, commas and List() must stay unencoded, so the query is built by the caller.
     *
     * @return  array<mixed>
     */
    private function rest(TokenSet $token, string $pathAndQuery): array
    {
        try {
            return $this->api()->get(self::REST . $pathAndQuery, [], $this->headers($token))->json();
        } catch (ApiException $e) {
            if ($e->httpStatus === 426) {
                $message = 'LinkedIn no longer supports API version ' . self::API_VERSION . '; update the integration.';

                throw new ApiException($message, ApiException::PERMANENT, 426, $e->providerErrorCode, null, $e);
            }

            throw $e;
        }
    }
}
