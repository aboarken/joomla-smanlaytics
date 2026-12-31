<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_tiktok
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Tiktok\Provider;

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
 * TikTok through Login Kit for Web and the Display API (open.tiktokapis.com/v2).
 *
 * The Display API reports current lifetime totals only; there are no daily figures. History is
 * built from daily snapshots, starting on the day an account is connected.
 *
 * Verified against developers.tiktok.com on 2026-12-17; see docs/providers/tiktok.md.
 *
 * @since  0.8.0
 */
final class TiktokProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface
{
    private const API = 'https://open.tiktokapis.com/v2';

    /**
     * "Maximum is 20" (video list) / "Up to 20 video IDs" (video query).
     */
    private const PAGE_SIZE = 20;

    private const USER_FIELDS  = 'open_id,display_name,username,avatar_url,follower_count,following_count,likes_count,video_count';
    private const VIDEO_FIELDS = 'id,create_time,title,video_description,share_url,cover_image_url,like_count,comment_count,share_count,view_count';

    /**
     * Error codes meaning the user must authorise again.
     */
    private const AUTH_ERRORS = ['access_token_invalid', 'scope_not_authorized'];

    /**
     * User info stats stored as gauges.
     *
     * @var array<string, string>
     */
    private const ACCOUNT_GAUGES = [
        'follower_count'  => 'core.followers',
        'following_count' => 'tiktok.following_count',
        'likes_count'     => 'tiktok.likes_total',
        'video_count'     => 'tiktok.video_count',
    ];

    /**
     * Video object counts (lifetime).
     *
     * @var array<string, string>
     */
    private const VIDEO_COUNTS = [
        'view_count'    => 'core.video_views',
        'like_count'    => 'core.reactions',
        'comment_count' => 'core.comments',
        'share_count'   => 'core.shares',
    ];

    public function getKey(): string
    {
        return 'tiktok';
    }

