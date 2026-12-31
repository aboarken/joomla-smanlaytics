<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_snapchat
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Snapchat\Provider;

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
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Snapchat ad accounts through the Snap Marketing API (Ads API v1, adsapi.snapchat.com).
 *
 * All data is advertising (paid) data. Organic Snapchat analytics (Public Profile API) are
 * allowlist-only and not used. Verified against developers.snap.com on 2026-12-17; see
 * docs/providers/snapchat.md.
 *
 * @since  0.9.0
 */
final class SnapchatProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface, ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    private const API = 'https://adsapi.snapchat.com/v1';

    /**
     * Days per DAY-granularity stats request. Snap documents a 7-day cap for HOUR queries but no cap
     * for DAY that could be confirmed, so the same conservative window is used.
     */
    private const WINDOW_DAYS = 7;

    /**
     * Snap reports money in micro-currency: 1.00 local currency unit = 1,000,000.
     */
    private const MICRO = 1000000;

    /**
     * Daily stats fields and how they are stored. Values: [key, kind, divisor, unit].
     *
     * @var array<string, array{0: string, 1: MetricKind, 2: int, 3: string}>
     */
    private const DAILY = [
        'impressions'        => ['core.impressions', MetricKind::Counter, 1, 'count'],
        'swipes'             => ['snapchat.swipes', MetricKind::Counter, 1, 'count'],
        'video_views'        => ['core.video_views', MetricKind::Counter, 1, 'count'],
        'spend'              => ['ads.spend', MetricKind::Counter, self::MICRO, 'currency'],
        'screen_time_millis' => ['snapchat.screen_time_seconds', MetricKind::Counter, 1000, 'seconds'],
    ];

    /**
     * Lifetime stats fields stored per campaign.
     *
     * @var array<string, array{0: string, 1: int}>
     */
    private const CAMPAIGN = [
        'impressions' => ['core.impressions', 1],
        'swipes'      => ['snapchat.swipes', 1],
        'video_views' => ['core.video_views', 1],
        'spend'       => ['ads.spend', self::MICRO],
    ];

    public function getKey(): string
    {
        return 'snapchat';
    }

    public function getName(): string
    {
        return 'Snapchat Ads';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_PAID,
            ['snapchat-marketing-api'],
            true,
            false,
            'https://developers.snap.com/api/marketing-api/Ads-API/introduction',
            true
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_SNAPCHAT_SETUP_1', [
                'Snap Business Manager' => 'https://business.snapchat.com/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_SNAPCHAT_SETUP_2', [
                'Authentication (Snap guide)' => 'https://developers.snap.com/marketing-api/Ads-API/authentication',
            ]),
            new SetupStep('PLG_SMANLAYTICS_SNAPCHAT_SETUP_3'),
            new SetupStep('PLG_SMANLAYTICS_SNAPCHAT_SETUP_4'),
            new SetupStep('PLG_SMANLAYTICS_SNAPCHAT_SETUP_5', permissions: [
                'snapchat-marketing-api' => 'PLG_SMANLAYTICS_SNAPCHAT_PERMISSION_1',
            ], note: 'PLG_SMANLAYTICS_SNAPCHAT_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_SNAPCHAT_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['accounts.snapchat.com', 'adsapi.snapchat.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://accounts.snapchat.com/login/oauth2/authorize';
    }

    protected function getTokenEndpoint(): string
    {
        return 'https://accounts.snapchat.com/login/oauth2/access_token';
    }

    /**
     * PKCE is not described in Snap's authentication guide.
     */
    protected function usesPkce(): bool
    {
        return false;
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $data = $this->api()->get(self::API . '/me', [], $this->bearer($token))->json();
        $me   = \is_array($data['me'] ?? null) ? $data['me'] : $data;

        // The email address in the response is not stored.
        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['display_name'] ?? ''));
    }

    /**
     * Every ad account in every organization the user belongs to; they share the user's token.
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $data     = $this->api()->get(self::API . '/me/organizations', ['with_ad_accounts' => 'true'], $this->bearer($token))->json();
        $accounts = [];

        foreach ($data['organizations'] ?? [] as $entry) {
            $organization = $entry['organization'] ?? $entry;

            foreach ($organization['ad_accounts'] ?? [] as $adAccount) {
                if (empty($adAccount['id']) || !empty($adAccount['test'])) {
                    continue;
                }

                $timezone   = (string) ($adAccount['timezone'] ?? 'UTC');
                $accounts[] = new AccountDescriptor(
                    (string) $adAccount['id'],
                    'ad_account',
                    (string) ($adAccount['name'] ?? $adAccount['id']),
                    trim((string) ($organization['name'] ?? '')),
                    '',
                    null,
                    \in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : 'UTC',
                    strtoupper((string) ($adAccount['currency'] ?? ''))
                );
            }
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $data  = $this->api()->get(self::API . '/adaccounts/' . rawurlencode($account->externalId), [], $this->bearer($account->token))->json();
        $entry = $data['adaccounts'][0]['adaccount'] ?? null;

        return \is_array($entry) && (string) ($entry['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($entry['name'] ?? ''))
            : new ConnectionStatus(false, 'The ad account was not returned for this authorization.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::DAILY as $field => [$key, $kind, , $unit]) {
            $definitions[] = new MetricDefinition($key, $kind, $field, $unit, Capabilities::ORIGIN_PAID);
        }

        return $definitions;
    }

    /**
     * Each ad account has its own time zone; days are requested on its boundaries (see fetchAccountMetrics).
     */
    public function getReportingTimezone(): string
    {
        return 'UTC';
    }

    /**
     * Snap finalizes metrics 48 hours after the end of the day; unfinalized days are skipped and
     * fetched again on a later run.
     */
    public function getDataLatencyDays(): int
    {
        return 0;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $timezone = $this->accountTimezone($account);
        $start    = new \DateTimeImmutable($range->start->format('Y-m-d'), $timezone);
        $last     = new \DateTimeImmutable($range->end->format('Y-m-d'), $timezone);
        $values   = [];

        while ($start <= $last) {
            $end = min($start->modify('+' . self::WINDOW_DAYS . ' days'), $last->modify('+1 day'));
            $values = array_merge($values, $this->dailyWindow($account, $start, $end, $timezone));
            $start  = $end;
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        return [];
    }

    /**
     * Campaigns take the place of posts. The cursor is Snap's next_link.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && \is_string($state['next'] ?? null) && str_starts_with($state['next'], self::API . '/')) {
            $response = $this->api()->get($state['next'], [], $this->bearer($account->token));
        } else {
            $response = $this->api()->get(
                self::API . '/adaccounts/' . rawurlencode($account->externalId) . '/campaigns',
                ['limit' => 200],
                $this->bearer($account->token)
            );
        }

        $data  = $this->checked($response->json());
        $items = [];

        foreach ($data['campaigns'] ?? [] as $entry) {
            $campaign = $entry['campaign'] ?? null;

            if (!\is_array($campaign) || empty($campaign['id'])) {
                continue;
            }

            $started = $campaign['start_time'] ?? $campaign['created_at'] ?? null;
            $items[] = new PostItem(
                (string) $campaign['id'],
                'campaign',
                mb_substr((string) ($campaign['name'] ?? ''), 0, 200),
                '',
                ResponseData::time($started)
            );
        }

        $next = $data['paging']['next_link'] ?? null;

        return new PostPage($items, \is_string($next) && str_starts_with($next, self::API . '/') ? (json_encode(['next' => $next]) ?: null) : null);
    }

    /**
     * Lifetime totals per campaign (GET /v1/campaigns/{id}/stats?granularity=LIFETIME).
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        return $this->readPosts($externalIds, function (string $id) use ($account): array {
            $data = $this->checked($this->api()->get(
                self::API . '/campaigns/' . rawurlencode($id) . '/stats',
                ['granularity' => 'LIFETIME', 'fields' => implode(',', array_keys(self::CAMPAIGN))],
                $this->bearer($account->token)
            )->json());

            $stats  = $data['lifetime_stats'][0]['lifetime_stat']['stats'] ?? [];
            $values = [];

            foreach (self::CAMPAIGN as $field => [$key, $divisor]) {
                if (is_numeric($stats[$field] ?? null)) {
                    $values[$key] = (float) $stats[$field] / $divisor;
                }
            }

            return $values;
        });
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * @return  list<MetricValue>
     */
    private function dailyWindow(AccountContext $account, \DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeZone $timezone): array
    {
        $data = $this->checked($this->api()->get(
            self::API . '/adaccounts/' . rawurlencode($account->externalId) . '/stats',
            [
                'granularity' => 'DAY',
                'start_time'  => $start->format('Y-m-d\TH:i:s.vP'),
                'end_time'    => $end->format('Y-m-d\TH:i:s.vP'),
                'fields'      => implode(',', array_keys(self::DAILY)),
            ],
            $this->bearer($account->token)
        )->json());

        $values = [];

        foreach ($data['timeseries_stats'] ?? [] as $entry) {
            $series    = $entry['timeseries_stat'] ?? [];
            $finalized = ResponseData::time($series['finalized_data_end_time'] ?? null);

            foreach ($series['timeseries'] ?? [] as $point) {
                $starts = ResponseData::time($point['start_time'] ?? null);
                $ends   = ResponseData::time($point['end_time'] ?? null);

                if ($starts === null || $ends === null) {
                    continue;
                }

                // Only finalized days are stored; the rest are fetched again later.
                if ($finalized === null || $ends > $finalized) {
                    continue;
                }

                $date = $starts->setTimezone($timezone)->format('Y-m-d');

                foreach (self::DAILY as $field => [$key, $kind, $divisor]) {
                    if (is_numeric($point['stats'][$field] ?? null)) {
                        $value    = (float) $point['stats'][$field] / $divisor;
                        $values[] = new MetricValue($key, $date, $value, $kind, $field, Capabilities::ORIGIN_PAID);
                    }
                }
            }
        }

        return $values;
    }

    private function accountTimezone(AccountContext $account): \DateTimeZone
    {
        $name = $account->timezone;

        return new \DateTimeZone(\in_array($name, \DateTimeZone::listIdentifiers(), true) ? $name : 'UTC');
    }

    /**
     * Snap can answer HTTP 200 with "request_status": "ERROR".
     *
     * @param   array<mixed>  $data
     *
     * @return  array<mixed>
     */
    private function checked(array $data): array
    {
        if (strtoupper((string) ($data['request_status'] ?? 'SUCCESS')) === 'ERROR') {
            throw new ApiException(
                'Snapchat error: ' . (string) ($data['display_message'] ?? $data['debug_message'] ?? 'unknown'),
                ApiException::PERMANENT,
                200,
                (string) ($data['error_code'] ?? '')
            );
        }

        return $data;
    }
}
