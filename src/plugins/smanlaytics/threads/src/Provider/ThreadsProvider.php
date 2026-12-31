<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_threads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Threads\Provider;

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
 * Threads through the Threads API (graph.threads.com, v1.0).
 *
 * Verified against developers.facebook.com/docs/threads on 2026-12-17; see docs/providers/threads.md
 * for the sources and the points to confirm during live validation.
 *
 * @since  0.6.0
 */
final class ThreadsProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface, ProviderNoticesInterface
{
    use CollectsNoticesTrait;

    private const HOST    = 'https://graph.threads.com';
    private const API     = self::HOST . '/v1.0';
    private const TIMEZONE = 'America/Los_Angeles';

    /**
     * "The earliest Unix timestamp that can be used is 1712991600" (2024-04-13).
     */
    private const EARLIEST_INSIGHTS = 1712991600;

    /**
     * No maximum range is documented; requests are kept to 90 days.
     */
    private const MAX_RANGE_DAYS = 90;

    /**
     * User metrics reported as a total over since/until, queried one Pacific day at a time.
     *
     * @var array<string, list<array{0: string, 1: MetricKind}>>
     */
    private const DAILY_TOTALS = [
        'likes'   => [['core.reactions', MetricKind::Counter], ['threads.likes', MetricKind::Counter]],
        'replies' => [['core.comments', MetricKind::Counter], ['threads.replies', MetricKind::Counter]],
        'reposts' => [['core.shares', MetricKind::Counter], ['threads.reposts', MetricKind::Counter]],
        'quotes'  => [['threads.quotes', MetricKind::Counter]],
        'clicks'  => [['core.clicks', MetricKind::Counter]],
    ];

    /**
     * Stable post metrics; "views" and "shares" are documented as "in development" and fetched separately.
     *
     * @var array<string, string>
     */
    private const POST_METRICS = [
        'likes'   => 'core.reactions',
        'replies' => 'core.comments',
        'reposts' => 'core.shares',
        'quotes'  => 'threads.quotes',
    ];

    /**
     * @var array<string, string>
     */
    private const POST_METRICS_IN_DEVELOPMENT = [
        'views'  => 'core.views',
        'shares' => 'threads.shares',
    ];

    public function getKey(): string
    {
        return 'threads';
    }