    public function getName(): string
    {
        return 'TikTok';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['user.info.basic', 'user.info.profile', 'user.info.stats', 'video.list'],
            true,
            true,
            'https://developers.tiktok.com/doc/display-api-overview',
            true,
            staticRedirectUri: true
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_TIKTOK_SETUP_1', [
                'Sign up at TikTok for Developers' => 'https://developers.tiktok.com/signup',
            ]),
            new SetupStep('PLG_SMANLAYTICS_TIKTOK_SETUP_2', [
                'Manage apps' => 'https://developers.tiktok.com/apps/',
                'Register your app (TikTok guide)' => 'https://developers.tiktok.com/doc/getting-started-create-an-app',
            ]),
            new SetupStep('PLG_SMANLAYTICS_TIKTOK_SETUP_3', [
                'Add a sandbox (TikTok guide)' => 'https://developers.tiktok.com/doc/add-a-sandbox',
            ]),
            new SetupStep('PLG_SMANLAYTICS_TIKTOK_SETUP_4', [
                'Login Kit for Web (TikTok guide)' => 'https://developers.tiktok.com/doc/login-kit-web',
            ]),
            new SetupStep('PLG_SMANLAYTICS_TIKTOK_SETUP_5', [
                'Scopes (TikTok guide)' => 'https://developers.tiktok.com/doc/tiktok-api-scopes',
            ], permissions: [
                'user.info.basic' => 'PLG_SMANLAYTICS_TIKTOK_PERMISSION_1',
                'user.info.profile' => 'PLG_SMANLAYTICS_TIKTOK_PERMISSION_2',
                'user.info.stats' => 'PLG_SMANLAYTICS_TIKTOK_PERMISSION_3',
                'video.list' => 'PLG_SMANLAYTICS_TIKTOK_PERMISSION_4',
            ], note: 'PLG_SMANLAYTICS_TIKTOK_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_TIKTOK_SETUP_6'),
            new SetupStep('PLG_SMANLAYTICS_TIKTOK_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['open.tiktokapis.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://www.tiktok.com/v2/auth/authorize/';
    }

    protected function getTokenEndpoint(): string
    {
        return self::API . '/oauth/token/';
    }

    protected function getRevokeEndpoint(): string
    {
        return self::API . '/oauth/revoke/';
    }

    /**
     * code_verifier is "Required for mobile and desktop apps"; it is not used for web apps.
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
     * TikTok names the client identifier "client_key".
     */
    public function getAuthorizationUrl(AppCredentials $app, string $state, string $codeChallenge): string
    {
        $query = http_build_query([
            'client_key'    => $app->clientId,
            'scope'         => implode(',', $this->getCapabilities()->scopes),
            'response_type' => 'code',
            'redirect_uri'  => $app->redirectUri,
            'state'         => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return $this->getAuthorizeEndpoint() . '?' . $query;
    }

    /**
     * @param   array<string, string>  $form
     *
     * @return  array{0: array<string, string>, 1: array<string, string>}
     */
    protected function clientAuthentication(AppCredentials $app, array $form): array
    {
        return [$form + ['client_key' => $app->clientId, 'client_secret' => $app->clientSecret], []];
    }

    /**
     * TikTok names the refresh-token lifetime "refresh_expires_in" and may report token errors in a
     * 200 response ({"error": "invalid_grant", "error_description": …}).
     *
     * @param   array<mixed>  $data
     */
    protected function parseTokenResponse(array $data, ?int $now = null): TokenSet
    {
        if (isset($data['error']) && \is_string($data['error']) && empty($data['access_token'])) {
            throw new ApiException(
                'TikTok token error: ' . $data['error'],
                $data['error'] === 'invalid_grant' ? ApiException::AUTH : ApiException::PERMANENT,
                200,
                $data['error']
            );
        }

        if (!isset($data['refresh_token_expires_in']) && isset($data['refresh_expires_in'])) {
            $data['refresh_token_expires_in'] = $data['refresh_expires_in'];
        }

        return parent::parseTokenResponse($data, $now);
    }

    /**
     * Revokes the access token (POST /v2/oauth/revoke/). Refresh tokens rotate on every refresh and
     * their lifetimes are taken from each response; the shared parser handles both.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        $data = $this->call(fn () => $this->api()->postForm($this->getRevokeEndpoint(), [
            'client_key'    => $app->clientId,
            'client_secret' => $app->clientSecret,
            'token'         => $token->accessToken,
        ]))->json();

        // TikTok reports a failed revocation with HTTP 200 and an "error" field (checked 2026-12-18).
        $error = $data['error'] ?? '';

        if (\is_string($error) && $error !== '' && $error !== 'ok') {
            throw new ApiException(
                'TikTok revoke error: ' . $error,
                \in_array($error, ['invalid_grant', 'access_token_invalid'], true) ? ApiException::AUTH : ApiException::PERMANENT,
                200,
                $error
            );
        }
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $user = $this->user($token);

        return new ProviderIdentity((string) ($user['open_id'] ?? ''), (string) ($user['display_name'] ?? ''));
    }

    /**
     * One authorization covers one TikTok account.
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $user = $this->user($token);

        if (empty($user['open_id'])) {
            return [];
        }

        return [new AccountDescriptor(
            (string) $user['open_id'],
            'account',
            (string) (($user['display_name'] ?? '') ?: ($user['username'] ?? $user['open_id'])),
            isset($user['username']) ? '@' . $user['username'] : '',
            '',
            null,
            'UTC'
        )];
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $user = $this->user($account->token);

        return ($user['open_id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($user['display_name'] ?? ''))
            : new ConnectionStatus(false, 'The authorization belongs to a different TikTok account.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::ACCOUNT_GAUGES as $field => $key) {
            $definitions[] = new MetricDefinition($key, MetricKind::Gauge, $field);
        }

        foreach (self::VIDEO_COUNTS as $field => $key) {
            $definitions[] = new MetricDefinition($key, MetricKind::Counter, $field);
        }

        return $definitions;
    }

    /**
     * Snapshots are dated in UTC; TikTok reports no daily figures of its own.
     */
    public function getReportingTimezone(): string
    {
        return 'UTC';
    }

    public function getDataLatencyDays(): int
    {
        return 0;
    }

    /**
     * The Display API has no daily or historical metrics.
     */
    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $user   = $this->user($account->token);
        $today  = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d');
        $values = [];

        foreach (self::ACCOUNT_GAUGES as $field => $key) {
            if (is_numeric($user[$field] ?? null)) {
                $values[] = new MetricValue($key, $today, (float) $user[$field], MetricKind::Gauge, $field);
            }
        }

        return $values;
    }

    /**
     * Public videos, newest first. The cursor is a UTC timestamp in milliseconds.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $body  = ['max_count' => self::PAGE_SIZE];
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && is_numeric($state['cursor'] ?? null)) {
            $body['cursor'] = (int) $state['cursor'];
        }

        $data  = $this->postJson($account->token, '/video/list/?fields=' . self::VIDEO_FIELDS, $body);
        $items = [];

        foreach (ResponseData::rows($data['videos'] ?? null) as $video) {
            $title     = trim((string) (($video['title'] ?? '') ?: ($video['video_description'] ?? '')));
            $shareUrl  = (string) ($video['share_url'] ?? '');
            $items[]   = new PostItem(
                (string) $video['id'],
                'video',
                mb_substr($title, 0, 200),
                str_starts_with($shareUrl, 'https://') ? $shareUrl : '',
                ResponseData::unixTime($video['create_time'] ?? null)
            );
        }

        $next = !empty($data['has_more']) && is_numeric($data['cursor'] ?? null) ? json_encode(['cursor' => (int) $data['cursor']]) : null;

        return new PostPage($items, $next ?: null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $result = [];

        foreach (array_chunk(array_values(array_unique($externalIds)), self::PAGE_SIZE) as $chunk) {
            $data = $this->postJson($account->token, '/video/query/?fields=' . self::VIDEO_FIELDS, ['filters' => ['video_ids' => $chunk]]);

            foreach (ResponseData::rows($data['videos'] ?? null) as $video) {
                $values = [];

                foreach (self::VIDEO_COUNTS as $field => $key) {
                    if (is_numeric($video[$field] ?? null)) {
                        $values[$key] = (float) $video[$field];
                    }
                }

                $result[] = new PostMetrics((string) $video['id'], $values);
            }
        }

        return $result;
    }

    /**
     * Not offered by the Display API.
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * @return  array<mixed>
     */
    private function user(TokenSet $token): array
    {
        $data = $this->call(fn () => $this->api()->get(self::API . '/user/info/', ['fields' => self::USER_FIELDS], $this->bearer($token)))->json();

        return $this->unwrap($data)['user'] ?? [];
    }

    /**
     * @param   array<mixed>  $body
     *
     * @return  array<mixed>
     */
    private function postJson(TokenSet $token, string $pathAndQuery, array $body): array
    {
        return $this->unwrap($this->call(fn () => $this->api()->postJson(self::API . $pathAndQuery, $body, $this->bearer($token)))->json());
    }

    /**
     * Successful responses carry {"data": …, "error": {"code": "ok"}}; any other error code is a failure.
     *
     * @param   array<mixed>  $response
     *
     * @return  array<mixed>
     */
    private function unwrap(array $response): array
    {
        $code = (string) ($response['error']['code'] ?? 'ok');

        if ($code !== 'ok') {
            $category = \in_array($code, self::AUTH_ERRORS, true) ? ApiException::AUTH
                : ($code === 'rate_limit_exceeded' ? ApiException::QUOTA : ApiException::PERMANENT);

            throw new ApiException('TikTok error: ' . $code, $category, 200, $code);
        }

        return \is_array($response['data'] ?? null) ? $response['data'] : [];
    }

    /**
     * Error bodies come both flat ({"code": …}) and wrapped ({"error": {"code": …}}); both are mapped.
     *
     * @param   callable(): \Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiResponse  $request
     */
    private function call(callable $request): \Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiResponse
    {
        try {
            return $request();
        } catch (ApiException $e) {
            if (\in_array($e->providerErrorCode, self::AUTH_ERRORS, true) && $e->category !== ApiException::AUTH) {
                throw new ApiException($e->getMessage(), ApiException::AUTH, $e->httpStatus, $e->providerErrorCode, null, $e);
            }

            throw $e;
        }
    }
}
