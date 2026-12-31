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
use Smanlaytics\Plugin\Smanlaytics\Pinterest\Provider\PinterestProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of Pinterest's OpenAPI description v5.32.0 (invented values).
 */
final class PinterestProviderTest extends TestCase
{
    private const USER = '549755885175';

    private FakeTransport $transport;

    private PinterestProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new PinterestProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('1234567', 'pin-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::USER, 'business', new TokenSet('pina_token', 'pinr_refresh', time() + 20 * 86400));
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

        $this->assertStringStartsWith('https://www.pinterest.com/oauth/?', $url);
        $this->assertSame('user_accounts:read,boards:read,pins:read', $query['scope']);
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    public function testTokenRequestUsesBasicAuthAndContinuousRefresh(): void
    {
        $this->transport->queue(200, '{"access_token":"pina_1","refresh_token":"pinr_1","response_type":"authorization_code","token_type":"bearer","expires_in":2592000,"refresh_token_expires_in":5184000,"scope":"user_accounts:read,pins:read"}');

        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'unused');

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('https://api.pinterest.com/v5/oauth/token', $this->transport->requests[0]['url']);
        $this->assertSame('Basic ' . base64_encode('1234567:pin-secret'), $this->transport->requests[0]['headers']['Authorization']);
        $this->assertSame('true', $form['continuous_refresh']);
        $this->assertArrayNotHasKey('client_secret', $form);
        $this->assertSame('pinr_1', $token->refreshToken);
        $this->assertGreaterThan(time() + 59 * 86400, $token->refreshExpiresAt);
    }

    public function testRefreshRotatesTheRefreshToken(): void
    {
        $this->transport->queue(200, '{"access_token":"pina_2","refresh_token":"pinr_2","response_type":"refresh_token","expires_in":2592000,"refresh_token_expires_in":5184000,"refresh_token_expires_at":1830227664}');

        $token = $this->provider->refreshToken($this->app(), $this->account()->token);

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('refresh_token', $form['grant_type']);
        $this->assertSame('pinr_refresh', $form['refresh_token']);
        $this->assertSame('pinr_2', $token->refreshToken);
    }

    public function testRevocationRevokesBothTokens(): void
    {
        $this->transport->queue(200, 'null');
        $this->transport->queue(200, 'null');

        $this->provider->revokeToken($this->app(), new TokenSet('pina_x', 'pinr_x'));

        $this->assertSame('https://api.pinterest.com/v5/oauth/token/revoke', $this->transport->requests[0]['url']);
        $this->assertSame('token=pinr_x', $this->transport->requests[0]['data']);
        $this->assertSame('token=pina_x', $this->transport->requests[1]['data']);
    }

    public function testDiscovery(): void
    {
        $this->transport->queue(200, '{"account_type":"BUSINESS","id":"549755885175","username":"examplebiz","business_name":"Example Biz","follower_count":1200}');

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('pina'));

