<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_facebook
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Facebook\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\DiscoveryDiagnosticsInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DiscoveryProblem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricDefinition;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\SetupStep;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Facebook Pages through Facebook Login and the Meta Graph API.
 *
 * Verified against developers.facebook.com on 2026-12-17; see docs/providers/facebook.md for the
 * sources, the deprecated metrics that are deliberately not used, and the open points to check
 * during live validation.
 *
 * @since  0.5.0
 */
final class FacebookProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface, DiscoveryDiagnosticsInterface
{
    /**
     * Graph API version this integration was written against.
     */
    public const API_VERSION = 'v27.0';

    private const GRAPH = 'https://graph.facebook.com/' . self::API_VERSION;

    /**
     * Graph API error codes (developers.facebook.com/docs/graph-api/guides/error-handling).
     */
    private const AUTH_ERRORS  = ['190'];
    private const QUOTA_ERRORS = ['4', '17', '32', '613', '80001'];
    private const INVALID_PARAMETER = '100';

    /**
     * Only 90 days of insights can be requested at a time.
     */
    private const MAX_RANGE_DAYS = 90;

    /**
     * Page Insights metrics (period=day) listed as active in the Graph API reference.
     * Deprecated metrics (page_impressions*, page_fans, page_fan_adds) are not used.
     *
     * @var array<string, array{0: string, 1: MetricKind}>
     */
    private const PAGE_METRICS = [
        'page_post_engagements'        => ['core.engagements', MetricKind::Counter],
        'page_video_views'             => ['core.video_views', MetricKind::Counter],
        'page_media_view'              => ['facebook.media_views', MetricKind::Counter],
        'page_total_media_view_unique' => ['facebook.media_viewers', MetricKind::Unique],
        'page_views_total'             => ['facebook.page_views', MetricKind::Counter],
        'page_daily_follows_unique'    => ['facebook.daily_follows', MetricKind::Counter],
        'page_daily_unfollows_unique'  => ['facebook.daily_unfollows', MetricKind::Counter],
    ];

    /**
     * Daily reactions broken down by type (value is an object).
     */
    private const REACTIONS_METRIC = 'page_actions_post_reactions_total';

    /**
     * Lifetime post insights metrics listed as active.
     *
     * @var array<string, string>
     */
    private const POST_METRICS = [
        'post_media_view'              => 'facebook.media_views',
        'post_total_media_view_unique' => 'facebook.media_viewers',
        'post_clicks'                  => 'core.clicks',
    ];

    private const POST_REACTIONS_METRIC = 'post_reactions_by_type_total';

    /**
     * Reaction types Meta reports; values are stored per type and summed into core.reactions.
     */
    private const REACTION_TYPES = ['like', 'love', 'wow', 'haha', 'sorry', 'anger'];

    public function getKey(): string
    {
        return 'facebook';
    }

