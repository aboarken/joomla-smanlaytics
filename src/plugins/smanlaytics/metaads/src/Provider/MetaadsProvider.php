<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_metaads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Metaads\Provider;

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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Paid Facebook, Instagram and Threads figures from the Meta Marketing API v27.0
 * (see docs/providers/metaads.md for sources and open points).
 *
 * One ad account usually runs ads on several platforms. It is offered once per platform, and each of
 * those accounts reads only its own part of the "publisher_platform" breakdown.
 *
 * @since  1.1.0
 */
final class MetaadsProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface
{
    public const API_VERSION = 'v27.0';

    private const GRAPH = 'https://graph.facebook.com/' . self::API_VERSION;

    /**
     * Platforms offered per ad account. Audience Network, Messenger and WhatsApp are not covered.
     */
    private const PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'threads' => 'Threads'];

    private const AUTH_ERRORS  = ['190', '102'];
    private const QUOTA_ERRORS = ['4', '17', '613', '80000', '80003', '80004', '80014'];

    /**
     * Response field => [metric key, divisor, unit]. "actions.x" is the action type x in "actions".
     *
     * @var array<string, array{0: string, 1: float, 2: string}>
     */
    private const METRICS = [
        'impressions'            => ['core.impressions', 1.0, 'count'],
        'clicks'                 => ['core.clicks', 1.0, 'count'],
        'inline_post_engagement' => ['core.engagements', 1.0, 'count'],
        'spend'                  => ['ads.spend', 1.0, 'currency'],
        'actions.video_view'     => ['core.video_views', 1.0, 'count'],
        'actions.omni_purchase'  => ['metaads.purchases', 1.0, 'count'],
        'actions.lead'           => ['metaads.leads', 1.0, 'count'],
    ];

    private const FIELDS = 'impressions,clicks,inline_post_engagement,spend,actions';

    public function getKey(): string
    {
        return 'metaads';
    }

    public function getName(): string
    {
        return 'Facebook and Instagram (Meta Ads)';
    }

    /**
     * Meta revises figures for up to 28 days.
     */
    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_PAID,
            ['ads_read'],
            false,
            true,
            'https://developers.facebook.com/documentation/ads-commerce/marketing-api',
            true,
            refetchDays: 28
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_METAADS_SETUP_1', [
                'Register as a Meta developer' => 'https://developers.facebook.com/docs/development/register',
            ]),
            new SetupStep('PLG_SMANLAYTICS_METAADS_SETUP_2', [
                'Create a Meta app' => 'https://developers.facebook.com/apps/creation/',
                'Create an app (Meta guide)' => 'https://developers.facebook.com/docs/development/create-an-app',
            ]),
            new SetupStep('PLG_SMANLAYTICS_METAADS_SETUP_3', [
                'Meta App Dashboard' => 'https://developers.facebook.com/apps/',
            ], permissions: [
                'ads_read' => 'PLG_SMANLAYTICS_METAADS_PERMISSION_1',
            ], note: 'PLG_SMANLAYTICS_METAADS_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_METAADS_SETUP_4', [
                'Facebook Login settings (Meta guide)' => 'https://developers.facebook.com/docs/facebook-login/web',
            ]),
            new SetupStep('PLG_SMANLAYTICS_METAADS_SETUP_5', [
                'App roles (Meta guide)' => 'https://developers.facebook.com/docs/development/build-and-test/app-roles',
                'App modes (Meta guide)' => 'https://developers.facebook.com/docs/development/build-and-test/app-modes',
            ]),
            new SetupStep('PLG_SMANLAYTICS_METAADS_SETUP_6'),
            new SetupStep('PLG_SMANLAYTICS_METAADS_SETUP_SIGN_IN', atSignIn: true),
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

    protected function getTokenEndpoint(): string
    {
        return self::GRAPH . '/oauth/access_token';
    }

    protected function usesPkce(): bool
    {
        return false;
    }

    /**
     * The short-lived token is exchanged for a long-lived one (about 60 days).
     */
    public function exchangeCode(AppCredentials $app, string $code, string $codeVerifier): TokenSet
    {
        $client = ['client_id' => $app->clientId, 'client_secret' => $app->clientSecret];
        $short  = $this->tokenRequest($client + ['redirect_uri' => $app->redirectUri, 'code' => $code]);

        return $this->tokenRequest($client + ['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $short->accessToken]);
    }

    public function refreshToken(AppCredentials $app, TokenSet $token): TokenSet
    {
        throw new ApiException('Meta access cannot be refreshed; the account must be reauthorised.', ApiException::AUTH);
    }

    /**
     * Removes only this integration's permission, so a Facebook Pages connection of the same app keeps working.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        $this->call(fn () => $this->api()->delete(self::GRAPH . '/me/permissions/ads_read', ['access_token' => $token->accessToken]));
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me = $this->graph($token, '/me', ['fields' => 'id,name']);

        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['name'] ?? ''));
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $rows     = $this->pages($token, '/me/adaccounts', ['fields' => 'id,account_id,name,currency,timezone_name,account_status', 'limit' => 100]);
        $accounts = [];

        foreach ($rows as $row) {
            // 101 = closed.
            if (!preg_match('/^act_\d+$/', (string) ($row['id'] ?? '')) || (int) ($row['account_status'] ?? 0) === 101) {
                continue;
            }

            $timezone = (string) ($row['timezone_name'] ?? '');

            foreach (self::PLATFORMS as $platform => $label) {
                $accounts[] = new AccountDescriptor(
                    $row['id'] . ':' . $platform,
                    'ad_account',
                    ((string) ($row['name'] ?? '') ?: $row['id']) . ' (' . $label . ')',
                    (string) $row['id'],
                    '',
                    null,
                    \in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : 'UTC',
                    strtoupper((string) ($row['currency'] ?? '')),
                    $platform
                );
            }
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        [$id] = $this->split($account);
        $row  = $this->graph($account->token, '/' . $id, ['fields' => 'id,name,account_status']);

        return ($row['id'] ?? '') === $id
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
        [$id, $platform] = $this->split($account);
        $values          = [];

        for ($start = $range->start; $start <= $range->end; $start = $end->modify('+1 day')) {
            $end  = min($start->modify('+29 days'), $range->end);
            $rows = $this->pages($account->token, '/' . $id . '/insights', [
                'level'          => 'account',
                'time_increment' => 1,
                'time_range'     => json_encode(['since' => $start->format('Y-m-d'), 'until' => $end->format('Y-m-d')], JSON_THROW_ON_ERROR),
                'fields'         => self::FIELDS,
                'breakdowns'     => 'publisher_platform',
            ]);

            foreach ($rows as $row) {
                if (($row['publisher_platform'] ?? '') !== $platform || !isset($row['date_start'])) {
                    continue;
                }

                foreach ($this->normalize($row) as $key => [$value, $field]) {
                    $values[] = new MetricValue($key, (string) $row['date_start'], $value, MetricKind::Counter, $field, Capabilities::ORIGIN_PAID);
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
     * Campaigns take the place of posts. The cursor is Meta's "after" value.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        [$id]  = $this->split($account);
        $data  = $this->graph($account->token, '/' . $id . '/campaigns', [
            'fields'           => 'id,name,start_time,created_time',
            'effective_status' => '["ACTIVE","PAUSED","ARCHIVED","IN_PROCESS","WITH_ISSUES"]',
            'limit'            => 100,
        ] + ($cursor !== null ? ['after' => $cursor] : []));
        $items = [];

        foreach ($data['data'] ?? [] as $campaign) {
            if (empty($campaign['id'])) {
                continue;
            }

            $started = (string) ($campaign['start_time'] ?? $campaign['created_time'] ?? '');
            $name    = mb_substr((string) ($campaign['name'] ?? ''), 0, 200);
            $items[] = new PostItem((string) $campaign['id'], 'campaign', $name, '', $started !== '' ? new \DateTimeImmutable($started) : null);
        }

        return new PostPage($items, $this->after($data));
    }

    /**
     * Totals per campaign on this platform; "maximum" covers up to 37 months. Campaigns without
     * delivery on the platform are not returned.
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        [$id, $platform] = $this->split($account);
        $rows            = $this->pages($account->token, '/' . $id . '/insights', [
            'level'       => 'campaign',
            'date_preset' => 'maximum',
            'fields'      => 'campaign_id,' . self::FIELDS,
            'breakdowns'  => 'publisher_platform',
            'filtering'   => json_encode([
                ['field' => 'campaign.id', 'operator' => 'IN', 'value' => array_values($externalIds)],
            ], JSON_THROW_ON_ERROR),
        ]);
        $result          = [];

        foreach ($rows as $row) {
            if (($row['publisher_platform'] ?? '') === $platform && !empty($row['campaign_id'])) {
                $values   = array_map(static fn (array $m): float => $m[0], $this->normalize($row));
                $result[] = new PostMetrics((string) $row['campaign_id'], $values);
            }
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * A figure Meta leaves out stays missing: it can mean "not available", not only zero.
     *
     * @param   array<string, mixed>  $row
     *
     * @return  array<string, array{0: float, 1: string}>  Metric key => [value, source field].
     */
    private function normalize(array $row): array
    {
        foreach ($row['actions'] ?? [] as $action) {
            $row['actions.' . ($action['action_type'] ?? '')] = $action['value'] ?? null;
        }

        $values = [];

        foreach (self::METRICS as $field => [$key]) {
            if (is_numeric($row[$field] ?? null)) {
                $values[$key] = [(float) $row[$field], $field];
            }
        }

        return $values;
    }

    /**
     * @return  array{0: string, 1: string}  Ad account ID and platform.
     */
    private function split(AccountContext $account): array
    {
        $parts = explode(':', $account->externalId, 2);

        return [$parts[0], $parts[1] ?? 'facebook'];
    }

    /**
     * All rows of a paged edge.
     *
     * @param   array<string, string|int>  $query
     *
     * @return  list<array<string, mixed>>
     */
    private function pages(TokenSet $token, string $path, array $query): array
    {
        $rows  = [];
        $after = null;

        for ($page = 0; $page < 100; $page++) {
            $data  = $this->graph($token, $path, $query + ($after !== null ? ['after' => $after] : []));
            $rows  = array_merge($rows, array_values($data['data'] ?? []));
            $after = $this->after($data);

            if ($after === null) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @param   array<mixed>  $data
     */
    private function after(array $data): ?string
    {
        $after = $data['paging']['cursors']['after'] ?? null;

        return isset($data['paging']['next']) && \is_string($after) && $after !== '' ? $after : null;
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
     * @param   array<string, string>  $query
     */
    private function tokenRequest(array $query): TokenSet
    {
        return $this->parseTokenResponse($this->call(fn () => $this->api()->get($this->getTokenEndpoint(), $query))->json());
    }

    /**
     * Meta reports most errors with HTTP 400 and its own codes.
     *
     * @param   callable(): \Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiResponse  $request
     */
    private function call(callable $request): \Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiResponse
    {
        try {
            return $request();
        } catch (ApiException $e) {
            $code     = $e->providerErrorCode;
            $category = match (true) {
                \in_array($code, self::AUTH_ERRORS, true)          => ApiException::AUTH,
                \in_array($code, self::QUOTA_ERRORS, true)         => ApiException::QUOTA,
                $code === '10', $code >= '200' && $code <= '299',
                str_contains($e->getMessage(), 'subcode 3191001')  => ApiException::PERMISSION,
                $code === '1', $code === '2'                       => ApiException::TEMPORARY,
                default                                            => $e->category,
            };

            throw $category === $e->category
                ? $e
                : new ApiException($e->getMessage(), $category, $e->httpStatus, $code, $e->retryAfterSeconds, $e);
        }
    }
}
