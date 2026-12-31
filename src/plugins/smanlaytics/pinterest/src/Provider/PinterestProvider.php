<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_pinterest
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Pinterest\Provider;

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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\SetupStep;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderNoticesInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ResponseData;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Pinterest through the Pinterest API v5.
 *
 * Verified against Pinterest's official OpenAPI description (github.com/pinterest/api-description,
 * v5.32.0) and developers.pinterest.com on 2026-12-17; see docs/providers/pinterest.md.
 *
 * @since  0.7.0
 */
final class PinterestProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface, ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    private const API = 'https://api.pinterest.com/v5';

    /**
     * "Cannot be more than 90 days back from today" / "Cannot be more than 90 days past start_date".
     */
    private const HISTORY_DAYS   = 90;
    private const MAX_RANGE_DAYS = 90;
    private const PAGE_SIZE      = 250;

    /**
     * user_account/analytics metric types (organic content only is requested).
     *
     * @var array<string, array{0: string, 1: MetricKind}>
     */
    private const DAILY_METRICS = [
        'IMPRESSION'      => ['core.impressions', MetricKind::Counter],
        'ENGAGEMENT'      => ['core.engagements', MetricKind::Counter],
        'PIN_CLICK'       => ['pinterest.pin_clicks', MetricKind::Counter],
        'OUTBOUND_CLICK'  => ['core.clicks', MetricKind::Counter],
        'SAVE'            => ['core.saves', MetricKind::Counter],
        'ENGAGEMENT_RATE' => ['pinterest.engagement_rate', MetricKind::Ratio],
    ];

    /**
     * pin_metrics.lifetime_metrics keys.
     *
     * @var array<string, string>
     */
    private const PIN_LIFETIME = [
        'impression'   => 'core.impressions',
        'pin_click'    => 'pinterest.pin_clicks',
        'clickthrough' => 'core.clicks',
        'save'         => 'core.saves',
        'reaction'     => 'core.reactions',
        'comment'      => 'core.comments',
    ];

    public function getKey(): string
    {
        return 'pinterest';
    }

    public function getName(): string
    {
        return 'Pinterest';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['user_accounts:read', 'boards:read', 'pins:read'],
            true,
            true,
            'https://developers.pinterest.com/docs/api/v5/',
            true,
            3 * 86400
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_PINTEREST_SETUP_1', [
                'Pinterest for developers' => 'https://developers.pinterest.com/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_PINTEREST_SETUP_2', [
                'My apps' => 'https://developers.pinterest.com/apps/',
                'Connect app (Pinterest guide)' => 'https://developers.pinterest.com/docs/getting-started/connect-app/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_PINTEREST_SETUP_3', [
                'My apps' => 'https://developers.pinterest.com/apps/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_PINTEREST_SETUP_4', [
                'My apps' => 'https://developers.pinterest.com/apps/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_PINTEREST_SETUP_5', permissions: [
                'user_accounts:read' => 'PLG_SMANLAYTICS_PINTEREST_PERMISSION_1',
                'boards:read' => 'PLG_SMANLAYTICS_PINTEREST_PERMISSION_2',
                'pins:read' => 'PLG_SMANLAYTICS_PINTEREST_PERMISSION_3',
            ], note: 'PLG_SMANLAYTICS_PINTEREST_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_PINTEREST_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['api.pinterest.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://www.pinterest.com/oauth/';
    }

    protected function getTokenEndpoint(): string
    {
        return self::API . '/oauth/token';
    }

    protected function getRevokeEndpoint(): string
    {
        return self::API . '/oauth/token/revoke';
    }

    /**
     * "Use HTTP Basic Authentication: Username: client_id, Password: client_secret".
     */
    protected function getTokenEndpointAuthMethod(): string
    {
        return self::AUTH_CLIENT_SECRET_BASIC;
    }

    /**
     * PKCE is not described in Pinterest's authorization guide.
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
     * Apps created before 2025-09-25 must ask for the continuous refresh token (60 days, refreshable
     * indefinitely); the legacy refresh token is no longer supported.
     */
    public function exchangeCode(AppCredentials $app, string $code, string $codeVerifier): TokenSet
    {
        return $this->requestToken($app, [
            'grant_type'         => 'authorization_code',
            'code'               => $code,
            'redirect_uri'       => $app->redirectUri,
            'continuous_refresh' => 'true',
        ]);
    }

    /**
     * Both tokens are revoked, because revoking one leaves the other valid. Revocation requires
     * two-factor authentication on the app owner's Pinterest account; failures are logged by the caller.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        [, $headers] = $this->clientAuthentication($app, []);

        foreach (array_filter([$token->refreshToken, $token->accessToken]) as $value) {
            $this->api()->postForm($this->getRevokeEndpoint(), ['token' => $value], $headers);
        }
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $user = $this->api()->get(self::API . '/user_account', [], $this->bearer($token))->json();

        return new ProviderIdentity((string) ($user['id'] ?? ''), (string) ($user['username'] ?? ''));
    }

    /**
     * One authorization covers one Pinterest account.
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $user = $this->api()->get(self::API . '/user_account', [], $this->bearer($token))->json();

        if (empty($user['id'])) {
            return [];
        }

        return [new AccountDescriptor(
            (string) $user['id'],
            strtolower((string) ($user['account_type'] ?? 'account')),
            (string) (($user['business_name'] ?? '') ?: ($user['username'] ?? $user['id'])),
            isset($user['username']) ? '@' . $user['username'] : '',
            str_starts_with((string) ($user['profile_image'] ?? ''), 'https://') ? (string) $user['profile_image'] : '',
            null,
            'UTC'
        )];
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $user = $this->api()->get(self::API . '/user_account', [], $this->bearer($account->token))->json();

        return ($user['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($user['username'] ?? ''))
            : new ConnectionStatus(false, 'The authorization belongs to a different Pinterest account.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::DAILY_METRICS as $source => [$key, $kind]) {
            $definitions[] = new MetricDefinition($key, $kind, $source);
        }

        $definitions[] = new MetricDefinition('core.reactions', MetricKind::Counter, 'pin_metrics.lifetime_metrics.reaction');
        $definitions[] = new MetricDefinition('core.comments', MetricKind::Counter, 'pin_metrics.lifetime_metrics.comment');
        $definitions[] = new MetricDefinition('core.followers', MetricKind::Gauge, 'follower_count');
        $definitions[] = new MetricDefinition('pinterest.following_count', MetricKind::Gauge, 'following_count');
        $definitions[] = new MetricDefinition('pinterest.monthly_views', MetricKind::Gauge, 'monthly_views');
        $definitions[] = new MetricDefinition('pinterest.pin_count', MetricKind::Gauge, 'pin_count');

        return $definitions;
    }

    /**
     * "Metric report start date (UTC)" / "Metrics date (UTC)".
     */
    public function getReportingTimezone(): string
    {
        return 'UTC';
    }

    /**
     * Days still marked PROCESSING are not stored; they are fetched again on the next synchronisation.
     */
    public function getDataLatencyDays(): int
    {
        return 3;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $today    = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $earliest = new \DateTimeImmutable($today->modify('-' . self::HISTORY_DAYS . ' days')->format('Y-m-d') . ' 00:00:00');
        $start    = $range->start < $earliest ? $earliest : $range->start;
        $values   = [];

        while ($start <= $range->end) {
            $end  = min($start->modify('+' . (self::MAX_RANGE_DAYS - 1) . ' days'), $range->end);
            $data = $this->api()->get(self::API . '/user_account/analytics', [
                'start_date'   => $start->format('Y-m-d'),
                'end_date'     => $end->format('Y-m-d'),
                'metric_types' => implode(',', array_keys(self::DAILY_METRICS)),
                'content_type' => 'ORGANIC',
            ], $this->bearer($account->token))->json();

            // The response is keyed by split group ("all" without a split).
            foreach ($data as $group) {
                foreach ((\is_array($group) ? $group['daily_metrics'] ?? [] : []) as $day) {
                    // Only final figures: PROCESSING and ESTIMATE days are fetched again later.
                    if (($day['data_status'] ?? '') !== 'READY' || !isset($day['date'])) {
                        continue;
                    }

                    foreach (self::DAILY_METRICS as $metric => [$key, $kind]) {
                        if (is_numeric($day['metrics'][$metric] ?? null)) {
                            $values[] = new MetricValue($key, (string) $day['date'], (float) $day['metrics'][$metric], $kind, $metric);
                        }
                    }
                }
            }

            $start = $end->modify('+1 day');
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $user   = $this->api()->get(self::API . '/user_account', [], $this->bearer($account->token))->json();
        $today  = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d');
        $values = [];
        $fields = [
            'follower_count'  => 'core.followers',
            'following_count' => 'pinterest.following_count',
            'monthly_views'   => 'pinterest.monthly_views',
            'pin_count'       => 'pinterest.pin_count',
        ];

        foreach ($fields as $field => $key) {
            if (is_numeric($user[$field] ?? null)) {
                $values[] = new MetricValue($key, $today, (float) $user[$field], MetricKind::Gauge, $field);
            }
        }

        return $values;
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $query = ['page_size' => self::PAGE_SIZE];
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && isset($state['bookmark'])) {
            $query['bookmark'] = (string) $state['bookmark'];
        }

        $data  = $this->api()->get(self::API . '/pins', $query, $this->bearer($account->token))->json();
        $items = [];

        foreach (ResponseData::rows($data['items'] ?? null) as $pin) {
            $title   = trim((string) (($pin['title'] ?? '') ?: ($pin['description'] ?? '')));
            $items[] = new PostItem(
                (string) $pin['id'],
                'pin',
                mb_substr($title, 0, 200),
                '',
                ResponseData::time($pin['created_at'] ?? null)
            );
        }

        $bookmark = $data['bookmark'] ?? null;

        return new PostPage($items, \is_string($bookmark) && $bookmark !== '' ? json_encode(['bookmark' => $bookmark]) ?: null : null);
    }

    /**
     * Lifetime Pin metrics ("Total comments and total reactions are only available with lifetime Pin metrics").
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        return $this->readPosts($externalIds, function (string $pinId) use ($account): array {
            $url      = self::API . '/pins/' . rawurlencode($pinId);
            $pin      = $this->api()->get($url, ['pin_metrics' => 'true'], $this->bearer($account->token))->json();
            $lifetime = $pin['pin_metrics']['lifetime_metrics'] ?? [];
            $values   = [];

            foreach (self::PIN_LIFETIME as $field => $key) {
                if (is_numeric($lifetime[$field] ?? null)) {
                    $values[$key] = (float) $lifetime[$field];
                }
            }

            return $values;
        });
    }

    /**
     * Audience insights in API v5 are offered for ad accounts only; no organic audience data is collected.
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }
}