    public function getName(): string
    {
        return 'Facebook Pages';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['pages_show_list', 'business_management', 'pages_read_engagement', 'pages_read_user_content', 'read_insights'],
            false,
            true,
            'https://developers.facebook.com/docs/pages-api',
            // Confirmed with a real Page on 2026-12-26: connected, synchronised, figures compared by the site owner.
            false
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_FACEBOOK_SETUP_1', [
                'Register as a Meta developer' => 'https://developers.facebook.com/docs/development/register',
            ]),
            new SetupStep('PLG_SMANLAYTICS_FACEBOOK_SETUP_2', [
                'Create a Meta app' => 'https://developers.facebook.com/apps/creation/',
                'Create an app (Meta guide)' => 'https://developers.facebook.com/docs/development/create-an-app',
            ]),
            new SetupStep('PLG_SMANLAYTICS_FACEBOOK_SETUP_3', [
                'Meta App Dashboard' => 'https://developers.facebook.com/apps/',
            ], permissions: [
                'pages_show_list' => 'PLG_SMANLAYTICS_FACEBOOK_PERMISSION_1',
                'business_management' => 'PLG_SMANLAYTICS_FACEBOOK_PERMISSION_5',
                'pages_read_engagement' => 'PLG_SMANLAYTICS_FACEBOOK_PERMISSION_2',
                'pages_read_user_content' => 'PLG_SMANLAYTICS_FACEBOOK_PERMISSION_3',
                'read_insights' => 'PLG_SMANLAYTICS_FACEBOOK_PERMISSION_4',
            ], note: 'PLG_SMANLAYTICS_FACEBOOK_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_FACEBOOK_SETUP_4', [
                'Facebook Login settings (Meta guide)' => 'https://developers.facebook.com/docs/facebook-login/web',
            ]),
            new SetupStep('PLG_SMANLAYTICS_FACEBOOK_SETUP_5', [
                'App roles (Meta guide)' => 'https://developers.facebook.com/docs/development/build-and-test/app-roles',
                'App modes (Meta guide)' => 'https://developers.facebook.com/docs/development/build-and-test/app-modes',
            ]),
            new SetupStep('PLG_SMANLAYTICS_FACEBOOK_SETUP_6'),
            new SetupStep('PLG_SMANLAYTICS_FACEBOOK_SETUP_SIGN_IN', atSignIn: true),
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

    /**
     * PKCE is not described for the Facebook Login manual flow; the single-use state protects the callback.
     */
    protected function usesPkce(): bool
    {
        return false;
    }

    protected function getScopeSeparator(): string
    {
        return ',';
    }

    /**
     * Exchanges the code for a short-lived user token and that for a long-lived one (about 60 days).
     * Page tokens obtained with the long-lived token are documented as not expiring.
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
     * Facebook issues no refresh tokens: an expired user token requires a new authorization.
     */
    public function refreshToken(AppCredentials $app, TokenSet $token): TokenSet
    {
        throw new ApiException('Facebook access cannot be refreshed; the account must be reauthorised.', ApiException::AUTH);
    }

    /**
     * Permissions only this integration needs. pages_show_list and pages_read_engagement are also used
     * by the Instagram integration, which normally shares the same Meta app, so they are not revoked.
     */
    private const EXCLUSIVE_PERMISSIONS = ['pages_read_user_content', 'read_insights'];

    /**
     * Removes the permissions only this integration uses (DELETE /me/permissions/{permission}).
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        foreach (self::EXCLUSIVE_PERMISSIONS as $permission) {
            $this->call(fn () => $this->api()->delete(self::GRAPH . '/me/permissions/' . $permission, ['access_token' => $token->accessToken]));
        }
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me = $this->graph($token->accessToken, '/me', ['fields' => 'id,name']);

        // An app-scoped user ID: stable for this app.
        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['name'] ?? ''));
    }

    /**
     * Pages the user has a role on and for which they can see insights (ANALYZE task).
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $accounts = [];
        $query    = ['fields' => 'id,name,access_token,tasks,category', 'limit' => 100];

        for ($page = 0; $page < 20; $page++) {
            $data = $this->graph($token->accessToken, '/me/accounts', $query);

            foreach ($data['data'] ?? [] as $item) {
                $tasks = array_map('strval', (array) ($item['tasks'] ?? []));

                if (!\in_array('ANALYZE', $tasks, true) || empty($item['access_token'])) {
                    continue;
                }

                $accounts[] = new AccountDescriptor(
                    (string) $item['id'],
                    'page',
                    (string) ($item['name'] ?? $item['id']),
                    '',
                    '',
                    new TokenSet((string) $item['access_token']),
                    'America/Los_Angeles'
                );
            }

            $after = $data['paging']['cursors']['after'] ?? null;

            if (empty($data['paging']['next']) || !\is_string($after)) {
                break;
            }

            $query['after'] = $after;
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
            $this->graph($token->accessToken, '/me/accounts', ['fields' => 'id,name'])['data'] ?? []
        );

        return $pages ? new DiscoveryProblem(DiscoveryProblem::ROLE, $pages) : null;
    }

    /**
     * Permissions the user has not granted (GET /me/permissions), among the ones this integration requests.
     *
     * @return  list<string>
     */
    private function missingPermissions(TokenSet $token): array
    {
        $granted = [];

        foreach ($this->graph($token->accessToken, '/me/permissions')['data'] ?? [] as $item) {
            if (($item['status'] ?? '') === 'granted') {
                $granted[] = (string) ($item['permission'] ?? '');
            }
        }

        return array_values(array_diff($this->getCapabilities()->scopes, $granted));
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $page = $this->graph($account->token->accessToken, '/' . rawurlencode($account->externalId), ['fields' => 'id,name']);

        return ($page['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($page['name'] ?? ''))
            : new ConnectionStatus(false, 'The Page could not be read with the stored Page token.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::PAGE_METRICS as $source => [$key, $kind]) {
            $definitions[] = new MetricDefinition($key, $kind, $source);
        }

        $definitions[] = new MetricDefinition('core.reactions', MetricKind::Counter, self::REACTIONS_METRIC);

        foreach (self::REACTION_TYPES as $type) {
            $definitions[] = new MetricDefinition('facebook.reactions_' . $type, MetricKind::Counter, self::REACTIONS_METRIC);
        }

        $definitions[] = new MetricDefinition('core.follower_change', MetricKind::Counter, 'page_daily_follows_unique-page_daily_unfollows_unique');
        $definitions[] = new MetricDefinition('core.followers', MetricKind::Gauge, 'followers_count');
        $definitions[] = new MetricDefinition('core.clicks', MetricKind::Counter, 'post_clicks');
        $definitions[] = new MetricDefinition('core.shares', MetricKind::Counter, 'shares.count');

        return $definitions;
    }

    /**
     * Not stated in the documentation; inferred from documented end_time values (07:00/08:00 UTC,
     * i.e. midnight Pacific). To be confirmed during live validation.
     */
    public function getReportingTimezone(): string
    {
        return 'America/Los_Angeles';
    }

    /**
     * "Most metrics will update once every 24 hours."
     */
    public function getDataLatencyDays(): int
    {
        return 3;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $values  = [];
        $follows = [];

        foreach ($this->windows($range) as $window) {
            $metrics = array_merge(array_keys(self::PAGE_METRICS), [self::REACTIONS_METRIC]);

            foreach ($metrics as $metric) {
                foreach ($this->insightValues($account, $metric, $window, $range) as [$date, $value]) {
                    if ($metric === self::REACTIONS_METRIC) {
                        array_push($values, ...$this->reactionValues($date, $value));
                        continue;
                    }

                    if (!is_numeric($value)) {
                        continue;
                    }

                    [$key, $kind] = self::PAGE_METRICS[$metric];
                    $values[]     = new MetricValue($key, $date, (float) $value, $kind, $metric);

                    if ($metric === 'page_daily_follows_unique' || $metric === 'page_daily_unfollows_unique') {
                        $follows[$date][$metric] = (float) $value;
                    }
                }
            }
        }

        foreach ($follows as $date => $pair) {
            if (isset($pair['page_daily_follows_unique'], $pair['page_daily_unfollows_unique'])) {
                $values[] = new MetricValue(
                    'core.follower_change',
                    $date,
                    $pair['page_daily_follows_unique'] - $pair['page_daily_unfollows_unique'],
                    MetricKind::Counter,
                    'page_daily_follows_unique-page_daily_unfollows_unique'
                );
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $page  = $this->graph($account->token->accessToken, '/' . rawurlencode($account->externalId), ['fields' => 'followers_count']);
        $today = (new \DateTimeImmutable('now', new \DateTimeZone($this->getReportingTimezone())))->format('Y-m-d');

        if (!isset($page['followers_count']) || !is_numeric($page['followers_count'])) {
            return [];
        }

        return [new MetricValue('core.followers', $today, (float) $page['followers_count'], MetricKind::Gauge, 'followers_count')];
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $query = ['fields' => 'id,message,created_time,permalink_url,full_picture', 'limit' => 100];
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && isset($state['after'])) {
            $query['after'] = (string) $state['after'];
        }

        $data  = $this->graph($account->token->accessToken, '/' . rawurlencode($account->externalId) . '/published_posts', $query);
        $items = [];

        foreach ($data['data'] ?? [] as $post) {
            $message   = trim((string) ($post['message'] ?? ''));
            $permalink = (string) ($post['permalink_url'] ?? '');
            $items[]   = new PostItem(
                (string) $post['id'],
                'post',
                mb_substr($message, 0, 200),
                str_starts_with($permalink, 'https://') ? $permalink : '',
                isset($post['created_time']) ? new \DateTimeImmutable((string) $post['created_time']) : null,
                (string) ($post['full_picture'] ?? '')
            );
        }

        $after = $data['paging']['cursors']['after'] ?? null;
        $next  = !empty($data['paging']['next']) && \is_string($after) ? json_encode(['after' => $after]) : null;

        return new PostPage($items, $next ?: null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $result = [];
        $token  = $account->token->accessToken;

        foreach (array_values(array_unique($externalIds)) as $postId) {
            $values = [];
            $path   = '/' . rawurlencode($postId);

            $metrics = array_merge(array_keys(self::POST_METRICS), [self::POST_REACTIONS_METRIC]);
            $data    = $this->graphOptional($token, $path . '/insights', ['metric' => implode(',', $metrics), 'period' => 'lifetime']);

            foreach ($data['data'] ?? [] as $series) {
                $name  = (string) ($series['name'] ?? '');
                $value = $series['values'][0]['value'] ?? null;

                if ($name === self::POST_REACTIONS_METRIC && \is_array($value)) {
                    $values['core.reactions'] = (float) array_sum(array_filter($value, 'is_numeric'));
                } elseif (isset(self::POST_METRICS[$name]) && is_numeric($value)) {
                    $values[self::POST_METRICS[$name]] = (float) $value;
                }
            }

            $post = $this->graphOptional($token, $path, ['fields' => 'shares']);

            if (isset($post['shares']['count']) && is_numeric($post['shares']['count'])) {
                $values['core.shares'] = (float) $post['shares']['count'];
            }

            $result[] = new PostMetrics($postId, $values);
        }

        return $result;
    }

    /**
     * Page audience breakdowns are not collected: the breakdown metrics available after the 2025
     * deprecations could not be confirmed in the documentation (see docs/providers/facebook.md).
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * Daily values of one insights metric within a window, keyed to the reported day.
     *
     * @return  list<array{0: string, 1: mixed}>
     */
    private function insightValues(AccountContext $account, string $metric, DateRange $window, DateRange $range): array
    {
        // The first end_time of a since/until query is the "since" date plus one day, so the end of
        // the window is moved one day on.
        $query = [
            'metric' => $metric,
            'period' => 'day',
            'since'  => $window->startDate(),
            'until'  => $window->end->modify('+1 day')->format('Y-m-d'),
        ];

        $data = $this->graphOptional($account->token->accessToken, '/' . rawurlencode($account->externalId) . '/insights', $query);
        $tz   = new \DateTimeZone($this->getReportingTimezone());
        $rows = [];

        foreach ($data['data'] ?? [] as $series) {
            if (($series['name'] ?? '') !== $metric || ($series['period'] ?? 'day') !== 'day') {
                continue;
            }

            foreach ($series['values'] ?? [] as $point) {
                if (!isset($point['end_time'])) {
                    continue;
                }

                // A daily value ends at midnight Pacific of the following day.
                $date = (new \DateTimeImmutable((string) $point['end_time']))->setTimezone($tz)->modify('-1 day')->format('Y-m-d');

                if ($date >= $range->startDate() && $date <= $range->endDate()) {
                    $rows[] = [$date, $point['value'] ?? null];
                }
            }
        }

        return $rows;
    }

    /**
     * @return  list<MetricValue>
     */
    private function reactionValues(string $date, mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $values = [];
        $total  = 0.0;

        foreach ($value as $type => $count) {
            if (!is_numeric($count)) {
                continue;
            }

            $total += (float) $count;

            if (\in_array($type, self::REACTION_TYPES, true)) {
                $values[] = new MetricValue('facebook.reactions_' . $type, $date, (float) $count, MetricKind::Counter, self::REACTIONS_METRIC);
            }
        }

        $values[] = new MetricValue('core.reactions', $date, $total, MetricKind::Counter, self::REACTIONS_METRIC);

        return $values;
    }

    /**
     * Splits a range into windows of at most 90 days.
     *
     * @return  list<DateRange>
     */
    private function windows(DateRange $range): array
    {
        $windows = [];
        $start   = $range->start;

        while ($start <= $range->end) {
            $end       = min($start->modify('+' . (self::MAX_RANGE_DAYS - 1) . ' days'), $range->end);
            $windows[] = new DateRange($start, $end);
            $start     = $end->modify('+1 day');
        }

        return $windows;
    }

    /**
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function graph(string $accessToken, string $path, array $query = []): array
    {
        return $this->call(fn () => $this->api()->get(self::GRAPH . $path, $query + ['access_token' => $accessToken]))->json();
    }

    /**
     * Like graph(), but an "invalid parameter" error (e.g. a metric Meta has withdrawn) yields no data
     * instead of failing the whole request.
     *
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function graphOptional(string $accessToken, string $path, array $query = []): array
    {
        try {
            return $this->graph($accessToken, $path, $query);
        } catch (ApiException $e) {
            if ($e->providerErrorCode === self::INVALID_PARAMETER) {
                return [];
            }

            throw $e;
        }
    }

    /**
     * Maps Graph API error codes to error categories (190 → reauthorise, rate limits → quota).
     *
     * @param   callable(): \Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiResponse  $request
     */
    private function call(callable $request): \Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiResponse
    {
        try {
            return $request();
        } catch (ApiException $e) {
            $category = match (true) {
                \in_array($e->providerErrorCode, self::AUTH_ERRORS, true)  => ApiException::AUTH,
                \in_array($e->providerErrorCode, self::QUOTA_ERRORS, true) => ApiException::QUOTA,
                default                                                    => $e->category,
            };

            if ($category === $e->category) {
                throw $e;
            }

            throw new ApiException($e->getMessage(), $category, $e->httpStatus, $e->providerErrorCode, $e->retryAfterSeconds, $e);
        }
    }

    /**
     * The token endpoint is called with GET, as documented for the manual Facebook Login flow.
     *
     * @param   array<string, string>  $query
     */
    private function tokenRequest(array $query): TokenSet
    {
        return $this->parseTokenResponse($this->call(fn () => $this->api()->get($this->getTokenEndpoint(), $query))->json());
    }
}
