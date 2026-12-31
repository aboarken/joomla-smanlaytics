<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_instagram
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Instagram\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\CollectsNoticesTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\DiscoveryDiagnosticsInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AudienceValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DiscoveryProblem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricDefinition;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\SetupStep;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\MetaErrors;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderNoticesInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ResponseData;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiResponse;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Instagram professional accounts through "Instagram API with Facebook Login" (Page-linked accounts,
 * graph.facebook.com v27.0).
 *
 * "Instagram API with Instagram Login" cannot be set up by newly created Meta apps, and "Unified Login"
 * issues Business Integration System User tokens for business portfolios; see docs/providers/instagram.md.
 *
 * @since  0.6.0
 */
final class InstagramProvider extends AbstractOAuth2Provider implements
    AnalyticsProviderInterface,
    SetupGuideInterface,
    DiscoveryDiagnosticsInterface,
    ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    private const MAX_PAGES = 20;

    public const API_VERSION = 'v27.0';

    private const GRAPH    = 'https://graph.facebook.com/' . self::API_VERSION;
    private const TIMEZONE = 'America/Los_Angeles';

    private const SKIPPABLE_ERRORS = ['10', '100'];

    /**
     * "User Metrics data is stored for up to 90 days."
     */
    private const HISTORY_DAYS = 90;

    /**
     * Account metrics queried as a total per Pacific day (metric_type=total_value).
     *
     * @var array<string, array{0: string, 1: MetricKind}>
     */
    private const DAILY_METRICS = [
        'reach'              => ['core.reach', MetricKind::Unique],
        'views'              => ['instagram.views', MetricKind::Counter],
        'likes'              => ['core.reactions', MetricKind::Counter],
        'shares'             => ['core.shares', MetricKind::Counter],
        'saves'              => ['core.saves', MetricKind::Counter],
        'total_interactions' => ['core.engagements', MetricKind::Counter],
        'accounts_engaged'   => ['instagram.accounts_engaged', MetricKind::Unique],
        'profile_links_taps' => ['instagram.profile_links_taps', MetricKind::Counter],
    ];

    /**
     * Metrics marked "in development" or otherwise less certain; requested separately so that a
     * rejection cannot lose the metrics above.
     *
     * @var array<string, array{0: string, 1: MetricKind}>
     */
    private const OPTIONAL_DAILY_METRICS = [
        'comments' => ['core.comments', MetricKind::Counter],
        'replies'  => ['instagram.replies', MetricKind::Counter],
        'reposts'  => ['instagram.reposts', MetricKind::Counter],
    ];

    /**
     * Media insights by media product type (FEED = posts).
     *
     * @var array<string, list<string>>
     */
    private const MEDIA_METRICS = [
        'FEED'  => ['reach', 'views', 'likes', 'comments', 'shares', 'saved', 'total_interactions'],
        'REELS' => ['reach', 'views', 'likes', 'comments', 'shares', 'saved', 'total_interactions', 'ig_reels_avg_watch_time'],
        'STORY' => ['reach', 'views', 'shares', 'total_interactions', 'replies'],
    ];

    /**
     * @var array<string, string>
     */
    private const MEDIA_METRIC_KEYS = [
        'reach'                   => 'core.reach',
        'views'                   => 'instagram.views',
        'likes'                   => 'core.reactions',
        'comments'                => 'core.comments',
        'shares'                  => 'core.shares',
        'saved'                   => 'core.saves',
        'total_interactions'      => 'core.engagements',
        'ig_reels_avg_watch_time' => 'instagram.reels_avg_watch_time',
        'replies'                 => 'instagram.replies',
    ];

    private const DEMOGRAPHIC_BREAKDOWNS = ['country', 'city', 'age', 'gender'];

    /**
     * IG User fields stored as gauges.
     *
     * @var array<string, string>
     */
    private const PROFILE_GAUGES = [
        'followers_count' => 'core.followers',
        'follows_count'   => 'instagram.follows_count',
        'media_count'     => 'instagram.media_count',
    ];

    public function getKey(): string
    {
        return 'instagram';
    }

    public function getName(): string
    {
        return 'Instagram';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['instagram_basic', 'instagram_manage_insights', 'pages_show_list', 'business_management', 'pages_read_engagement'],
            false,
            false,
            'https://developers.facebook.com/docs/instagram-platform',
            true,
            // Two requests per day of data: a first synchronisation is stored step by step.
            maxRangeDays: 7
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_INSTAGRAM_SETUP_1', [
                'Register as a Meta developer' => 'https://developers.facebook.com/docs/development/register',
            ]),
            new SetupStep('PLG_SMANLAYTICS_INSTAGRAM_SETUP_2', [
                'Create a Meta app' => 'https://developers.facebook.com/apps/creation/',
                'Create an app (Meta guide)' => 'https://developers.facebook.com/docs/development/create-an-app',
            ]),
            new SetupStep('PLG_SMANLAYTICS_INSTAGRAM_SETUP_3', [
                'Meta App Dashboard' => 'https://developers.facebook.com/apps/',
            ], permissions: [
                'instagram_basic' => 'PLG_SMANLAYTICS_INSTAGRAM_PERMISSION_1',
                'instagram_manage_insights' => 'PLG_SMANLAYTICS_INSTAGRAM_PERMISSION_2',
                'pages_show_list' => 'PLG_SMANLAYTICS_INSTAGRAM_PERMISSION_3',
                'business_management' => 'PLG_SMANLAYTICS_INSTAGRAM_PERMISSION_5',
                'pages_read_engagement' => 'PLG_SMANLAYTICS_INSTAGRAM_PERMISSION_4',
            ], note: 'PLG_SMANLAYTICS_INSTAGRAM_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_INSTAGRAM_SETUP_4', [
                'Facebook Login settings (Meta guide)' => 'https://developers.facebook.com/docs/facebook-login/web',
            ]),
            new SetupStep('PLG_SMANLAYTICS_INSTAGRAM_SETUP_5', [
                'App roles (Meta guide)' => 'https://developers.facebook.com/docs/development/build-and-test/app-roles',
                'App modes (Meta guide)' => 'https://developers.facebook.com/docs/development/build-and-test/app-modes',
            ]),
            new SetupStep('PLG_SMANLAYTICS_INSTAGRAM_SETUP_6'),
            new SetupStep('PLG_SMANLAYTICS_INSTAGRAM_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['graph.facebook.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://www.facebook.com/' . self::API_VERSION . '/dialog/oauth';
    }

    /**
     * Without auth_type=rerequest Meta does not ask again for a permission the user declined before.
     */
    protected function getExtraAuthorizationParams(AppCredentials $app): array
    {
        return ['auth_type' => 'rerequest'];
    }

    protected function getTokenEndpoint(): string
    {
        return self::GRAPH . '/oauth/access_token';
    }

    protected function usesPkce(): bool
    {
        return false;
    }

    protected function getScopeSeparator(): string
    {
        return ',';
    }

    /**
     * Facebook Login: code → short-lived user token → long-lived user token (about 60 days).
     */
    public function exchangeCode(AppCredentials $app, string $code, string $codeVerifier): TokenSet
    {
        $short = $this->tokenRequest([
            'client_id'     => $app->clientId,
            'client_secret' => $app->clientSecret,
            'redirect_uri'  => $app->redirectUri,
            'code'          => $code,
        ]);

        return $this->tokenRequest([
            'grant_type'        => 'fb_exchange_token',
            'client_id'         => $app->clientId,
            'client_secret'     => $app->clientSecret,
            'fb_exchange_token' => $short->accessToken,
        ]);
    }

    /**
     * The user token used for Instagram calls cannot be refreshed; it must be reauthorised.
     */
    public function refreshToken(AppCredentials $app, TokenSet $token): TokenSet
    {
        throw new ApiException('Instagram access cannot be refreshed; the account must be reauthorised.', ApiException::AUTH);
    }

    /**
     * Permissions are shared with the Facebook Pages integration when both use the same Meta app, so
     * they are not revoked here; administrators remove the app in their Facebook settings.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me = $this->graph($token, '/me', ['fields' => 'id,name']);

        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['name'] ?? ''));
    }

    /**
     * Instagram professional accounts linked to the Pages the user manages.
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $accounts = [];
        $query    = ['fields' => 'id,name'];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $data = $this->graph($token, '/me/accounts', $query);

            foreach (ResponseData::rows($data['data'] ?? null) as $fbPage) {
                $link = $this->graph($token, '/' . rawurlencode((string) $fbPage['id']), ['fields' => 'instagram_business_account']);
                $igId = (string) ($link['instagram_business_account']['id'] ?? '');

                if ($igId === '') {
                    continue;
                }

                $profile    = $this->graph($token, '/' . rawurlencode($igId), ['fields' => 'username,name,profile_picture_url']);
                $accounts[] = new AccountDescriptor(
                    $igId,
                    'professional_account',
                    (string) ($profile['name'] ?? $profile['username'] ?? $igId),
                    isset($profile['username']) ? '@' . $profile['username'] : '',
                    (string) ($profile['profile_picture_url'] ?? ''),
                    null,
                    self::TIMEZONE
                );
            }

            $after = $data['paging']['cursors']['after'] ?? null;

            if (empty($data['paging']['next']) || !\is_string($after)) {
                break;
            }

            $query['after'] = $after;
        }

        if ($page === self::MAX_PAGES) {
            $this->cutOff('Facebook Pages');
        }

        return $accounts;
    }

    /**
     * Since Graph API v17.0, Pages linked to a business portfolio are listed only with business_management.
     */
    public function explainNoAccounts(AppCredentials $app, TokenSet $token): ?DiscoveryProblem
    {
        $missing = $this->missingPermissions($token);

        if ($missing) {
            return new DiscoveryProblem(DiscoveryProblem::PERMISSION, $missing);
        }

        $pages = array_map(
            static fn (array $item): string => (string) ($item['name'] ?? $item['id'] ?? ''),
            $this->graph($token, '/me/accounts', ['fields' => 'id,name'])['data'] ?? []
        );

        return $pages ? new DiscoveryProblem(DiscoveryProblem::NOT_LINKED, $pages) : null;
    }

    /**
     * Permissions the user has not granted (GET /me/permissions), among the ones this integration requests.
     *
     * @return  list<string>
     */
    private function missingPermissions(TokenSet $token): array
    {
        $granted = [];

        foreach ($this->graph($token, '/me/permissions')['data'] ?? [] as $item) {
            if (($item['status'] ?? '') === 'granted') {
                $granted[] = (string) ($item['permission'] ?? '');
            }
        }

        return array_values(array_diff($this->getCapabilities()->scopes, $granted));
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $profile = $this->graph($account->token, '/' . rawurlencode($account->externalId), ['fields' => 'id,username']);

        return ($profile['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($profile['username'] ?? ''))
            : new ConnectionStatus(false, 'The Instagram account could not be read.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::DAILY_METRICS + self::OPTIONAL_DAILY_METRICS as $source => [$key, $kind]) {
            $definitions[] = new MetricDefinition($key, $kind, $source);
        }

        $definitions[] = new MetricDefinition('core.followers', MetricKind::Gauge, 'followers_count');
        $definitions[] = new MetricDefinition('instagram.follows_count', MetricKind::Gauge, 'follows_count');
        $definitions[] = new MetricDefinition('instagram.media_count', MetricKind::Gauge, 'media_count');
        $definitions[] = new MetricDefinition('instagram.reels_avg_watch_time', MetricKind::Ratio, 'ig_reels_avg_watch_time');

        return $definitions;
    }

    /**
     * Responses are in UTC; daily boundaries at 07:00/08:00 UTC (midnight Pacific) are inferred from the
     * documented examples. To be confirmed during validation.
     */
    public function getReportingTimezone(): string
    {
        return self::TIMEZONE;
    }

    /**
     * "Data used to calculate metrics may be delayed up to 48 hours."
     */
    public function getDataLatencyDays(): int
    {
        return 3;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $tz       = new \DateTimeZone(self::TIMEZONE);
        $oldest   = (new \DateTimeImmutable('now', $tz))->modify('-' . self::HISTORY_DAYS . ' days');
        $earliest = new \DateTimeImmutable($oldest->format('Y-m-d') . ' 00:00:00');
        $start    = $range->start < $earliest ? $earliest : $range->start;
        $path     = '/' . rawurlencode($account->externalId) . '/insights';
        $values   = [];

        for ($day = $start; $day <= $range->end; $day = $day->modify('+1 day')) {
            $date  = $day->format('Y-m-d');
            $since = new \DateTimeImmutable($date . ' 00:00:00', $tz);
            $query = [
                'period'      => 'day',
                'metric_type' => 'total_value',
                'since'       => $since->getTimestamp(),
                'until'       => $since->modify('+1 day')->getTimestamp(),
            ];

            foreach ([self::DAILY_METRICS, self::OPTIONAL_DAILY_METRICS] as $index => $metrics) {
                $data = $index === 0
                    ? $this->graph($account->token, $path, $query + ['metric' => implode(',', array_keys($metrics))])
                    : $this->graphOptional($account->token, $path, $query + ['metric' => implode(',', array_keys($metrics))]);

                foreach ($data['data'] ?? [] as $series) {
                    $name  = (string) ($series['name'] ?? '');
                    $value = $series['total_value']['value'] ?? null;

                    if (isset($metrics[$name]) && is_numeric($value)) {
                        [$key, $kind] = $metrics[$name];
                        $values[]     = new MetricValue($key, $date, (float) $value, $kind, $name);
                    }
                }
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $profile = $this->graph($account->token, '/' . rawurlencode($account->externalId), ['fields' => 'followers_count,follows_count,media_count']);
        $today   = (new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
        $values  = [];

        foreach (self::PROFILE_GAUGES as $field => $key) {
            if (isset($profile[$field]) && is_numeric($profile[$field])) {
                $values[] = new MetricValue($key, $today, (float) $profile[$field], MetricKind::Gauge, $field);
            }
        }

        return $values;
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $query = ['fields' => 'id,caption,media_type,media_product_type,permalink,timestamp,thumbnail_url'];
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && isset($state['after'])) {
            $query['after'] = (string) $state['after'];
        }

        $data  = $this->graph($account->token, '/' . rawurlencode($account->externalId) . '/media', $query);
        $items = [];

        foreach (ResponseData::rows($data['data'] ?? null) as $media) {
            $permalink = (string) ($media['permalink'] ?? '');
            $items[]   = new PostItem(
                (string) $media['id'],
                strtolower((string) ($media['media_product_type'] ?? $media['media_type'] ?? 'media')),
                mb_substr(trim((string) ($media['caption'] ?? '')), 0, 200),
                str_starts_with($permalink, 'https://') ? $permalink : '',
                ResponseData::time($media['timestamp'] ?? null),
                (string) ($media['thumbnail_url'] ?? '')
            );
        }

        $after = $data['paging']['cursors']['after'] ?? null;
        $next  = !empty($data['paging']['next']) && \is_string($after) ? json_encode(['after' => $after]) : null;

        return new PostPage($items, $next ?: null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        return $this->readPosts($externalIds, function (string $mediaId) use ($account): array {
            $path  = '/' . rawurlencode($mediaId);
            $media = $this->graph($account->token, $path, ['fields' => 'media_type,media_product_type,like_count,comments_count']);

            $values = [];

            if (is_numeric($media['like_count'] ?? null)) {
                $values['core.reactions'] = (float) $media['like_count'];
            }

            if (is_numeric($media['comments_count'] ?? null)) {
                $values['core.comments'] = (float) $media['comments_count'];
            }

            $product = strtoupper((string) ($media['media_product_type'] ?? ''));

            // "Insights data is not available for any media within an Instagram Media album" and albums
            // themselves are not listed for insights; their counts above are kept.
            if (($media['media_type'] ?? '') !== 'CAROUSEL_ALBUM' && isset(self::MEDIA_METRICS[$product])) {
                $insights = $this->graphOptional($account->token, $path . '/insights', ['metric' => implode(',', self::MEDIA_METRICS[$product])]);

                foreach ($insights['data'] ?? [] as $series) {
                    $name  = (string) ($series['name'] ?? '');
                    $value = $series['values'][0]['value'] ?? $series['total_value']['value'] ?? null;

                    if (isset(self::MEDIA_METRIC_KEYS[$name]) && is_numeric($value)) {
                        $values[self::MEDIA_METRIC_KEYS[$name]] = (float) $value;
                    }
                }
            }

            return $values;
        });
    }

    /**
     * Follower demographics (lifetime, this_month); not returned below 100 followers.
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $values = [];
        $path   = '/' . rawurlencode($account->externalId) . '/insights';

        foreach (self::DEMOGRAPHIC_BREAKDOWNS as $breakdown) {
            $data = $this->graphOptional($account->token, $path, [
                'metric'      => 'follower_demographics',
                'period'      => 'lifetime',
                'timeframe'   => 'this_month',
                'metric_type' => 'total_value',
                'breakdown'   => $breakdown,
            ]);

            foreach ($data['data'] ?? [] as $series) {
                foreach ($series['total_value']['breakdowns'] ?? [] as $group) {
                    $keys     = (array) ($group['dimension_keys'] ?? []);
                    $position = array_search($breakdown, $keys, true);

                    foreach ($group['results'] ?? [] as $result) {
                        $dimensionValues = (array) ($result['dimension_values'] ?? []);
                        $dimensionValue  = $position !== false ? ($dimensionValues[$position] ?? null) : end($dimensionValues);

                        if ($dimensionValue !== null && $dimensionValue !== false && is_numeric($result['value'] ?? null)) {
                            $values[] = new AudienceValue($breakdown, (string) $dimensionValue, 'core.followers', (float) $result['value']);
                        }
                    }
                }
            }
        }

        return $values;
    }

    /**
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function graph(TokenSet $token, string $path, array $query = []): array
    {
        return $this->call(fn () => $this->api()->get(self::GRAPH . $path, $query + ['access_token' => $token->accessToken]))->json();
    }

    /**
     * Like graph(), but "invalid parameter" (100) and "not enough viewers" (10) yield no data.
     *
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function graphOptional(TokenSet $token, string $path, array $query = []): array
    {
        try {
            return $this->graph($token, $path, $query);
        } catch (ApiException $e) {
            if (\in_array($e->providerErrorCode, self::SKIPPABLE_ERRORS, true)) {
                $this->leftOut((string) ($query['metric'] ?? $path) . (isset($query['breakdown']) ? ' by ' . $query['breakdown'] : ''), $e);

                return [];
            }

            throw $e;
        }
    }

    /**
     * @param   callable(): ApiResponse  $request
     */
    private function call(callable $request): ApiResponse
    {
        try {
            return $request();
        } catch (ApiException $e) {
            throw MetaErrors::classify($e);
        }
    }

    /**
     * @param   array<string, string>  $query
     */
    private function tokenRequest(array $query): TokenSet
    {
        return $this->parseTokenResponse($this->call(fn () => $this->api()->get($this->getTokenEndpoint(), $query))->json());
    }
}
