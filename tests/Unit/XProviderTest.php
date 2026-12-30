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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Plugin\Smanlaytics\X\Provider\XProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of the X API v2 reference on docs.x.com (invented values).
 */
final class XProviderTest extends TestCase
{
    private const USER = '2244994945';

    private FakeTransport $transport;

    private XProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new XProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('x-client', 'x-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::USER, 'account', new TokenSet('x-access', 'x-refresh', time() + 7000));
    }

    private function me(): string
    {
        return '{"data":{"id":"' . self::USER . '","name":"Example Org","username":"exampleorg",'
            . '"profile_image_url":"https://pbs.twimg.com/profile_images/1/a_normal.jpg",'
            . '"public_metrics":{"followers_count":5120,"following_count":210,"post_count":3400,"listed_count":77,"like_count":900}}}';
    }

    /**
     * @return  array<string, string>
     */
    private function query(int $request): array
    {
        parse_str((string) parse_url($this->transport->requests[$request]['url'], PHP_URL_QUERY), $query);

        return $query;
    }

    public function testAuthorizationUrlUsesPkce(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://x.com/i/oauth2/authorize?', $url);
        $this->assertSame('x-client', $query['client_id']);
        $this->assertSame('tweet.read users.read offline.access', $query['scope']);
        $this->assertSame('CHALLENGE', $query['code_challenge']);
        $this->assertSame('S256', $query['code_challenge_method']);
    }

