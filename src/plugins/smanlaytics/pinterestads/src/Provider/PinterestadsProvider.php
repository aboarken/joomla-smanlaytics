<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_pinterestads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Pinterestads\Provider;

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
 * Paid Pinterest figures from the Pinterest API v5 (see docs/providers/pinterestads.md for sources).
 *
 * @since  1.1.0
 */
final class PinterestadsProvider extends AbstractOAuth2Provider implements
    AnalyticsProviderInterface,
    SetupGuideInterface,
    ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    /**
     * Stops reading a list of ad accounts if the platform never ends it.
     */
    private const MAX_PAGES = 100;

    private const API = 'https://api.pinterest.com/v5';

    /**
     * Pinterest reports the last 90 days only, also for campaign totals.
     */
    private const HISTORY_DAYS = 90;

    /**
     * Response column => [metric key, divisor, unit]. "_1" columns are paid; "_2" columns count what
     * people do later with saved ads and are left out.
     *
     * @var array<string, array{0: string, 1: float, 2: string}>
     */
    private const METRICS = [
        'IMPRESSION_1'          => ['core.impressions', 1.0, 'count'],
        'OUTBOUND_CLICK_1'      => ['core.clicks', 1.0, 'count'],
        'ENGAGEMENT_1'          => ['core.engagements', 1.0, 'count'],
        'VIDEO_MRC_VIEWS_1'     => ['core.video_views', 1.0, 'count'],
        'SPEND_IN_MICRO_DOLLAR' => ['ads.spend', 1000000.0, 'currency'],
        'TOTAL_CONVERSIONS'     => ['ads.conversions', 1.0, 'count'],
    ];

    public function getKey(): string
    {
        return 'pinterestads';
    }

    public function getName(): string
    {
        return 'Pinterest (Ads)';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_PAID,
            ['ads:read', 'user_accounts:read'],
            true,
            true,
            'https://developers.pinterest.com/docs/analytics-and-reports/ads-reporting/',
            true,
            3 * 86400,
            refetchDays: 30
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_PINTERESTADS_SETUP_1'),
            new SetupStep('PLG_SMANLAYTICS_PINTERESTADS_SETUP_2', [
                'My apps' => 'https://developers.pinterest.com/apps/',
                'Connect app (Pinterest guide)' => 'https://developers.pinterest.com/docs/getting-started/connect-app/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_PINTERESTADS_SETUP_3', [
                'My apps' => 'https://developers.pinterest.com/apps/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_PINTERESTADS_SETUP_4', [
                'My apps' => 'https://developers.pinterest.com/apps/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_PINTERESTADS_SETUP_5', permissions: [
                'ads:read' => 'PLG_SMANLAYTICS_PINTERESTADS_PERMISSION_1',
                'user_accounts:read' => 'PLG_SMANLAYTICS_PINTERESTADS_PERMISSION_2',
            ], note: 'PLG_SMANLAYTICS_PINTERESTADS_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_PINTERESTADS_SETUP_SIGN_IN', atSignIn: true),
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

    protected function getTokenEndpointAuthMethod(): string
    {
        return self::AUTH_CLIENT_SECRET_BASIC;
    }

    protected function usesPkce(): bool
    {
        return false;
    }

    protected function getScopeSeparator(): string
    {
        return ',';
    }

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
     * Revoking one token leaves the other valid, so both are revoked.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        [, $headers] = $this->clientAuthentication($app, []);

        foreach (array_filter([$token->refreshToken, $token->accessToken]) as $value) {
            $this->api()->postForm(self::API . '/oauth/token/revoke', ['token' => $value], $headers);
        }
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $user = $this->get($token, '/user_account');

        return new ProviderIdentity((string) ($user['id'] ?? ''), (string) ($user['username'] ?? ''));
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $accounts = [];
        $bookmark = null;
        $pages    = 0;

        do {
            $last = $bookmark;
            $data = $this->get($token, '/ad_accounts', ['page_size' => 250] + ($bookmark !== null ? ['bookmark' => $bookmark] : []));

            foreach ($data['items'] ?? [] as $row) {
                if (!empty($row['id'])) {
                    $accounts[] = new AccountDescriptor(
                        (string) $row['id'],
                        'ad_account',
                        (string) ($row['name'] ?? '') ?: (string) $row['id'],
                        (string) $row['id'],
                        '',
                        null,
                        'UTC',
                        strtoupper((string) ($row['currency'] ?? '')),
                        'pinterest',
                        ['campaign_days' => self::HISTORY_DAYS]
                    );
                }
            }

            $bookmark = $this->bookmark($data);
        } while ($bookmark !== null && $bookmark !== $last && ++$pages < self::MAX_PAGES);

        if ($pages === self::MAX_PAGES) {
            $this->cutOff('ad accounts');
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $row = $this->get($account->token, '/ad_accounts/' . rawurlencode($account->externalId));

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
     * UTC is the default for ad reports; the account's own time zone is optional at Pinterest.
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
        $today    = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $earliest = $today->modify('-' . (self::HISTORY_DAYS - 1) . ' days')->format('Y-m-d');
        $start    = max($range->start->format('Y-m-d'), $earliest);
        $end      = $range->end->format('Y-m-d');

        if ($start > $end) {
            return [];
        }

        $rows   = $this->get($account->token, '/ad_accounts/' . rawurlencode($account->externalId) . '/analytics', [
            'start_date'  => $start,
            'end_date'    => $end,
            'granularity' => 'DAY',
            'columns'     => implode(',', array_keys(self::METRICS)),
        ]);
        $values = [];

        foreach ($rows as $row) {
            $date = \is_array($row) ? substr((string) ($row['DATE'] ?? ''), 0, 10) : '';

            if ($date < $start || $date > $end) {
                continue;
            }

            foreach ($this->normalize($row) as $key => [$value, $field]) {
                $values[] = new MetricValue($key, $date, $value, MetricKind::Counter, $field, Capabilities::ORIGIN_PAID);
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        return [];
    }

    /**
     * Campaigns take the place of posts.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $data  = $this->get($account->token, '/ad_accounts/' . rawurlencode($account->externalId) . '/campaigns', [
            'page_size'       => 250,
            'entity_statuses' => 'ACTIVE,PAUSED,ARCHIVED',
        ] + ($cursor !== null ? ['bookmark' => $cursor] : []));
        $items = [];

        foreach ($data['items'] ?? [] as $campaign) {
            if (empty($campaign['id'])) {
                continue;
            }

            $started = $campaign['start_time'] ?? $campaign['created_time'] ?? null;
            $name    = mb_substr((string) ($campaign['name'] ?? ''), 0, 200);
            $items[] = new PostItem(
                (string) $campaign['id'],
                'campaign',
                $name,
                '',
                ResponseData::unixTime($started)
            );
        }

        return new PostPage($items, $this->bookmark($data));
    }

    /**
     * Totals of the last 90 days. Pinterest does not say why a campaign or a column is missing from the
     * answer ("If a column has no value, it may not be returned"), so nothing is stored for it.
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        if (!$externalIds) {
            return [];
        }

        $today  = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $rows   = $this->get($account->token, '/ad_accounts/' . rawurlencode($account->externalId) . '/campaigns/analytics', [
            'campaign_ids' => implode(',', $externalIds),
            'start_date'   => $today->modify('-' . (self::HISTORY_DAYS - 1) . ' days')->format('Y-m-d'),
            'end_date'     => $today->format('Y-m-d'),
            'granularity'  => 'TOTAL',
            'columns'      => implode(',', array_keys(self::METRICS)),
        ]);
        $wanted = array_map('strval', $externalIds);
        $result = [];

        foreach ($rows as $row) {
            $id = \is_array($row) ? (string) ($row['CAMPAIGN_ID'] ?? '') : '';

            if (\in_array($id, $wanted, true)) {
                $result[] = new PostMetrics($id, array_map(static fn (array $m): float => $m[0], $this->normalize($row)));
            }
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * @param   array<string, mixed>  $row
     *
     * @return  array<string, array{0: float, 1: string}>  Metric key => [value, source column].
     */
    private function normalize(array $row): array
    {
        $values = [];

        foreach (self::METRICS as $field => [$key, $divisor]) {
            if (is_numeric($row[$field] ?? null)) {
                $values[$key] = [(float) $row[$field] / $divisor, $field];
            }
        }

        return $values;
    }

    /**
     * @param   array<mixed>  $data
     */
    private function bookmark(array $data): ?string
    {
        $bookmark = $data['bookmark'] ?? null;

        return \is_string($bookmark) && $bookmark !== '' ? $bookmark : null;
    }

    /**
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function get(TokenSet $token, string $path, array $query = []): array
    {
        return $this->api()->get(self::API . $path, $query, $this->bearer($token))->json();
    }
}
