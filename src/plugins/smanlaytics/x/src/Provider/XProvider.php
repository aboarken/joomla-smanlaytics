<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_x
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\X\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ResponseData;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * X through the X API v2 (api.x.com) with OAuth 2.0 Authorization Code + PKCE.
 *
 * X bills API usage per request; this provider keeps calls to the minimum the dashboard needs.
 * Verified against docs.x.com on 2026-12-17; see docs/providers/x.md.
 *
 * @since  0.8.0
 */
final class XProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface
{
    private const API = 'https://api.x.com/2';

    /**
     * /2/users/{id}/tweets: max_results 5–100; /2/tweets: up to 100 ids.
     */
    private const PAGE_SIZE = 100;

    /**
     * public_metrics of the user (UserPublicMetrics).
     *
     * @var array<string, string>
     */
    private const USER_GAUGES = [
        'followers_count' => 'core.followers',
        'following_count' => 'x.following_count',
        'post_count'      => 'x.post_count',
        'listed_count'    => 'x.listed_count',
    ];

    /**
     * public_metrics of a post (PostPublicMetrics), lifetime values.
     *
     * @var array<string, string>
     */
    private const POST_METRICS = [
        'impression_count' => 'core.impressions',
        'like_count'       => 'core.reactions',
        'reply_count'      => 'core.comments',
        'repost_count'     => 'core.shares',
        'quote_count'      => 'x.quotes',
        'bookmark_count'   => 'core.saves',
    ];

    /**
     * X's API description uses the new names; an older page of its documentation still shows these.
     */
    private const FORMER_NAMES = ['post_count' => 'tweet_count', 'repost_count' => 'retweet_count'];

    public function getKey(): string
    {
        return 'x';
    }