    public function testCodeExchangeUsesBasicAuthAndVerifier(): void
    {
        $this->transport->queue(200, '{"token_type":"bearer","expires_in":7200,"access_token":"x-access","scope":"tweet.read users.read offline.access","refresh_token":"x-refresh"}');

        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'VERIFIER');

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('https://api.x.com/2/oauth2/token', $this->transport->requests[0]['url']);
        $this->assertSame('Basic ' . base64_encode('x-client:x-secret'), $this->transport->requests[0]['headers']['Authorization']);
        $this->assertSame('VERIFIER', $form['code_verifier']);
        $this->assertArrayNotHasKey('client_secret', $form);
        $this->assertSame('x-refresh', $token->refreshToken);
        $this->assertGreaterThan(time() + 7000, $token->expiresAt);
    }

    public function testRevokeSendsBothTokensWithTypeHintAndBasicAuth(): void
    {
        $this->transport->queue(200, '{"revoked":true}');
        $this->transport->queue(200, '{"revoked":true}');

        $this->provider->revokeToken($this->app(), new TokenSet('x-access', 'x-refresh', time() + 60));

        parse_str((string) $this->transport->requests[0]['data'], $first);
        parse_str((string) $this->transport->requests[1]['data'], $second);
        $this->assertSame('https://api.x.com/2/oauth2/revoke', $this->transport->requests[0]['url']);
        $this->assertSame('Basic ' . base64_encode('x-client:x-secret'), $this->transport->requests[0]['headers']['Authorization']);
        $this->assertSame(['token' => 'x-refresh', 'token_type_hint' => 'refresh_token'], $first);
        $this->assertSame(['token' => 'x-access', 'token_type_hint' => 'access_token'], $second);
    }

    public function testUnrecognisedTokenAnsweredAsApplicationOnlyIsAnAuthError(): void
    {
        // The live API's answer to an unknown token on /2/users/me (2026-12-18).
        $this->transport->queue(403, '{"title":"Unsupported Authentication","detail":"Authenticating with OAuth 2.0 Application-Only is forbidden for this endpoint.  Supported authentication types are [OAuth 1.0a User Context, OAuth 2.0 User Context].","type":"https://api.twitter.com/2/problems/unsupported-authentication","status":403}');

        try {
            $this->provider->fetchAccountSnapshot($this->app(), $this->account());
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }
    }

    public function testDiscoversTheSignedInAccount(): void
    {
        $this->transport->queue(200, $this->me());

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('x-access'));

        $this->assertCount(1, $accounts);
        $this->assertSame(self::USER, $accounts[0]->externalId);
        $this->assertSame('Example Org', $accounts[0]->name);
        $this->assertSame('@exampleorg', $accounts[0]->handle);
        $this->assertSame('https://api.x.com/2/users/me', strtok($this->transport->requests[0]['url'], '?'));
        $this->assertStringContainsString('public_metrics', $this->query(0)['user_fields'] ?? $this->query(0)['user.fields'] ?? '');
        $this->assertSame('Bearer x-access', $this->transport->requests[0]['headers']['Authorization']);
    }

    public function testSnapshotMapsPublicMetrics(): void
    {
        $this->transport->queue(200, $this->me());

        $values = [];

        foreach ($this->provider->fetchAccountSnapshot($this->app(), $this->account()) as $value) {
            $values[$value->key] = $value->value;
        }

        $this->assertSame(['core.followers' => 5120.0, 'x.following_count' => 210.0, 'x.post_count' => 3400.0, 'x.listed_count' => 77.0], $values);
    }

    public function testPostsArePagedWithTheNextToken(): void
    {
        $this->transport->queue(200, '{"data":[{"id":"1870000000000000001","text":"Hello","created_at":"2026-12-10T09:00:00.000Z"}],'
            . '"meta":{"result_count":1,"next_token":"7140dibdnow9c7btw4"}}');
        $this->transport->queue(200, '{"meta":{"result_count":0}}');

        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame('https://api.x.com/2/users/' . self::USER . '/tweets', strtok($this->transport->requests[0]['url'], '?'));
        $this->assertSame('100', $this->query(0)['max_results']);
        $this->assertCount(1, $page->items);
        $this->assertSame('Hello', $page->items[0]->title);
        $this->assertSame('2026-12-10', $page->items[0]->publishedAt?->format('Y-m-d'));

        $last = $this->provider->fetchPosts($this->app(), $this->account(), $page->nextCursor);

        $this->assertSame('7140dibdnow9c7btw4', $this->query(1)['pagination_token']);
        $this->assertSame([], $last->items);
        $this->assertNull($last->nextCursor);
    }

    public function testPostMetricsAreRequestedInChunksOf100(): void
    {
        $ids = array_map(static fn (int $i): string => (string) (1870000000000000000 + $i), range(1, 150));
        $this->transport->queue(200, '{"data":[{"id":"1870000000000000001","public_metrics":{"repost_count":2,"reply_count":1,'
            . '"like_count":30,"quote_count":0,"bookmark_count":4,"impression_count":1200}}]}');
        $this->transport->queue(200, '{"data":[{"id":"1870000000000000150","public_metrics":{"like_count":3}}]}');

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), $ids);

        $this->assertCount(100, explode(',', $this->query(0)['ids']));
        $this->assertCount(50, explode(',', $this->query(1)['ids']));
        $this->assertSame([
            'core.impressions' => 1200.0,
            'core.reactions'   => 30.0,
            'core.comments'    => 1.0,
            'core.shares'      => 2.0,
            'x.quotes'         => 0.0,
            'core.saves'       => 4.0,
        ], $metrics[0]->values);
        $this->assertSame(['core.reactions' => 3.0], $metrics[1]->values);
    }

    public function testFormerFieldNamesAreUnderstoodToo(): void
    {
        $this->transport->queue(200, '{"data":[{"id":"1","public_metrics":{"retweet_count":7}}]}');
        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['1']);

        $this->assertSame(['core.shares' => 7.0], $metrics[0]->values);
    }

    public function testUnauthorizedIsAnAuthError(): void
    {
        $this->transport->queue(401, '{"title":"Unauthorized","type":"about:blank","status":401,"detail":"Unauthorized"}');

        try {
            $this->provider->fetchAccountSnapshot($this->app(), $this->account());
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }
    }

    public function testRateLimitIsAQuotaError(): void
    {
        $this->transport->queue(429, '{"title":"Too Many Requests","detail":"Too Many Requests","type":"about:blank","status":429}', ['retry-after' => '60']);

        try {
            $this->provider->fetchPosts($this->app(), $this->account(), null);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::QUOTA, $e->category);
        }
    }

    public function testNoAccountTimeSeriesOrAudience(): void
    {
        $range = new \Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-10'));

        $this->assertSame([], $this->provider->fetchAccountMetrics($this->app(), $this->account(), $range));
        $this->assertSame([], $this->provider->fetchAudience($this->app(), $this->account(), $range));
        $this->assertCount(0, $this->transport->requests);
    }
}
