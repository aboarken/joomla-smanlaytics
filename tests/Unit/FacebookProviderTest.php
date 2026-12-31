<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use Joomla\Http\Http;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DiscoveryProblem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Plugin\Smanlaytics\Facebook\Provider\FacebookProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Uses constructed responses in the documented format (tests/fixtures/facebook).
 */
final class FacebookProviderTest extends TestCase
{
    private const PAGE  = '111111111111111';
    private const GRAPH = 'https://graph.facebook.com/v27.0';

    private FakeTransport $transport;

    private FacebookProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new FacebookProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/facebook/' . $name . '.json');
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('1122334455', 'app-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::PAGE, 'page', new TokenSet('EAAPageTokenA'));
    }

    /**
     * @return  array<string, string>
     */
    private function query(int $request): array
    {
        parse_str((string) parse_url($this->transport->requests[$request]['url'], PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * Answers insights requests by metric name with the given fixtures, and everything else with an empty data set.
     *
     * @param   array<string, string>  $byMetric  metric => fixture name or raw body
     */
    private function insights(array $byMetric, int $status = 200): void
    {
        $this->transport->respondWith(function (string $method, string $url) use ($byMetric, $status): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            $metric = (string) ($q['metric'] ?? '');

            if (isset($byMetric[$metric])) {
                $body = $byMetric[$metric];

                return [str_starts_with($body, 'error') ? 400 : $status, str_starts_with($body, '{') ? $body : $this->fixture($body)];
            }

            return [200, '{"data":[]}'];
        });
    }

    public function testAuthorizationUrl(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://www.facebook.com/v27.0/dialog/oauth?', $url);
        $this->assertSame('pages_show_list,business_management,pages_read_engagement,pages_read_user_content,read_insights', $query['scope']);
        $this->assertSame('STATE', $query['state']);
        $this->assertSame('code', $query['response_type']);
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    public function testCodeIsExchangedForALongLivedUserToken(): void
    {
        $this->transport->queue(200, '{"access_token":"EAAshort","token_type":"bearer","expires_in":5183}');
        $this->transport->queue(200, '{"access_token":"EAAlong","token_type":"bearer","expires_in":5183944}');

        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'unused');

        $this->assertSame('GET', $this->transport->requests[0]['method']);
        $this->assertStringStartsWith(self::GRAPH . '/oauth/access_token?', $this->transport->requests[0]['url']);
        $this->assertSame('CODE', $this->query(0)['code']);
        $this->assertSame('fb_exchange_token', $this->query(1)['grant_type']);
        $this->assertSame('EAAshort', $this->query(1)['fb_exchange_token']);
        $this->assertSame('EAAlong', $token->accessToken);
        $this->assertNull($token->refreshToken);
        $this->assertGreaterThan(time() + 59 * 86400, $token->expiresAt);
    }

    public function testRefreshIsNotPossibleAndMakesNoRequest(): void
    {
        try {
            $this->provider->refreshToken($this->app(), new TokenSet('EAAlong'));
            $this->fail('Expected reauthorization to be required.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }

        $this->assertSame([], $this->transport->requests);
        $this->assertFalse($this->provider->getCapabilities()->supportsRefresh);
    }

    public function testIdentityIsTheAppScopedUserId(): void
    {
        $this->transport->queue(200, $this->fixture('me'));

        $identity = $this->provider->getIdentity($this->app(), new TokenSet('EAAlong'));

        $this->assertSame('1234567890123456', $identity->externalUserId);
        $this->assertSame('id,name', $this->query(0)['fields']);
    }

    public function testDiscoveryKeepsPagesWithInsightsAccessAndFollowsPaging(): void
    {
        $this->transport->queue(200, $this->fixture('accounts-page1'));
        $this->transport->queue(200, $this->fixture('accounts-page2'));

        $pages = $this->provider->discoverAccounts($this->app(), new TokenSet('EAAlong'));

        $this->assertSame(['111111111111111', '333333333333333'], array_map(static fn ($p) => $p->externalId, $pages));
        $this->assertSame('QVFIUb', $this->query(1)['after']);
        // Each Page gets its own (non-expiring) Page token.
        $this->assertSame('EAAPageTokenA', $pages[0]->token?->accessToken);
        $this->assertNull($pages[0]->token?->expiresAt);
        $this->assertSame('page', $pages[0]->accountType);
    }

    /**
     * Graph API v17.0 changelog: Pages of a business portfolio are listed only with business_management.
     */
    public function testBusinessPermissionIsRequestedAndDeclinedOnesAreAskedAgain(): void
    {
        parse_str((string) parse_url($this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE'), PHP_URL_QUERY), $query);

        $this->assertContains('business_management', explode(',', $query['scope']));
        $this->assertSame('rerequest', $query['auth_type']);
    }

    public function testMissingPermissionIsExplained(): void
    {
        $this->transport->queue(200, '{"data": [{"permission": "pages_show_list", "status": "granted"}, {"permission": "business_management", "status": "declined"},'
            . '{"permission": "pages_read_engagement", "status": "granted"}, {"permission": "pages_read_user_content", "status": "granted"}, {"permission": "read_insights", "status": "granted"}]}');

        $problem = $this->provider->explainNoAccounts($this->app(), new TokenSet('EAAlong'));

        $this->assertSame(DiscoveryProblem::PERMISSION, $problem?->reason);
        $this->assertSame(['business_management'], $problem->details);
    }

    public function testMissingRoleOnThePageIsExplained(): void
    {
        $granted = (string) json_encode(['data' => array_map(static fn ($s) => ['permission' => $s, 'status' => 'granted'], $this->provider->getCapabilities()->scopes)]);
        $this->transport->queue(200, $granted);
        $this->transport->queue(200, '{"data": [{"id": "2", "name": "Moderated Only"}]}');
        $this->transport->queue(200, $granted);
        $this->transport->queue(200, '{"data": []}');

        $problem = $this->provider->explainNoAccounts($this->app(), new TokenSet('EAAlong'));

        $this->assertSame(DiscoveryProblem::ROLE, $problem?->reason);
        $this->assertSame(['Moderated Only'], $problem->details);
        $this->assertNull($this->provider->explainNoAccounts($this->app(), new TokenSet('EAAlong')));
    }

    public function testDailyInsightsAreMappedToPacificDays(): void
    {
        $this->insights([
            'page_post_engagements'             => 'insights-engagements',
            'page_daily_follows_unique'         => 'insights-follows',
            'page_daily_unfollows_unique'       => 'insights-unfollows',
            'page_actions_post_reactions_total' => 'insights-reactions',
        ]);

        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02'));
        $map    = [];

        foreach ($values as $value) {
            $map[$value->key . '@' . $value->date] = $value->value;
        }

        // end_time 2026-12-02T08:00:00+0000 is midnight Pacific at the end of 1 December.
        $this->assertSame(40.0, $map['core.engagements@2026-12-01']);
        $this->assertSame(55.0, $map['core.engagements@2026-12-02']);
        $this->assertSame(26.0, $map['core.reactions@2026-12-01']);
        $this->assertSame(20.0, $map['facebook.reactions_like@2026-12-01']);
        $this->assertSame(0.0, $map['core.reactions@2026-12-02']);
        $this->assertSame(7.0, $map['core.follower_change@2026-12-01']);
        $this->assertSame(-2.0, $map['core.follower_change@2026-12-02']);
        // Deprecated impressions metrics are neither requested nor invented.
        $this->assertArrayNotHasKey('core.impressions@2026-12-01', $map);

        $requested = array_map(fn (int $i) => $this->query($i)['metric'], array_keys($this->transport->requests));
        $this->assertNotContains('page_impressions', $requested);
        $this->assertNotContains('page_fans', $requested);
        $this->assertSame('2026-12-01', $this->query(0)['since']);
        $this->assertSame('2026-12-03', $this->query(0)['until']);
        $this->assertSame('EAAPageTokenA', $this->query(0)['access_token']);
    }

    public function testEveryReturnedMetricIsDeclared(): void
    {
        $this->insights(['page_post_engagements' => 'insights-engagements', 'page_actions_post_reactions_total' => 'insights-reactions']);
        $declared = array_map(static fn ($d) => $d->key, $this->provider->getMetricDefinitions());

        foreach ($this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02')) as $value) {
            $this->assertContains($value->key, $declared);
        }
    }

    public function testLongRangesAreSplitIntoNinetyDayWindows(): void
    {
        $this->insights([]);

        $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-01-01', '2026-04-30'));

        $windows = [];

        foreach (array_keys($this->transport->requests) as $i) {
            $q = $this->query($i);
            $windows[$q['since'] . '/' . $q['until']] = true;
        }

        $this->assertSame(['2026-01-01/2026-04-01', '2026-04-01/2026-05-01'], array_keys($windows));
    }

    public function testAWithdrawnMetricIsSkippedWithoutLosingTheOthers(): void
    {
        $this->insights(['page_media_view' => 'error-invalid-metric', 'page_post_engagements' => 'insights-engagements']);

        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02'));

        $this->assertNotSame([], array_filter($values, static fn ($v) => $v->key === 'core.engagements'));
        $this->assertSame([], array_filter($values, static fn ($v) => $v->key === 'facebook.media_views'));
    }

    public function testExpiredTokenRequiresReauthorization(): void
    {
        $this->transport->queue(400, $this->fixture('error-token'));

        try {
            $this->provider->validateConnection($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
            $this->assertSame('190', $e->providerErrorCode);
        }
    }

    public function testRateLimitIsAQuotaError(): void
    {
        $this->transport->queue(400, $this->fixture('error-rate'));

        try {
            $this->provider->fetchAccountSnapshot($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::QUOTA, $e->category);
            $this->assertTrue($e->isRetryable());
        }
    }

    public function testSnapshot(): void
    {
        $this->transport->queue(200, '{"followers_count": 4821, "id": "111111111111111"}');

        $values = $this->provider->fetchAccountSnapshot($this->app(), $this->account());

        $this->assertSame('core.followers', $values[0]->key);
        $this->assertSame(4821.0, $values[0]->value);
        $this->assertSame(MetricKind::Gauge, $values[0]->kind);
    }

    public function testPostsAndPaging(): void
    {
        $this->transport->queue(200, $this->fixture('published-posts'));

        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertStringContainsString('/' . self::PAGE . '/published_posts', $this->transport->requests[0]['url']);
        $this->assertCount(2, $page->items);
        $this->assertSame('Hello <b>world</b>', $page->items[0]->title);
        $this->assertSame('2026-12-02', $page->items[0]->publishedAt?->format('Y-m-d'));
        $this->assertSame('', $page->items[1]->title);

        $this->transport->queue(200, '{"data":[]}');
        $this->provider->fetchPosts($this->app(), $this->account(), $page->nextCursor);
        $this->assertSame('Q2', $this->query(1)['after']);
    }

    public function testPostMetrics(): void
    {
        $this->transport->queue(200, $this->fixture('post-insights'));
        $this->transport->queue(200, $this->fixture('post-shares'));

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['111111111111111_900000000000001']);

        $this->assertSame('lifetime', $this->query(0)['period']);
        $this->assertSame(
            ['facebook.media_views' => 1500.0, 'facebook.media_viewers' => 1100.0, 'core.clicks' => 42.0, 'core.reactions' => 34.0, 'core.shares' => 7.0],
            $metrics[0]->values
        );
    }

    public function testPostMetricsSurviveMissingInsights(): void
    {
        $this->transport->queue(400, $this->fixture('error-invalid-metric'));
        $this->transport->queue(200, $this->fixture('post-shares'));

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['111111111111111_900000000000001']);

        $this->assertSame(['core.shares' => 7.0], $metrics[0]->values);
    }

    public function testRevocationKeepsPermissionsSharedWithInstagram(): void
    {
        $this->transport->respondWith(static fn (): array => [200, '{"success":true}']);
        $this->provider->revokeToken($this->app(), new TokenSet('EAAlong'));

        $urls = array_map(static fn (array $r): string => (string) strtok($r['url'], '?'), $this->transport->requests);

        $this->assertSame([self::GRAPH . '/me/permissions/pages_read_user_content', self::GRAPH . '/me/permissions/read_insights'], $urls);
        $this->assertSame('DELETE', $this->transport->requests[0]['method']);
    }

    public function testAudienceIsNotCollected(): void
    {
        $this->assertSame([], $this->provider->fetchAudience($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02')));
        $this->assertSame([], $this->transport->requests);
    }
}
