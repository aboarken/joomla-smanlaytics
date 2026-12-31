<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_tiktokads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Tiktokads\Provider;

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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SettingsFormInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Paid TikTok figures from the TikTok API for Business v1.3 (see docs/providers/tiktokads.md for sources).
 *
 * This API has its own sign-in: the administrator copies the authorization URL from the app, tokens are
 * requested with JSON, do not expire, and are sent in an "Access-Token" header.
 *
 * @since  1.1.0
 */
final class TiktokadsProvider extends AbstractOAuth2Provider implements
    AnalyticsProviderInterface,
    SettingsFormInterface,
    SetupGuideInterface,
    ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    private const MAX_PAGES = 50;

    private const HOST = 'business-api.tiktok.com';
    private const API  = 'https://' . self::HOST . '/open_api/v1.3';

    /**
     * Return codes; they count even with HTTP 200.
     */
    private const AUTH_ERRORS       = ['40102', '40103', '40104', '40105', '40107', '40110'];
    private const PERMISSION_ERRORS = ['40001', '40113', '40118', '40124', '40125'];
    private const QUOTA_ERRORS      = ['40016', '40100', '40133'];

    /**
     * Campaigns per report request.
     */
    private const CAMPAIGN_CHUNK = 30;

    /**
     * Response field => [metric key, divisor, unit].
     *
     * @var array<string, array{0: string, 1: float, 2: string}>
     */
    private const METRICS = [
        'impressions'        => ['core.impressions', 1.0, 'count'],
        'clicks'             => ['core.clicks', 1.0, 'count'],
        'engagements'        => ['core.engagements', 1.0, 'count'],
        'video_play_actions' => ['core.video_views', 1.0, 'count'],
        'spend'              => ['ads.spend', 1.0, 'currency'],
        'conversion'         => ['ads.conversions', 1.0, 'count'],
    ];

    public function getKey(): string
    {
        return 'tiktokads';
    }

    public function getName(): string
    {
        return 'TikTok (Ads)';
    }

    /**
     * Permissions are chosen in the app at TikTok, not requested in the URL.
     */
    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_PAID,
            [],
            false,
            true,
            'https://business-api.tiktok.com/portal/docs?id=1738373141733378',
            true,
            refetchDays: 28,
            staticRedirectUri: true
        );
    }

    public function getSettingsForm(): string
    {
        return '<form><fields name="settings"><fieldset name="settings">'
            . '<field name="authorization_url" type="url" label="COM_SMANLAYTICS_FIELD_AUTHORIZATION_URL_LABEL"'
            . ' description="COM_SMANLAYTICS_FIELD_AUTHORIZATION_URL_DESC" required="true" filter="url" validate="url" schemes="https"'
            . ' maxlength="2048" /></fieldset></fields></form>';
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_TIKTOKADS_SETUP_1', [
                'TikTok API for Business' => 'https://business-api.tiktok.com/portal/',
                'Register as a developer (TikTok guide)' => 'https://business-api.tiktok.com/portal/docs?id=1738855176671234',
            ]),
            new SetupStep('PLG_SMANLAYTICS_TIKTOKADS_SETUP_2', [
                'Create a developer app (TikTok guide)' => 'https://business-api.tiktok.com/portal/docs?id=1738855242728450',
            ]),
            new SetupStep('PLG_SMANLAYTICS_TIKTOKADS_SETUP_3', permissions: [
                'Ad Account Management → Ad Account Information → Read Ad Account Information' => 'PLG_SMANLAYTICS_TIKTOKADS_PERMISSION_1',
                'Ads Management → Campaign → Read Campaigns' => 'PLG_SMANLAYTICS_TIKTOKADS_PERMISSION_2',
                'Reporting → Consolidated Report' => 'PLG_SMANLAYTICS_TIKTOKADS_PERMISSION_3',
            ], note: 'PLG_SMANLAYTICS_TIKTOKADS_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_TIKTOKADS_SETUP_4', [
                'My Apps' => 'https://business-api.tiktok.com/portal/apps',
            ]),
            new SetupStep('PLG_SMANLAYTICS_TIKTOKADS_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return [self::HOST];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return '';
    }

    protected function getTokenEndpoint(): string
    {
        return self::API . '/oauth2/access_token/';
    }

    protected function usesPkce(): bool
    {
        return false;
    }

    /**
     * The URL from the app's Basic Information, with our one-time state.
     */
    public function getAuthorizationUrl(AppCredentials $app, string $state, string $codeChallenge): string
    {
        $url   = trim((string) ($app->settings['authorization_url'] ?? ''));
        $parts = parse_url($url);
        $host  = strtolower((string) ($parts['host'] ?? ''));

        // Plain host names only: parse_url() keeps characters such as "\" in the host, which browsers read as "/".
        if (
            ($parts['scheme'] ?? '') !== 'https'
            || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)*tiktok\.com$/D', $host)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
        ) {
            throw new ApiException('The advertiser authorization URL is missing or is not a TikTok address.', ApiException::PERMANENT);
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        $query['state'] = $state;

        return 'https://' . $host . ($parts['path'] ?? '/') . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(AppCredentials $app, string $code, string $codeVerifier): TokenSet
    {
        $data = $this->unwrap($this->api()->postJson($this->getTokenEndpoint(), [
            'app_id'    => $app->clientId,
            'secret'    => $app->clientSecret,
            'auth_code' => $code,
        ])->json());

        // "scope" holds permission numbers, not names; it is not kept.
        unset($data['scope']);

        return $this->parseTokenResponse($data);
    }

    public function refreshToken(AppCredentials $app, TokenSet $token): TokenSet
    {
        throw new ApiException('TikTok advertiser tokens do not expire; a rejected one must be reauthorised.', ApiException::AUTH);
    }

    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        $this->unwrap($this->api()->postJson(self::API . '/oauth2/revoke_token/', [
            'app_id'       => $app->clientId,
            'secret'       => $app->clientSecret,
            'access_token' => $token->accessToken,
        ], ['Access-Token' => $token->accessToken])->json());
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        // The (masked) email address in the response is not stored.
        $user = $this->get($token, '/user/info/');

        return new ProviderIdentity((string) ($user['core_user_id'] ?? $user['id'] ?? ''), (string) ($user['display_name'] ?? ''));
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $list     = $this->get($token, '/oauth2/advertiser/get/', ['app_id' => $app->clientId, 'secret' => $app->clientSecret])['list'] ?? [];
        $ids      = array_values(array_filter(array_map(static fn (array $a): string => (string) ($a['advertiser_id'] ?? ''), $list)));
        $accounts = [];

        foreach (array_chunk($ids, 20) as $chunk) {
            foreach ($this->advertisers($token, $chunk) as $row) {
                $timezone   = (string) ($row['display_timezone'] ?? '') ?: (string) ($row['timezone'] ?? '');
                $accounts[] = new AccountDescriptor(
                    (string) $row['advertiser_id'],
                    'ad_account',
                    (string) ($row['name'] ?? '') ?: (string) $row['advertiser_id'],
                    (string) $row['advertiser_id'],
                    '',
                    null,
                    \in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : 'UTC',
                    strtoupper((string) ($row['currency'] ?? '')),
                    'tiktok'
                );
            }
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $row = $this->advertisers($account->token, [$account->externalId])[0] ?? null;

        return $row !== null && (string) $row['advertiser_id'] === $account->externalId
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
        $values = [];

        // Reports by day cover at most 30 days.
        for ($start = $range->start; $start <= $range->end; $start = $end->modify('+1 day')) {
            $end = min($start->modify('+29 days'), $range->end);

            $rows = $this->report($account, [
                'data_level' => 'AUCTION_ADVERTISER',
                'dimensions' => '["advertiser_id","stat_time_day"]',
                'start_date' => $start->format('Y-m-d'),
                'end_date'   => $end->format('Y-m-d'),
            ]);

            foreach ($rows as $row) {
                $date = substr((string) ($row['dimensions']['stat_time_day'] ?? ''), 0, 10);

                foreach ($date !== '' ? $this->normalize($row) : [] as $key => [$value, $field]) {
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
     * Campaigns take the place of posts. TikTok gives no start time, so the creation time is used.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $page  = max(1, (int) $cursor);
        $data  = $this->get($account->token, '/campaign/get/', [
            'advertiser_id' => $account->externalId,
            'fields'        => '["campaign_id","campaign_name","create_time"]',
            'page'          => $page,
            'page_size'     => 1000,
        ]);
        $items = [];

        foreach ($data['list'] ?? [] as $campaign) {
            if (empty($campaign['campaign_id'])) {
                continue;
            }

            $created = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) ($campaign['create_time'] ?? ''), new \DateTimeZone('UTC'));
            $name    = mb_substr((string) ($campaign['campaign_name'] ?? ''), 0, 200);
            $items[] = new PostItem((string) $campaign['campaign_id'], 'campaign', $name, '', $created ?: null);
        }

        return new PostPage($items, $page < (int) ($data['page_info']['total_page'] ?? 1) ? (string) ($page + 1) : null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $result = [];

        foreach (array_chunk(array_values($externalIds), self::CAMPAIGN_CHUNK) as $ids) {
            $rows = $this->report($account, [
                'data_level'     => 'AUCTION_CAMPAIGN',
                'dimensions'     => '["campaign_id"]',
                'query_lifetime' => 'true',
                'filtering'      => json_encode([[
                    'field_name'   => 'campaign_ids',
                    'filter_type'  => 'IN',
                    'filter_value' => json_encode($ids, JSON_THROW_ON_ERROR),
                ]], JSON_THROW_ON_ERROR),
            ]);

            foreach ($rows as $row) {
                if (!empty($row['dimensions']['campaign_id'])) {
                    $values   = array_map(static fn (array $m): float => $m[0], $this->normalize($row));
                    $result[] = new PostMetrics((string) $row['dimensions']['campaign_id'], $values);
                }
            }
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * @param   list<string>  $ids
     *
     * @return  list<array<string, mixed>>
     */
    private function advertisers(TokenSet $token, array $ids): array
    {
        // Without "fields" the response would include contact details.
        $data = $this->get($token, '/advertiser/info/', [
            'advertiser_ids' => json_encode($ids, JSON_THROW_ON_ERROR),
            'fields'         => '["advertiser_id","name","currency","timezone","display_timezone","status"]',
        ]);

        return array_values(array_filter($data['list'] ?? [], static fn (mixed $row): bool => \is_array($row) && !empty($row['advertiser_id'])));
    }

    /**
     * All rows of a basic report.
     *
     * @param   array<string, string|int>  $query
     *
     * @return  list<array<string, mixed>>
     */
    private function report(AccountContext $account, array $query): array
    {
        $rows = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $data = $this->get($account->token, '/report/integrated/get/', $query + [
                'advertiser_id' => $account->externalId,
                'report_type'   => 'BASIC',
                'metrics'       => json_encode(array_keys(self::METRICS), JSON_THROW_ON_ERROR),
                'page'          => $page,
                'page_size'     => 1000,
            ]);
            $rows = array_merge($rows, array_values($data['list'] ?? []));

            if ($page >= (int) ($data['page_info']['total_page'] ?? 1)) {
                break;
            }
        }

        if ($page > self::MAX_PAGES) {
            $this->cutOff('report rows');
        }

        return $rows;
    }

    /**
     * Values are strings; "-" means that a figure has no meaning in this report.
     *
     * @param   array<string, mixed>  $row
     *
     * @return  array<string, array{0: float, 1: string}>  Metric key => [value, source field].
     */
    private function normalize(array $row): array
    {
        $values = [];

        foreach (self::METRICS as $field => [$key]) {
            if (is_numeric($row['metrics'][$field] ?? null)) {
                $values[$key] = [(float) $row['metrics'][$field], $field];
            }
        }

        return $values;
    }

    /**
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function get(TokenSet $token, string $path, array $query = []): array
    {
        return $this->unwrap($this->api()->get(self::API . $path, $query, ['Access-Token' => $token->accessToken])->json());
    }

    /**
     * @param   array<mixed>  $response
     *
     * @return  array<mixed>
     */
    private function unwrap(array $response): array
    {
        $code = (string) ($response['code'] ?? '0');

        if ($code !== '0') {
            $category = match (true) {
                \in_array($code, self::AUTH_ERRORS, true)       => ApiException::AUTH,
                \in_array($code, self::PERMISSION_ERRORS, true) => ApiException::PERMISSION,
                \in_array($code, self::QUOTA_ERRORS, true)      => ApiException::QUOTA,
                str_starts_with($code, '5')                     => ApiException::TEMPORARY,
                default                                         => ApiException::PERMANENT,
            };
            $message  = (new LogSanitizer())->sanitizeText((string) ($response['message'] ?? ''), 300);

            throw new ApiException('TikTok error ' . $code . ': ' . $message, $category, 200, $code);
        }

        return \is_array($response['data'] ?? null) ? $response['data'] : [];
    }
}
