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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Plugin\Smanlaytics\Threads\Provider\ThreadsProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Uses constructed responses in the documented format (tests/fixtures/threads).
 */
final class ThreadsProviderTest extends TestCase
{
    private const USER = '17841400000000001';

    private FakeTransport $transport;

    private ThreadsProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new ThreadsProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/threads/' . $name . '.json');
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('9988776655', 'threads-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::USER, 'profile', new TokenSet('THAAlong', null, time() + 50 * 86400));
    }

    /**
     * @return  array<string, string>
     */
    private function query(int $request): array
    {
        parse_str((string) parse_url($this->transport->requests[$request]['url'], PHP_URL_QUERY), $query);

        return $query;
    }

    public function testAuthorizationUrl(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://www.threads.com/oauth/authorize?', $url);
        $this->assertSame('threads_basic,threads_manage_insights', $query['scope']);
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    public function testCodeExchangeThenLongLivedToken(): void
    {
        $this->transport->queue(200, '{"access_token":"THAAshort","token_type":"bearer","user_id":17841400000000001}');
        $this->transport->queue(200, '{"access_token":"THAAlong","token_type":"bearer","expires_in":5183944}');

        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'unused');

        $this->assertSame('POST', $this->transport->requests[0]['method']);
        $this->assertSame('https://graph.threads.com/oauth/access_token', $this->transport->requests[0]['url']);
        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('authorization_code', $form['grant_type']);
        $this->assertSame('threads-secret', $form['client_secret']);
        $this->assertSame('th_exchange_token', $this->query(1)['grant_type']);
        $this->assertSame('THAAshort', $this->query(1)['access_token']);
        $this->assertSame('THAAlong', $token->accessToken);
        $this->assertGreaterThan(time() + 59 * 86400, $token->expiresAt);
    }

    public function testRefreshUsesTheAccessTokenItself(): void
    {
        $this->transport->queue(200, '{"access_token":"THAArenewed","token_type":"bearer","expires_in":5183944}');

        $token = $this->provider->refreshToken($this->app(), new TokenSet('THAAlong', null, time() + 3 * 86400));

        $this->assertStringStartsWith('https://graph.threads.com/refresh_access_token?', $this->transport->requests[0]['url']);
        $this->assertSame('th_refresh_token', $this->query(0)['grant_type']);
        $this->assertSame('THAArenewed', $token->accessToken);

        $capabilities = $this->provider->getCapabilities();
        $this->assertTrue($capabilities->refreshesWithAccessToken);
        $this->assertSame(7 * 86400, $capabilities->refreshLeadSeconds);
        $this->assertFalse($capabilities->supportsRevoke);
    }

    public function testIdentityAndDiscoveryUseTheStringId(): void
    {
        $this->transport->queue(200, $this->fixture('me'));
        $this->transport->queue(200, $this->fixture('me'));

        $identity = $this->provider->getIdentity($this->app(), new TokenSet('THAAlong'));
        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('THAAlong'));

        $this->assertSame(self::USER, $identity->externalUserId);
        $this->assertCount(1, $accounts);
        $this->assertSame('@example.threads', $accounts[0]->handle);
        $this->assertNull($accounts[0]->token);
    }

    public function testDailyMetrics(): void
    {
        $this->transport->respondWith(function (string $method, string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

            return [200, $this->fixture($q['metric'] === 'views' ? 'views' : 'totals')];
        });

        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02'));
        $map    = [];

        foreach ($values as $value) {
            $map[$value->key . '@' . $value->date] = $value->value;
        }

        // One views request for the range, then one totals request per day.
        $this->assertCount(3, $this->transport->requests);
        $this->assertSame('views', $this->query(0)['metric']);
        $this->assertSame('likes,replies,reposts,quotes,clicks', $this->query(1)['metric']);

        // Day boundaries are Pacific midnight (PST: 08:00 UTC).
        $this->assertSame((string) strtotime('2026-12-01 08:00:00 UTC'), $this->query(1)['since']);
        $this->assertSame((string) strtotime('2026-12-02 08:00:00 UTC'), $this->query(1)['until']);

        $this->assertSame(10.0, $map['threads.profile_views@2026-12-01']);
        $this->assertSame(12.0, $map['core.reactions@2026-12-01']);
        $this->assertSame(3.0, $map['core.comments@2026-12-01']);
        $this->assertSame(2.0, $map['core.shares@2026-12-01']);
        $this->assertSame(15.0, $map['core.clicks@2026-12-01']);
        $this->assertSame(18.0, $map['core.engagements@2026-12-01']);

        $declared = array_map(static fn ($d) => $d->key, $this->provider->getMetricDefinitions());

        foreach ($values as $value) {
            $this->assertContains($value->key, $declared);
        }
    }

    public function testRangesBeforeTheDocumentedFloorAreClamped(): void
    {
        $this->transport->respondWith(fn (): array => [200, '{"data":[]}']);

        $this->assertSame([], $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2024-01-01', '2024-03-01')));
        $this->assertSame([], $this->transport->requests);

        $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2024-04-12', '2024-04-14'));
        $this->assertGreaterThanOrEqual(1712991600, (int) $this->query(0)['since']);
    }

    public function testSnapshot(): void
    {
        $this->transport->queue(200, $this->fixture('followers'));

        $values = $this->provider->fetchAccountSnapshot($this->app(), $this->account());

        $this->assertSame('followers_count', $this->query(0)['metric']);
        $this->assertArrayNotHasKey('since', $this->query(0));
        $this->assertSame(2310.0, $values[0]->value);
    }

    public function testPostsMarkRepostsOfOtherUsers(): void
    {
        $this->transport->queue(200, $this->fixture('threads-list'));

        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame('thread', $page->items[0]->type);
        $this->assertSame('repost', $page->items[1]->type);
        $this->assertNotNull($page->nextCursor);
    }

    public function testPostMetricsKeepStableValuesWhenInDevelopmentMetricsFail(): void
    {
        $this->transport->queue(200, $this->fixture('post-insights'));
        $this->transport->queue(400, '{"error":{"message":"(#100) metric not available","type":"OAuthException","code":100}}');

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['18000000000000002']);

        $this->assertSame(['core.reactions' => 40.0, 'core.comments' => 5.0, 'core.shares' => 3.0, 'threads.quotes' => 1.0], $metrics[0]->values);
    }

    public function testExpiredTokenRequiresReauthorization(): void
    {
        $this->transport->queue(400, $this->fixture('error-token'));

        try {
            $this->provider->validateConnection($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }
    }

    public function testThreadsStyleErrorBodyIsRead(): void
    {
        $this->transport->queue(400, '{"error_type":"OAuthException","code":400,"error_message":"Matching code was not found or was already used"}');

        try {
            $this->provider->exchangeCode($this->app(), 'USED', 'unused');
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertStringContainsString('Matching code was not found', $e->getMessage());
        }
    }

    public function testAPostThePlatformRefusesDoesNotLoseTheOthers(): void
    {
        $this->transport->respondWith(static fn (string $method, string $url): array => str_contains($url, '/222')
            ? [400, '{"error":{"code":100,"message":"Object does not exist","error_subcode":33}}']
            : [200, '{"data":[{"name":"likes","values":[{"value":3}]}]}']);

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['111', '222', '333']);

        $this->assertSame(['111', '333'], array_map(static fn ($m): string => $m->externalId, $metrics));
        $this->assertStringContainsString('posts whose figures cannot be read', implode("\n", $this->provider->takeNotices()));
        $this->assertSame([], $this->provider->takeNotices());
    }
}