        $this->assertSame(self::USER, $accounts[0]->externalId);
        $this->assertSame('business', $accounts[0]->accountType);
        $this->assertSame('Example Biz', $accounts[0]->name);
        $this->assertSame('@examplebiz', $accounts[0]->handle);
    }

    public function testDailyAnalyticsStoreOnlyReadyDays(): void
    {
        $d1 = (new \DateTimeImmutable('-5 days', new \DateTimeZone('UTC')))->format('Y-m-d');
        $d2 = (new \DateTimeImmutable('-4 days', new \DateTimeZone('UTC')))->format('Y-m-d');
        $this->transport->queue(200, json_encode(['all' => [
            'daily_metrics' => [
                ['date' => $d1, 'data_status' => 'READY', 'metrics' => ['IMPRESSION' => 1500, 'ENGAGEMENT' => 80, 'PIN_CLICK' => 30, 'OUTBOUND_CLICK' => 12, 'SAVE' => 9, 'ENGAGEMENT_RATE' => 0.053]],
                ['date' => $d2, 'data_status' => 'PROCESSING', 'metrics' => ['IMPRESSION' => 10]],
            ],
            'summary_metrics' => ['IMPRESSION' => 1510],
        ]]));

        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings($d1, $d2));
        $map    = [];

        foreach ($values as $value) {
            $map[$value->key . '@' . $value->date] = $value->value;
        }

        $q = $this->query(0);
        $this->assertSame('IMPRESSION,ENGAGEMENT,PIN_CLICK,OUTBOUND_CLICK,SAVE,ENGAGEMENT_RATE', $q['metric_types']);
        $this->assertSame('ORGANIC', $q['content_type']);
        $this->assertSame(1500.0, $map['core.impressions@' . $d1]);
        $this->assertSame(12.0, $map['core.clicks@' . $d1]);
        $this->assertArrayNotHasKey('core.impressions@' . $d2, $map);
    }

    public function testRangesAreClampedToNinetyDaysBack(): void
    {
        $this->transport->respondWith(fn (): array => [200, '{"all":{"daily_metrics":[]}}']);
        $start = (new \DateTimeImmutable('-200 days'))->format('Y-m-d');
        $end   = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');

        $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings($start, $end));

        $earliest = (new \DateTimeImmutable('today', new \DateTimeZone('UTC')))->modify('-90 days')->format('Y-m-d');

        // Clamped to 90 days back, the remaining 90 days fit in one request.
        $this->assertCount(1, $this->transport->requests);
        $this->assertSame($earliest, $this->query(0)['start_date']);
        $this->assertSame($end, $this->query(0)['end_date']);
    }

    public function testPinsAndLifetimeMetrics(): void
    {
        $this->transport->queue(200, '{"items":[{"id":"813744226420795884","created_at":"2026-11-20T10:00:00","title":"A pin","description":"desc"}],"bookmark":"bm1"}');
        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame('250', $this->query(0)['page_size']);
        $this->assertSame('A pin', $page->items[0]->title);
        $this->assertSame('{"bookmark":"bm1"}', $page->nextCursor);

        $this->transport->queue(200, '{"id":"813744226420795884","pin_metrics":{"90d":{"pin_click":7,"impression":2,"clickthrough":3},"lifetime_metrics":{"pin_click":7,"impression":2,"clickthrough":3,"reaction":10,"comment":2}}}');
        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['813744226420795884']);

        $this->assertSame('true', $this->query(1)['pin_metrics']);
        $this->assertSame(['core.impressions' => 2.0, 'pinterest.pin_clicks' => 7.0, 'core.clicks' => 3.0, 'core.reactions' => 10.0, 'core.comments' => 2.0], $metrics[0]->values);
    }

    public function testSnapshotAndErrors(): void
    {
        $this->transport->queue(200, '{"id":"549755885175","follower_count":1200,"following_count":80,"monthly_views":45000,"pin_count":310}');
        $this->assertCount(4, $this->provider->fetchAccountSnapshot($this->app(), $this->account()));

        $this->transport->queue(401, '{"code":2,"message":"Authentication failed."}');

        try {
            $this->provider->validateConnection($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }

        $this->transport->queue(429, '{"code":8,"message":"Rate limit exceeded"}');

        try {
            $this->provider->fetchAccountSnapshot($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::QUOTA, $e->category);
        }
    }

    public function testAPostThePlatformRefusesDoesNotLoseTheOthers(): void
    {
        $this->transport->respondWith(static fn (string $method, string $url): array => str_contains($url, '/222')
            ? [404, '{"code":50,"message":"Pin not found."}']
            : [200, '{"pin_metrics":{"lifetime_metrics":{"reaction":2}}}']);

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['111', '222', '333']);

        $this->assertSame(['111', '333'], array_map(static fn ($m): string => $m->externalId, $metrics));
        $this->assertStringContainsString('posts whose figures cannot be read', implode("\n", $this->provider->takeNotices()));
        $this->assertSame([], $this->provider->takeNotices());
    }
}
