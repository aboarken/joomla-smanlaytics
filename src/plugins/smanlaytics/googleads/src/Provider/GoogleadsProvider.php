<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_googleads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Googleads\Provider;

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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Paid YouTube figures from the Google Ads API v26 (see docs/providers/googleads.md for sources).
 *
 * Every report is limited to ads shown on YouTube (segments.ad_network_type = YOUTUBE), of any
 * campaign type; Search, Display and the other networks are not social media and are left out.
 *
 * @since  1.1.0
 */
final class GoogleadsProvider extends AbstractOAuth2Provider implements
    AnalyticsProviderInterface,
    SetupGuideInterface,
    ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    /**
     * Stops reading a list of ad accounts if the platform never ends it.
     */
    private const MAX_PAGES = 100;

    private const API      = 'https://googleads.googleapis.com/v26';
    private const REVOKE   = 'https://oauth2.googleapis.com/revoke';
    private const USERINFO = 'https://openidconnect.googleapis.com/v1/userinfo';

    /**
     * A report by day may cover at most 30 days (DATE_RANGE_TOO_WIDE).
     */
    private const WINDOW_DAYS = 30;

    /**
     * Response field => [GAQL field, metric key, divisor, unit]. All are sums or counts.
     *
     * @var array<string, array{0: string, 1: string, 2: float, 3: string}>
     */
    private const METRICS = [
        'impressions'        => ['metrics.impressions', 'core.impressions', 1.0, 'count'],
        'clicks'             => ['metrics.clicks', 'core.clicks', 1.0, 'count'],
        'videoTrueviewViews' => ['metrics.video_trueview_views', 'core.video_views', 1.0, 'count'],
        'costMicros'         => ['metrics.cost_micros', 'ads.spend', 1000000.0, 'currency'],
        'conversions'        => ['metrics.conversions', 'ads.conversions', 1.0, 'count'],
        'conversionsValue'   => ['metrics.conversions_value', 'ads.conversion_value', 1.0, 'currency'],
    ];

    public function getKey(): string
    {
        return 'googleads';
    }

    public function getName(): string
    {
        return 'YouTube (Google Ads)';
    }

    /**
     * Google has no read-only scope for the Ads API. Conversions are booked on the day of the click
     * and arrive up to 30 days later by default, so the last 30 days are fetched again each time.
     */
    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_PAID,
            ['openid', 'https://www.googleapis.com/auth/adwords'],
            true,
            true,
            'https://developers.google.com/google-ads/api/docs/start',
            true,
            refetchDays: 30,
            apiSupportedUntil: '2027-11-01'
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_1', [
                'Google Cloud Console' => 'https://console.cloud.google.com/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_2', [
                'Google Ads API' => 'https://console.cloud.google.com/apis/library/googleads.googleapis.com',
            ]),
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_3', [
                'Access levels (Google guide)' => 'https://developers.google.com/google-ads/api/docs/api-policy/access-levels',
            ]),
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_4', [
                'Google Auth Platform' => 'https://console.cloud.google.com/auth/branding',
                'Consent screen (Google guide)' => 'https://developers.google.com/workspace/guides/configure-oauth-consent',
            ]),
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_5', [
                'Audience' => 'https://console.cloud.google.com/auth/audience',
            ]),
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_6', [
                'Data Access' => 'https://console.cloud.google.com/auth/scopes',
            ], permissions: [
                'openid' => 'PLG_SMANLAYTICS_GOOGLEADS_PERMISSION_1',
                'https://www.googleapis.com/auth/adwords' => 'PLG_SMANLAYTICS_GOOGLEADS_PERMISSION_2',
            ], note: 'PLG_SMANLAYTICS_GOOGLEADS_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_7', [
                'Clients' => 'https://console.cloud.google.com/auth/clients',
                'Manage OAuth clients (Google guide)' => 'https://support.google.com/cloud/answer/15549257',
            ]),
            new SetupStep('PLG_SMANLAYTICS_GOOGLEADS_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['googleads.googleapis.com', 'oauth2.googleapis.com', 'openidconnect.googleapis.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected function getTokenEndpoint(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    /**
     * Not described in Google's web-server OAuth documentation.
     */
    protected function usesPkce(): bool
    {
        return false;
    }

    /**
     * @return  array<string, string>
     */
    protected function getExtraAuthorizationParams(AppCredentials $app): array
    {
        return ['access_type' => 'offline', 'prompt' => 'consent'];
    }

    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        $this->api()->postForm(self::REVOKE, ['token' => $token->refreshToken ?: $token->accessToken]);
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $info = $this->api()->get(self::USERINFO, [], $this->bearer($token))->json();

        return new ProviderIdentity((string) ($info['sub'] ?? ''), 'Google Ads');
    }

    /**
     * Client accounts the user can open directly or through a manager account. The manager's ID is kept
     * with the account, because later requests must name it (login-customer-id).
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $list    = $this->api()->get(self::API . '/customers:listAccessibleCustomers', [], $this->bearer($token))->json();
        $direct  = [];
        $managed = [];
        $failure = null;

        foreach ($list['resourceNames'] ?? [] as $resource) {
            $id = substr((string) $resource, \strlen('customers/'));

            if (!ctype_digit($id)) {
                continue;
            }

            try {
                $data     = $this->search($token, $id, $id, 'SELECT customer.id, customer.descriptive_name, customer.currency_code, '
                    . 'customer.time_zone, customer.manager, customer.test_account, customer.status FROM customer LIMIT 1');
                $customer = $data['results'][0]['customer'] ?? [];

                if (empty($customer['manager'])) {
                    $direct += $this->descriptor($customer, $id);

                    continue;
                }

                // All levels below the manager are returned at once.
                $page  = null;
                $pages = 0;

                do {
                    $last = $page;
                    $data = $this->search($token, $id, $id, 'SELECT customer_client.id, customer_client.descriptive_name, '
                        . 'customer_client.currency_code, customer_client.time_zone, customer_client.manager, '
                        . 'customer_client.test_account, customer_client.status '
                        . "FROM customer_client WHERE customer_client.manager = FALSE AND customer_client.status = 'ENABLED'", $page);

                    foreach ($data['results'] ?? [] as $row) {
                        $managed += $this->descriptor($row['customerClient'] ?? [], $id);
                    }

                    $page = $data['nextPageToken'] ?? null;
                } while (\is_string($page) && $page !== '' && $page !== $last && ++$pages < self::MAX_PAGES);

                if ($pages === self::MAX_PAGES) {
                    $this->cutOff('ad accounts');
                }
            } catch (ApiException $e) {
                // One closed or inaccessible account must not hide the others.
                if (!\in_array($e->category, [ApiException::PERMISSION, ApiException::PERMANENT], true)) {
                    throw $e;
                }

                $failure = $e->providerErrorCode === 'CUSTOMER_NOT_ENABLED' ? $failure : $e;
            }
        }

        $accounts = array_values($direct + $managed);

        if (!$accounts && $failure !== null) {
            throw $failure;
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $data     = $this->query($account, 'SELECT customer.id, customer.descriptive_name, customer.status FROM customer LIMIT 1');
        $customer = $data['results'][0]['customer'] ?? [];

        return (string) ($customer['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($customer['descriptiveName'] ?? ''))
            : new ConnectionStatus(false, 'The Google Ads account was not returned for this authorization.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::METRICS as [$field, $key, , $unit]) {
            $definitions[] = new MetricDefinition($key, MetricKind::Counter, $field, $unit, Capabilities::ORIGIN_PAID);
        }

        return $definitions;
    }

    /**
     * Days follow the time zone of each Google Ads account.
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
        $start  = $range->start;

        while ($start <= $range->end) {
            $end  = min($start->modify('+' . (self::WINDOW_DAYS - 1) . ' days'), $range->end);
            $gaql = 'SELECT segments.date, segments.ad_network_type, ' . $this->metricFields() . ' FROM customer'
                . " WHERE segments.date BETWEEN '" . $start->format('Y-m-d') . "' AND '" . $end->format('Y-m-d') . "'"
                . " AND segments.ad_network_type = 'YOUTUBE' ORDER BY segments.date";
            $days = [];

            $page = null;

            do {
                $last = $page;
                $data = $this->query($account, $gaql, $page);

                foreach ($data['results'] ?? [] as $row) {
                    $days[(string) ($row['segments']['date'] ?? '')] = $row['metrics'] ?? [];
                }

                $page = $data['nextPageToken'] ?? null;
            } while (\is_string($page) && $page !== '' && $page !== $last);

            // Google documents that rows are left out when every selected figure is zero, so a finished day
            // without a row is a day with zeros (developers.google.com/google-ads/api/docs/reporting/zero-metrics).
            for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
                $date = $day->format('Y-m-d');

                foreach (isset($days[$date]) ? $this->normalize($days[$date]) : $this->zeros() as $key => [$value, $field]) {
                    $values[] = new MetricValue($key, $date, $value, MetricKind::Counter, $field, Capabilities::ORIGIN_PAID);
                }
            }

            $start = $end->modify('+1 day');
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        return [];
    }

    /**
     * Campaigns with ads shown on YouTube take the place of posts.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $data     = $this->query($account, 'SELECT campaign.id, campaign.name, campaign.start_date_time, segments.ad_network_type, '
            . "metrics.impressions FROM campaign WHERE segments.ad_network_type = 'YOUTUBE' ORDER BY campaign.id DESC", $cursor);
        $timezone = new \DateTimeZone(\in_array($account->timezone, \DateTimeZone::listIdentifiers(), true) ? $account->timezone : 'UTC');
        $items    = [];

        foreach ($data['results'] ?? [] as $row) {
            $campaign = $row['campaign'] ?? [];

            if (empty($campaign['id'])) {
                continue;
            }

            $started = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) ($campaign['startDateTime'] ?? ''), $timezone);
            $name    = mb_substr((string) ($campaign['name'] ?? ''), 0, 200);
            $items[] = new PostItem((string) $campaign['id'], 'campaign', $name, '', $started ?: null);
        }

        $next = $data['nextPageToken'] ?? null;

        return new PostPage($items, \is_string($next) && $next !== '' ? $next : null);
    }

    /**
     * Totals on YouTube since the campaign started (Google keeps 11 years).
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $ids = array_filter(array_unique($externalIds), static fn (string $id): bool => ctype_digit($id));

        if (!$ids) {
            return [];
        }

        $data   = $this->query($account, 'SELECT campaign.id, segments.ad_network_type, ' . $this->metricFields()
            . " FROM campaign WHERE segments.ad_network_type = 'YOUTUBE' AND campaign.id IN (" . implode(', ', $ids) . ')');
        $result = [];

        foreach ($data['results'] ?? [] as $row) {
            if (!empty($row['campaign']['id'])) {
                $result[] = new PostMetrics(
                    (string) $row['campaign']['id'],
                    array_map(static fn (array $m): float => $m[0], $this->normalize($row['metrics'] ?? []))
                );
            }
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    private function metricFields(): string
    {
        return implode(', ', array_column(self::METRICS, 0));
    }

    /**
     * 64-bit integers arrive as strings. A field missing from a returned row was not reported and is left out.
     *
     * @param   array<string, mixed>  $metrics
     *
     * @return  array<string, array{0: float, 1: string}>  Metric key => [value, source field].
     */
    private function normalize(array $metrics): array
    {
        $values = [];

        foreach (self::METRICS as $name => [$field, $key, $divisor]) {
            if (is_numeric($metrics[$name] ?? null)) {
                $values[$key] = [(float) $metrics[$name] / $divisor, $field];
            }
        }

        return $values;
    }

    /**
     * @return  array<string, array{0: float, 1: string}>
     */
    private function zeros(): array
    {
        $values = [];

        foreach (self::METRICS as [$field, $key]) {
            $values[$key] = [0.0, $field];
        }

        return $values;
    }

    /**
     * @param   array<string, mixed>  $customer
     *
     * @return  array<string, AccountDescriptor>  Keyed by "id-…", empty for test and closed accounts.
     */
    private function descriptor(array $customer, string $loginId): array
    {
        $id = (string) ($customer['id'] ?? '');

        if (!ctype_digit($id) || !empty($customer['testAccount']) || ($customer['status'] ?? '') !== 'ENABLED') {
            return [];
        }

        $timezone = (string) ($customer['timeZone'] ?? '');

        return ['id-' . $id => new AccountDescriptor(
            $id,
            'ad_account',
            (string) ($customer['descriptiveName'] ?? '') ?: $id,
            preg_replace('/^(\d{3})(\d{3})(\d{4})$/', '$1-$2-$3', $id) ?? $id,
            '',
            null,
            \in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : 'UTC',
            strtoupper((string) ($customer['currencyCode'] ?? '')),
            'youtube',
            ['login_customer_id' => $loginId]
        )];
    }

    /**
     * @return  array<mixed>
     */
    private function query(AccountContext $account, string $gaql, ?string $pageToken = null): array
    {
        $login = (string) ($account->params['login_customer_id'] ?? '');

        return $this->search($account->token, $account->externalId, ctype_digit($login) ? $login : $account->externalId, $gaql, $pageToken);
    }

    /**
     * @return  array<mixed>
     */
    private function search(TokenSet $token, string $customerId, string $loginId, string $gaql, ?string $pageToken = null): array
    {
        return $this->api()->postJson(
            self::API . '/customers/' . rawurlencode($customerId) . '/googleAds:search',
            ['query' => $gaql] + ($pageToken !== null ? ['pageToken' => $pageToken] : []),
            $this->bearer($token) + ['login-customer-id' => $loginId]
        )->json();
    }
}