    public function getName(): string
    {
        return 'X';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['tweet.read', 'users.read', 'offline.access'],
            true,
            true,
            'https://docs.x.com/x-api/getting-started/about-x-api',
            true
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_X_SETUP_1', [
                'X Developer Console' => 'https://console.x.com/',
                'Prices (X guide)' => 'https://docs.x.com/x-api/getting-started/pricing',
            ]),
            new SetupStep('PLG_SMANLAYTICS_X_SETUP_2', [
                'Getting access (X guide)' => 'https://docs.x.com/x-api/getting-started/getting-access',
            ]),
            new SetupStep('PLG_SMANLAYTICS_X_SETUP_3', [
                'X Developer Console' => 'https://console.x.com/',
                'App settings (X guide)' => 'https://docs.x.com/fundamentals/developer-apps',
            ]),
            new SetupStep('PLG_SMANLAYTICS_X_SETUP_4'),
            new SetupStep('PLG_SMANLAYTICS_X_SETUP_5', permissions: [
                'tweet.read' => 'PLG_SMANLAYTICS_X_PERMISSION_1',
                'users.read' => 'PLG_SMANLAYTICS_X_PERMISSION_2',
                'offline.access' => 'PLG_SMANLAYTICS_X_PERMISSION_3',
            ], note: 'PLG_SMANLAYTICS_X_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_X_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['api.x.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://x.com/i/oauth2/authorize';
    }

    protected function getTokenEndpoint(): string
    {
        return self::API . '/oauth2/token';
    }

    protected function getRevokeEndpoint(): string
    {
        return self::API . '/oauth2/revoke';
    }

    /**
     * Confidential clients authenticate with HTTP Basic (client ID and secret).
     */
    protected function getTokenEndpointAuthMethod(): string
    {
        return self::AUTH_CLIENT_SECRET_BASIC;
    }

    /**
     * Revokes the refresh token, then the access token. The live API requires `token_type_hint`
     * ("Missing required parameter [token_type_hint]", checked 2026-12-18), although the examples in
     * X's documentation leave it out.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        $tokens = array_filter(['refresh_token' => $token->refreshToken, 'access_token' => $token->accessToken]);

        foreach ($tokens as $hint => $value) {
            [$form, $headers] = $this->clientAuthentication($app, ['token' => (string) $value, 'token_type_hint' => $hint]);
            $this->api()->postForm($this->getRevokeEndpoint(), $form, $headers);
        }
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me = $this->me($token);

        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['username'] ?? ''));
    }

    /**
     * One authorization covers the signed-in X account.
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $me = $this->me($token);

        if (empty($me['id'])) {
            return [];
        }

        return [new AccountDescriptor(
            (string) $me['id'],
            'account',
            (string) ($me['name'] ?? $me['username'] ?? $me['id']),
            isset($me['username']) ? '@' . $me['username'] : '',
            str_starts_with((string) ($me['profile_image_url'] ?? ''), 'https://') ? (string) $me['profile_image_url'] : '',
            null,
            'UTC'
        )];
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $me = $this->me($account->token);

        return ($me['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($me['username'] ?? ''))
            : new ConnectionStatus(false, 'The authorization belongs to a different X account.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::USER_GAUGES as $field => $key) {
            $definitions[] = new MetricDefinition($key, MetricKind::Gauge, 'public_metrics.' . $field);
        }

        foreach (self::POST_METRICS as $field => $key) {
            $definitions[] = new MetricDefinition($key, MetricKind::Counter, 'public_metrics.' . $field);
        }

        return $definitions;
    }

    public function getReportingTimezone(): string
    {
        return 'UTC';
    }

    public function getDataLatencyDays(): int
    {
        return 0;
    }

    /**
     * X offers no account-level daily analytics (only per-post analytics); history is built from
     * daily snapshots and per-post values.
     */
    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $metrics = $this->me($account->token)['public_metrics'] ?? [];
        $today   = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d');
        $values  = [];

        foreach (self::USER_GAUGES as $field => $key) {
            $value = $this->figure($metrics, $field);

            if ($value !== null) {
                $values[] = new MetricValue($key, $today, $value, MetricKind::Gauge, 'public_metrics.' . $field);
            }
        }

        return $values;
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $query = ['max_results' => self::PAGE_SIZE, 'post.fields' => 'created_at,text'];
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && isset($state['token'])) {
            $query['pagination_token'] = (string) $state['token'];
        }

        $url   = self::API . '/users/' . rawurlencode($account->externalId) . '/tweets';
        $data  = $this->get($url, $query, $account->token);
        $items = [];

        foreach (ResponseData::rows($data['data'] ?? null) as $post) {
            $items[] = new PostItem(
                (string) $post['id'],
                'post',
                mb_substr(trim((string) ($post['text'] ?? '')), 0, 200),
                '',
                ResponseData::time($post['created_at'] ?? null)
            );
        }

        $next = $data['meta']['next_token'] ?? null;

        return new PostPage($items, \is_string($next) && $next !== '' ? json_encode(['token' => $next]) ?: null : null);
    }

    /**
     * Public metrics of up to 100 posts per request (GET /2/tweets?ids=…).
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $result = [];

        foreach (array_chunk(array_values(array_unique($externalIds)), self::PAGE_SIZE) as $chunk) {
            $query = ['ids' => implode(',', $chunk), 'post.fields' => 'public_metrics'];
            $data  = $this->get(self::API . '/tweets', $query, $account->token);

            foreach (ResponseData::rows($data['data'] ?? null) as $post) {
                $metrics = $post['public_metrics'] ?? [];
                $values  = [];

                foreach (self::POST_METRICS as $field => $key) {
                    $value = $this->figure($metrics, $field);

                    if ($value !== null) {
                        $values[$key] = $value;
                    }
                }

                $result[] = new PostMetrics((string) $post['id'], $values);
            }
        }

        return $result;
    }

    /**
     * @param   array<string, mixed>  $metrics
     */
    private function figure(array $metrics, string $field): ?float
    {
        $value = $metrics[$field] ?? $metrics[self::FORMER_NAMES[$field] ?? ''] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Not offered by the X API v2.
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * @return  array<mixed>
     */
    private function me(TokenSet $token): array
    {
        $query = ['user.fields' => 'public_metrics,username,name,profile_image_url'];
        $data  = $this->get(self::API . '/users/me', $query, $token);

        return \is_array($data['data'] ?? null) ? $data['data'] : [];
    }

    /**
     * GET with the user's token. X answers a token it does not recognise as a user token with
     * HTTP 403 "Authenticating with OAuth 2.0 Application-Only is forbidden for this endpoint"
     * (checked 2026-12-18) instead of 401; the remedy is the same, so it is treated as an
     * authorization failure ("Reauthorisation required").
     *
     * @param   array<string, scalar>  $query
     *
     * @return  array<mixed>
     */
    private function get(string $url, array $query, TokenSet $token): array
    {
        try {
            return $this->api()->get($url, $query, $this->bearer($token))->json();
        } catch (ApiException $e) {
            if ($e->httpStatus === 403 && stripos($e->getMessage(), 'Application-Only') !== false) {
                throw new ApiException($e->getMessage(), ApiException::AUTH, 403, $e->providerErrorCode, null, $e);
            }

            throw $e;
        }
    }
}
