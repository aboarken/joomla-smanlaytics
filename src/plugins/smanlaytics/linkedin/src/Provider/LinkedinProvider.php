<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_linkedin
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Linkedin\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\CollectsNoticesTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AudienceValue;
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
 * LinkedIn Pages (organizations) through the Community Management API.
 *
 * Verified against learn.microsoft.com/linkedin on 2026-12-17; see docs/providers/linkedin.md.
 *
 * @since  0.7.0
 */
final class LinkedinProvider extends AbstractOAuth2Provider implements
    AnalyticsProviderInterface,
    SetupGuideInterface,
    ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    private const MAX_PAGES = 20;

    /**
     * Versioned API release (YYYYMM). 202601 is sunset on 2027-01-15; each version is supported at least a year.
     */
    public const API_VERSION = '202611';

    private const REST     = 'https://api.linkedin.com/rest';
    private const ME = 'https://api.linkedin.com/v2/me';

    /**
     * Share statistics: past 12 months; follower statistics: until 2 days before the request date (UTC).
     */
    private const HISTORY_DAYS        = 365;
    private const FOLLOWER_LAG_DAYS   = 2;
    private const DAY_MS              = 86400000;
    private const POSTS_PAGE_SIZE     = 100;
    private const POST_STATS_CHUNK    = 20;

    /**
     * totalShareStatistics fields. Statistics are organic only.
     *
     * @var array<string, array{0: string, 1: MetricKind}>
     */
    private const SHARE_METRICS = [
        'impressionCount'        => ['core.impressions', MetricKind::Counter],
        'uniqueImpressionsCount' => ['linkedin.unique_impressions', MetricKind::Unique],
        'clickCount'             => ['core.clicks', MetricKind::Counter],
        'likeCount'              => ['core.reactions', MetricKind::Counter],
        'commentCount'           => ['core.comments', MetricKind::Counter],
        'shareCount'             => ['core.shares', MetricKind::Counter],
        'engagement'             => ['linkedin.engagement_rate', MetricKind::Ratio],
    ];

    /**
     * Lifetime follower facets used for audience breakdowns.
     *
     * @var array<string, string>
     */
    private const FOLLOWER_FACETS = [
        'followerCountsByGeoCountry'     => 'country',
        'followerCountsByFunction'       => 'function',
        'followerCountsBySeniority'      => 'seniority',
        'followerCountsByIndustry'       => 'industry',
        'followerCountsByStaffCountRange' => 'company_size',
    ];

    public function getKey(): string
    {
        return 'linkedin';
    }

    public function getName(): string
    {
        return 'LinkedIn Pages';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['r_basicprofile', 'rw_organization_admin', 'r_organization_social'],
            true,
            false,
            'https://learn.microsoft.com/en-us/linkedin/marketing/community-management/community-management-overview',
            true,
            maxStorageDays: 365,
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
            new SetupStep('PLG_SMANLAYTICS_LINKEDIN_SETUP_1', [
                'Before you apply (LinkedIn guide)' => 'https://learn.microsoft.com/en-us/linkedin/marketing/community-management-app-review',
            ]),
            new SetupStep('PLG_SMANLAYTICS_LINKEDIN_SETUP_2', [
                'Create a LinkedIn app' => 'https://www.linkedin.com/developers/apps/new',
                'Verify the app (LinkedIn help)' => 'https://www.linkedin.com/help/linkedin/answer/a548360',
            ]),
            new SetupStep('PLG_SMANLAYTICS_LINKEDIN_SETUP_3', [
                'LinkedIn Developer Portal' => 'https://www.linkedin.com/developers/apps',
            ], permissions: [
                'r_basicprofile' => 'PLG_SMANLAYTICS_LINKEDIN_PERMISSION_1',
                'rw_organization_admin' => 'PLG_SMANLAYTICS_LINKEDIN_PERMISSION_2',
                'r_organization_social' => 'PLG_SMANLAYTICS_LINKEDIN_PERMISSION_3',
            ], note: 'PLG_SMANLAYTICS_LINKEDIN_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_LINKEDIN_SETUP_4', [
                'LinkedIn Developer Portal' => 'https://www.linkedin.com/developers/apps',
                'Redirect URLs (LinkedIn guide)' => 'https://learn.microsoft.com/en-us/linkedin/shared/authentication/authorization-code-flow',
            ]),
            new SetupStep('PLG_SMANLAYTICS_LINKEDIN_SETUP_SIGN_IN', atSignIn: true),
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

    /**
     * PKCE is not documented for LinkedIn's 3-legged flow.
     */
    protected function usesPkce(): bool
    {
        return false;
    }

    /**
     * Refresh tokens are issued only to approved Marketing Developer Platform partners; without one the
     * base class reports that reauthorization is required.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        // No revocation endpoint is documented; members revoke access in their LinkedIn privacy settings.
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        // Not OpenID Connect: LinkedIn allows no other product on an app with the Community Management API.
        $me   = $this->api()->get(self::ME, [], $this->bearer($token))->json();
        $name = trim(($me['localizedFirstName'] ?? '') . ' ' . ($me['localizedLastName'] ?? ''));

        return new ProviderIdentity((string) ($me['id'] ?? ''), $name);
    }

    /**
     * Organizations the member administers (role ADMINISTRATOR, state APPROVED).
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $accounts = [];

        for ($start = 0, $page = 0; $page < self::MAX_PAGES; $page++, $start += 100) {
            $data = $this->rest($token, '/organizationAcls?q=roleAssignee&role=ADMINISTRATOR&state=APPROVED&count=100&start=' . $start);

            foreach ($data['elements'] ?? [] as $acl) {
                $urn = (string) ($acl['organizationTarget'] ?? $acl['organization'] ?? '');

                if (!preg_match('/^urn:li:organization:(\d+)$/', $urn, $m)) {
                    continue;
                }

                $org        = $this->rest($token, '/organizations/' . $m[1]);
                $accounts[] = new AccountDescriptor(
                    $m[1],
                    'organization',
                    (string) ($org['localizedName'] ?? $m[1]),
                    (string) ($org['vanityName'] ?? ''),
                    '',
                    null,
                    'UTC'
                );
            }

            if (!$this->hasNext($data, 100)) {
                break;
            }
        }

        if ($page === self::MAX_PAGES) {
            $this->cutOff('organisations');
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $org = $this->rest($account->token, '/organizations/' . rawurlencode($account->externalId));

        return isset($org['localizedName'])
            ? new ConnectionStatus(true, (string) $org['localizedName'])
            : new ConnectionStatus(false, 'The organization could not be read.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::SHARE_METRICS as $source => [$key, $kind]) {
            $definitions[] = new MetricDefinition($key, $kind, $source);
        }

        $definitions[] = new MetricDefinition('core.engagements', MetricKind::Counter, 'clickCount+likeCount+commentCount+shareCount');
        $definitions[] = new MetricDefinition('core.follower_change', MetricKind::Counter, 'followerGains.organicFollowerGain');
        $definitions[] = new MetricDefinition(
            'linkedin.paid_follower_gain',
            MetricKind::Counter,
            'followerGains.paidFollowerGain',
            'count',
            Capabilities::ORIGIN_PAID
        );
        $definitions[] = new MetricDefinition('core.followers', MetricKind::Gauge, 'networkSizes.firstDegreeSize');

        return $definitions;
    }

    /**
     * Statistics windows are defined in UTC and daily buckets start at UTC midnight (epoch milliseconds).
     */
    public function getReportingTimezone(): string
    {
        return 'UTC';
    }

    public function getDataLatencyDays(): int
    {
        return self::FOLLOWER_LAG_DAYS + 1;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $today  = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $values = [];
        $entity = rawurlencode('urn:li:organization:' . $account->externalId);

        // Share statistics (organic): rolling 12 months.
        $shares = $this->clamp($range, $today->modify('-' . (self::HISTORY_DAYS - 1) . ' days'), $today);

        if ($shares !== null) {
            $data = $this->rest($account->token, '/organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity=' . $entity
                . '&timeIntervals=' . $this->dailyIntervals($shares));

            foreach ($data['elements'] ?? [] as $element) {
                $date  = $this->bucketDate($element);
                $stats = $element['totalShareStatistics'] ?? [];

                if ($date === null || !\is_array($stats)) {
                    continue;
                }

                foreach (self::SHARE_METRICS as $field => [$key, $kind]) {
                    if (is_numeric($stats[$field] ?? null)) {
                        $values[] = new MetricValue($key, $date, (float) $stats[$field], $kind, $field);
                    }
                }

                $parts = ['clickCount', 'likeCount', 'commentCount', 'shareCount'];

                if (\count(array_filter($parts, static fn (string $p): bool => is_numeric($stats[$p] ?? null))) === 4) {
                    $sum      = array_sum(array_map(static fn (string $p): float => (float) $stats[$p], $parts));
                    $values[] = new MetricValue('core.engagements', $date, $sum, MetricKind::Counter, implode('+', $parts));
                }
            }
        }

        // Follower gains: 12 months back until 2 days before today.
        $earliest  = $today->modify('-' . (self::HISTORY_DAYS - 1) . ' days');
        $followers = $this->clamp($range, $earliest, $today->modify('-' . self::FOLLOWER_LAG_DAYS . ' days'));

        if ($followers !== null) {
            $data = $this->rest($account->token, '/organizationalEntityFollowerStatistics?q=organizationalEntity&organizationalEntity=' . $entity
                . '&timeIntervals=' . $this->dailyIntervals($followers));

            foreach ($data['elements'] ?? [] as $element) {
                $date  = $this->bucketDate($element);
                $gains = $element['followerGains'] ?? [];

                if ($date === null || !\is_array($gains)) {
                    continue;
                }

                if (is_numeric($gains['organicFollowerGain'] ?? null)) {
                    $organic  = (float) $gains['organicFollowerGain'];
                    $values[] = new MetricValue('core.follower_change', $date, $organic, MetricKind::Counter, 'organicFollowerGain');
                }

                if (is_numeric($gains['paidFollowerGain'] ?? null)) {
                    $values[] = new MetricValue(
                        'linkedin.paid_follower_gain',
                        $date,
                        (float) $gains['paidFollowerGain'],
                        MetricKind::Counter,
                        'paidFollowerGain',
                        Capabilities::ORIGIN_PAID
                    );
                }
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $urn  = rawurlencode('urn:li:organization:' . $account->externalId);
        $data = $this->rest($account->token, '/networkSizes/' . $urn . '?edgeType=COMPANY_FOLLOWED_BY_MEMBER');

        if (!is_numeric($data['firstDegreeSize'] ?? null)) {
            return [];
        }

        $today = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d');

        return [new MetricValue('core.followers', $today, (float) $data['firstDegreeSize'], MetricKind::Gauge, 'networkSizes.firstDegreeSize')];
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $state = $cursor !== null ? json_decode($cursor, true) : null;
        $start = \is_array($state) ? max(0, (int) ($state['start'] ?? 0)) : 0;
        $data  = $this->rest($account->token, '/posts?q=author&author=' . rawurlencode('urn:li:organization:' . $account->externalId)
            . '&count=' . self::POSTS_PAGE_SIZE . '&start=' . $start . '&sortBy=CREATED');
        $items = [];

        foreach (ResponseData::rows($data['elements'] ?? null) as $post) {
            $items[] = new PostItem(
                (string) $post['id'],
                'post',
                mb_substr(trim((string) ($post['commentary'] ?? '')), 0, 200),
                '',
                ResponseData::unixTime($post['publishedAt'] ?? null, 1000)
            );
        }

        $next = $this->hasNext($data, self::POSTS_PAGE_SIZE) ? json_encode(['start' => $start + self::POSTS_PAGE_SIZE]) : null;

        return new PostPage($items, $next ?: null);
    }

    /**
     * Lifetime statistics per post; share and ugcPost URNs are requested with their own parameter.
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $entity = rawurlencode('urn:li:organization:' . $account->externalId);
        $groups = ['shares' => [], 'ugcPosts' => []];

        foreach (array_values(array_unique($externalIds)) as $id) {
            if (str_starts_with($id, 'urn:li:share:')) {
                $groups['shares'][] = $id;
            } elseif (str_starts_with($id, 'urn:li:ugcPost:')) {
                $groups['ugcPosts'][] = $id;
            }
        }

        $result = [];

        foreach ($groups as $parameter => $ids) {
            $field = $parameter === 'shares' ? 'share' : 'ugcPost';

            foreach (array_chunk($ids, self::POST_STATS_CHUNK) as $chunk) {
                $list = 'List(' . implode(',', array_map('rawurlencode', $chunk)) . ')';
                $data = $this->rest($account->token, '/organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity=' . $entity
                    . '&' . $parameter . '=' . $list);

                foreach ($data['elements'] ?? [] as $element) {
                    $id    = (string) ($element[$field] ?? '');
                    $stats = $element['totalShareStatistics'] ?? [];

                    if ($id === '' || !\is_array($stats)) {
                        continue;
                    }

                    $values = [];

                    foreach (self::SHARE_METRICS as $source => [$key]) {
                        if (is_numeric($stats[$source] ?? null)) {
                            $values[$key] = (float) $stats[$source];
                        }
                    }

                    $result[] = new PostMetrics($id, $values);
                }
            }
        }

        return $result;
    }

    /**
     * Lifetime follower demographics (organic followers, top 100 per facet). Dimension values are
     * LinkedIn URNs (e.g. urn:li:geo:…, urn:li:function:…).
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $data   = $this->rest($account->token, '/organizationalEntityFollowerStatistics?q=organizationalEntity&organizationalEntity='
            . rawurlencode('urn:li:organization:' . $account->externalId));
        $values = [];

        foreach ($data['elements'] ?? [] as $element) {
            foreach (self::FOLLOWER_FACETS as $facet => $dimension) {
                foreach ((array) ($element[$facet] ?? []) as $entry) {
                    $count = $entry['followerCounts']['organicFollowerCount'] ?? null;
                    $value = null;

                    // The facet's key field (geo, function, seniority, …) is the entry's only string value.
                    foreach ($entry as $name => $candidate) {
                        if ($name !== 'followerCounts' && \is_string($candidate)) {
                            $value = $candidate;
                            break;
                        }
                    }

                    if ($value !== null && is_numeric($count)) {
                        $values[] = new AudienceValue($dimension, $value, 'core.followers', (float) $count);
                    }
                }
            }
        }

        return $values;
    }

    /**
     * Whether another page follows: the page is full, or LinkedIn links to a next one.
     *
     * @param   array<mixed>  $data
     */
    private function hasNext(array $data, int $pageSize): bool
    {
        $count = \count($data['elements'] ?? []);

        return $count >= $pageSize || ($count > 0 && \in_array('next', array_column($data['paging']['links'] ?? [], 'rel'), true));
    }

    /**
     * Rest.li 2.0 query values (timeIntervals, List(...)) are passed unencoded, as in the documentation.
     *
     * @return  array<mixed>
     */
    private function rest(TokenSet $token, string $pathAndQuery): array
    {
        try {
            return $this->api()->get(self::REST . $pathAndQuery, [], $this->bearer($token) + [
                'Linkedin-Version'          => self::API_VERSION,
                'X-Restli-Protocol-Version' => '2.0.0',
            ])->json();
        } catch (ApiException $e) {
            if ($e->httpStatus === 426) {
                $message = 'LinkedIn no longer supports API version ' . self::API_VERSION . '; update the integration.';

                throw new ApiException($message, ApiException::PERMANENT, 426, $e->providerErrorCode, null, $e);
            }

            throw $e;
        }
    }

    private function dailyIntervals(DateRange $range): string
    {
        $start = (new \DateTimeImmutable($range->startDate() . ' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp() * 1000;
        $end   = (new \DateTimeImmutable($range->endDate() . ' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp() * 1000 + self::DAY_MS;

        // start is inclusive, end exclusive.
        return '(timeRange:(start:' . $start . ',end:' . $end . '),timeGranularityType:DAY)';
    }

    /**
     * @param   array<mixed>  $element
     */
    private function bucketDate(array $element): ?string
    {
        $start = $element['timeRange']['start'] ?? null;

        return is_numeric($start) ? gmdate('Y-m-d', intdiv((int) $start, 1000)) : null;
    }

    private function clamp(DateRange $range, \DateTimeImmutable $earliest, \DateTimeImmutable $latest): ?DateRange
    {
        $start = new \DateTimeImmutable($range->startDate() . ' 00:00:00');
        $end   = new \DateTimeImmutable($range->endDate() . ' 00:00:00');
        $min   = new \DateTimeImmutable($earliest->format('Y-m-d') . ' 00:00:00');
        $max   = new \DateTimeImmutable($latest->format('Y-m-d') . ' 00:00:00');

        $start = max($start, $min);
        $end   = min($end, $max);

        return $start <= $end ? new DateRange($start, $end) : null;
    }
}