    public function getName(): string
    {
        return 'Threads';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['threads_basic', 'threads_manage_insights'],
            true,
            false,
            'https://developers.facebook.com/docs/threads',
            true,
            7 * 86400,
            true,
            // One request per day of data: a first synchronisation is stored step by step.
            maxRangeDays: 7
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_THREADS_SETUP_1', [
                'Register as a Meta developer' => 'https://developers.facebook.com/docs/development/register',
            ]),
            new SetupStep('PLG_SMANLAYTICS_THREADS_SETUP_2', [
                'Create a Meta app' => 'https://developers.facebook.com/apps/creation/',
                'Create an app (Meta guide)' => 'https://developers.facebook.com/docs/development/create-an-app',
            ]),
            new SetupStep('PLG_SMANLAYTICS_THREADS_SETUP_3', [
                'Meta App Dashboard' => 'https://developers.facebook.com/apps/',
                'Threads use case (Meta guide)' => 'https://developers.facebook.com/docs/development/create-an-app/threads-use-case',
            ], permissions: [
                'threads_basic' => 'PLG_SMANLAYTICS_THREADS_PERMISSION_1',
                'threads_manage_insights' => 'PLG_SMANLAYTICS_THREADS_PERMISSION_2',
            ], note: 'PLG_SMANLAYTICS_THREADS_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_THREADS_SETUP_4'),
            new SetupStep('PLG_SMANLAYTICS_THREADS_SETUP_5', [
                'Threads testers (Meta guide)' => 'https://developers.facebook.com/docs/threads/get-started',
            ]),
            new SetupStep('PLG_SMANLAYTICS_THREADS_SETUP_6'),
            new SetupStep('PLG_SMANLAYTICS_THREADS_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['graph.threads.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        // threads.com/oauth/authorize answers with a permanent redirect to this address (checked 2026-12-18).
        return 'https://www.threads.com/oauth/authorize';
    }

    protected function getTokenEndpoint(): string
    {
        return self::HOST . '/oauth/access_token';
    }

    /**
     * PKCE is not described for the Threads authorization flow.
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
     * Code → short-lived token (1 hour) → long-lived token (60 days).
     */
    public function exchangeCode(AppCredentials $app, string $code, string $codeVerifier): TokenSet
    {
        $short = $this->requestToken($app, [
            'grant_type'   => 'authorization_code',
            'code'         => $code,
            'redirect_uri' => $app->redirectUri,
        ]);

        return $this->parseTokenResponse($this->call(fn () => $this->api()->get(self::HOST . '/access_token', [
            'grant_type'    => 'th_exchange_token',
            'client_secret' => $app->clientSecret,
            'access_token'  => $short->accessToken,
        ]))->json());
    }

    /**
     * A long-lived token is refreshed with itself while it is valid and at least 24 hours old.
     */
    public function refreshToken(AppCredentials $app, TokenSet $token): TokenSet
    {
        return $this->parseTokenResponse($this->call(fn () => $this->api()->get(self::HOST . '/refresh_access_token', [
            'grant_type'   => 'th_refresh_token',
            'access_token' => $token->accessToken,
        ]))->json());
    }

    /**
     * No revocation endpoint is documented; permission grants lapse after 90 days without refresh.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
    }

    /**
     * The user ID is read from /me as a string: the token response returns it as a JSON number that
     * may lose precision.
     */
    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me = $this->graph($token, '/me', ['fields' => 'id,username,name']);

        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['username'] ?? $me['name'] ?? ''));
    }

    /**
     * A Threads authorization covers exactly one profile.
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $me = $this->graph($token, '/me', ['fields' => 'id,username,name,threads_profile_picture_url']);

        if (empty($me['id'])) {
            return [];
        }

        return [new AccountDescriptor(
            (string) $me['id'],
            'profile',
            (string) ($me['name'] ?? $me['username'] ?? $me['id']),
            isset($me['username']) ? '@' . $me['username'] : '',
            (string) ($me['threads_profile_picture_url'] ?? ''),
            null,
            self::TIMEZONE
        )];
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $me = $this->graph($account->token, '/me', ['fields' => 'id,username']);

        return ($me['id'] ?? '') === $account->externalId
            ? new ConnectionStatus(true, (string) ($me['username'] ?? ''))
            : new ConnectionStatus(false, 'The authorization belongs to a different Threads profile.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [new MetricDefinition('threads.profile_views', MetricKind::Counter, 'views')];

        foreach (self::DAILY_TOTALS as $source => $targets) {
            foreach ($targets as [$key, $kind]) {
                $definitions[] = new MetricDefinition($key, $kind, $source);
            }
        }

        $definitions[] = new MetricDefinition('core.engagements', MetricKind::Counter, 'likes+replies+reposts+quotes');
        $definitions[] = new MetricDefinition('core.followers', MetricKind::Gauge, 'followers_count');
        $definitions[] = new MetricDefinition('core.views', MetricKind::Counter, 'views (post)');
        $definitions[] = new MetricDefinition('threads.shares', MetricKind::Counter, 'shares (post)');

        return $definitions;
    }

    /**
     * Not stated in the documentation (see docs/providers/threads.md); Pacific days are assumed, as for
     * the other Meta APIs, until confirmed during validation.
     */
    public function getReportingTimezone(): string
    {
        return self::TIMEZONE;
    }

    public function getDataLatencyDays(): int
    {
        return 3;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $range = $this->clampToEarliest($range);

        if ($range === null) {
            return [];
        }

        $values = $this->profileViews($account, $range);
        $tz     = new \DateTimeZone(self::TIMEZONE);
        $path   = '/' . rawurlencode($account->externalId) . '/threads_insights';

        for ($day = $range->start; $day <= $range->end; $day = $day->modify('+1 day')) {
            $date  = $day->format('Y-m-d');
            $start = new \DateTimeImmutable($date . ' 00:00:00', $tz);
            $data  = $this->graph($account->token, $path, [
                'metric' => implode(',', array_keys(self::DAILY_TOTALS)),
                'since'  => $start->getTimestamp(),
                'until'  => $start->modify('+1 day')->getTimestamp(),
            ]);

            $totals = [];

            foreach ($data['data'] ?? [] as $series) {
                $name = (string) ($series['name'] ?? '');

                if (!isset(self::DAILY_TOTALS[$name])) {
                    continue;
                }

                $value = $name === 'clicks' ? $this->sumLinkValues($series) : ($series['total_value']['value'] ?? null);

                if (!is_numeric($value)) {
                    continue;
                }

                $totals[$name] = (float) $value;

                foreach (self::DAILY_TOTALS[$name] as [$key, $kind]) {
                    $values[] = new MetricValue($key, $date, (float) $value, $kind, $name);
                }
            }

            if (isset($totals['likes'], $totals['replies'], $totals['reposts'], $totals['quotes'])) {
                $sum      = $totals['likes'] + $totals['replies'] + $totals['reposts'] + $totals['quotes'];
                $values[] = new MetricValue('core.engagements', $date, $sum, MetricKind::Counter, 'likes+replies+reposts+quotes');
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $data  = $this->graph($account->token, '/' . rawurlencode($account->externalId) . '/threads_insights', ['metric' => 'followers_count']);
        $today = (new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE)))->format('Y-m-d');

        foreach ($data['data'] ?? [] as $series) {
            $value = $series['total_value']['value'] ?? null;

            if (($series['name'] ?? '') === 'followers_count' && is_numeric($value)) {
                return [new MetricValue('core.followers', $today, (float) $value, MetricKind::Gauge, 'followers_count')];
            }
        }

        return [];
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $query = ['fields' => 'id,media_type,permalink,text,timestamp,is_quote_post', 'limit' => 100];
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && isset($state['after'])) {
            $query['after'] = (string) $state['after'];
        }

        $data  = $this->graph($account->token, '/' . rawurlencode($account->externalId) . '/threads', $query);
        $items = [];

        foreach (ResponseData::rows($data['data'] ?? null) as $post) {
            $permalink = (string) ($post['permalink'] ?? '');
            $items[]   = new PostItem(
                (string) $post['id'],
                // Reposts of other users' posts ("REPOST_FACADE") have no insights of their own.
                ($post['media_type'] ?? '') === 'REPOST_FACADE' ? 'repost' : (!empty($post['is_quote_post']) ? 'quote' : 'thread'),
                mb_substr(trim((string) ($post['text'] ?? '')), 0, 200),
                str_starts_with($permalink, 'https://') ? $permalink : '',
                ResponseData::time($post['timestamp'] ?? null)
            );
        }

        $after = $data['paging']['cursors']['after'] ?? null;
        $next  = \is_string($after) && $after !== '' && \count($data['data'] ?? []) > 0 ? json_encode(['after' => $after]) : null;

        return new PostPage($items, $next ?: null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        return $this->readPosts($externalIds, function (string $postId) use ($account): array {
            $path   = '/' . rawurlencode($postId) . '/insights';
            $stable = $this->graph($account->token, $path, ['metric' => implode(',', array_keys(self::POST_METRICS))]);
            $values = $this->postValues($stable, self::POST_METRICS);

            // Metrics "in development" may be rejected; that must not lose the stable ones.
            try {
                $extra = $this->graph($account->token, $path, ['metric' => implode(',', array_keys(self::POST_METRICS_IN_DEVELOPMENT))]);
                $values += $this->postValues($extra, self::POST_METRICS_IN_DEVELOPMENT);
            } catch (ApiException $e) {
                if ($e->category === ApiException::AUTH || $e->isRetryable()) {
                    throw $e;
                }

                $this->leftOut(implode(',', array_keys(self::POST_METRICS_IN_DEVELOPMENT)), $e);
            }

            return $values;
        });
    }

    /**
     * Follower demographics are documented, but the response format of their breakdowns is not;
     * they are not collected until it can be confirmed (see docs/providers/threads.md).
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }

    /**
     * Profile views ("views") are a daily time series.
     *
     * @return  list<MetricValue>
     */
    private function profileViews(AccountContext $account, DateRange $range): array
    {
        $values = [];
        $tz     = new \DateTimeZone(self::TIMEZONE);
        $path   = '/' . rawurlencode($account->externalId) . '/threads_insights';

        for ($start = $range->start; $start <= $range->end; $start = $end->modify('+1 day')) {
            $end   = min($start->modify('+' . (self::MAX_RANGE_DAYS - 1) . ' days'), $range->end);
            $since = new \DateTimeImmutable($start->format('Y-m-d') . ' 00:00:00', $tz);
            $until = new \DateTimeImmutable($end->format('Y-m-d') . ' 00:00:00', $tz);
            $data  = $this->graph($account->token, $path, [
                'metric' => 'views',
                'since'  => $since->getTimestamp(),
                'until'  => $until->modify('+1 day')->getTimestamp(),
            ]);

            foreach ($data['data'] ?? [] as $series) {
                if (($series['name'] ?? '') !== 'views') {
                    continue;
                }

                foreach ($series['values'] ?? [] as $point) {
                    $ends = ResponseData::time($point['end_time'] ?? null);

                    if ($ends === null || !is_numeric($point['value'] ?? null)) {
                        continue;
                    }

                    // A daily value is reported with the end of its day.
                    $date = $ends->setTimezone($tz)->modify('-1 day')->format('Y-m-d');

                    if ($date >= $range->startDate() && $date <= $range->endDate()) {
                        $values[] = new MetricValue('threads.profile_views', $date, (float) $point['value'], MetricKind::Counter, 'views');
                    }
                }
            }
        }

        return $values;
    }

    /**
     * @param   array<mixed>           $data
     * @param   array<string, string>  $map
     *
     * @return  array<string, float>
     */
    private function postValues(array $data, array $map): array
    {
        $values = [];

        foreach ($data['data'] ?? [] as $series) {
            $name  = (string) ($series['name'] ?? '');
            $value = $series['values'][0]['value'] ?? $series['total_value']['value'] ?? null;

            if (isset($map[$name]) && is_numeric($value)) {
                $values[$map[$name]] = (float) $value;
            }
        }

        return $values;
    }

    /**
     * @param   array<mixed>  $series
     */
    private function sumLinkValues(array $series): ?float
    {
        if (!isset($series['link_total_values']) || !\is_array($series['link_total_values'])) {
            return null;
        }

        $links  = $series['link_total_values'];
        $clicks = array_filter(array_column($links, 'value'), 'is_numeric');

        // No links means no clicks; links without a readable count mean that the count is unknown.
        return $links && !$clicks ? null : (float) array_sum($clicks);
    }

    private function clampToEarliest(DateRange $range): ?DateRange
    {
        $earliest = (new \DateTimeImmutable('@' . self::EARLIEST_INSIGHTS))->setTimezone(new \DateTimeZone(self::TIMEZONE));
        $earliest = new \DateTimeImmutable($earliest->format('Y-m-d') . ' 00:00:00');

        if ($range->end < $earliest) {
            return null;
        }

        return $range->start < $earliest ? new DateRange($earliest, $range->end) : $range;
    }

    /**
     * @param   array<string, string|int>  $query
     *
     * @return  array<mixed>
     */
    private function graph(TokenSet $token, string $path, array $query = []): array
    {
        return $this->call(fn () => $this->api()->get(self::API . $path, $query + ['access_token' => $token->accessToken]))->json();
    }

    /**
     * Threads answers an invalid token with Meta's code 190 (seen from the live API on 2026-12-18); its
     * documentation lists no codes.
     *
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
}
