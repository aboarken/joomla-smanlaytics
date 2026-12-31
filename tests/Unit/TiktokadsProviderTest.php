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
use Smanlaytics\Plugin\Smanlaytics\Tiktokads\Provider\TiktokadsProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of the TikTok API for Business v1.3 documentation (invented values).
 */
final class TiktokadsProviderTest extends TestCase
{
    private FakeTransport $transport;

    private TiktokadsProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new TiktokadsProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    /**
     * @param   array<string, mixed>  $settings
     */
    private function app(array $settings = []): AppCredentials
    {
        return new AppCredentials('ads-client', 'ads-secret', 'https://site.test/administrator/index.php?task=oauth.callback', $settings);
    }

    /**
     * @param   array<string, mixed>  $params
     */
    private function account(string $id = '7000000000000000001', string $timezone = 'UTC', array $params = []): AccountContext
    {
        return new AccountContext(1, $id, 'ad_account', new TokenSet('ads-access', 'ads-refresh', time() + 3000), $params, $timezone);
    }

    private function range(string $from, string $to): DateRange
    {
        return new DateRange(new \DateTimeImmutable($from), new \DateTimeImmutable($to));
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
     * @param   list<object>  $values
     *
     * @return  array<string, array<string, float>>  Date => metric key => value.
     */
    private function byDay(array $values): array
    {
        $days = [];

        foreach ($values as $v) {
            $this->assertSame('paid', $v->origin);
            $days[$v->date][$v->key] = $v->value;
        }

        return $days;
    }

    private function category(callable $call): string
    {
        try {
            $call();
        } catch (ApiException $e) {
            return $e->category;
        }

        $this->fail('Expected an ApiException.');
    }

    public function testTheAuthorizationUrlFromTheAppGetsOurState(): void
    {
        $url = $this->provider->getAuthorizationUrl(
            $this->app(['authorization_url' => 'https://business-api.tiktok.com/portal/auth?app_id=1&state=your_custom_params&redirect_uri=https%3A%2F%2Fsite.test']),
            'STATE',
            'C'
        );
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame(['app_id' => '1', 'state' => 'STATE', 'redirect_uri' => 'https://site.test'], $query);
    }

    public function testOtherAddressesAreRefused(): void
    {
        foreach (['', 'http://business-api.tiktok.com/x', 'https://eviltiktok.com/', 'https://tiktok.com.evil.test/', 'https://a@business-api.tiktok.com/',
            'https://evil.test\\.tiktok.com/x', 'https://evil.test;.tiktok.com/', "https://evil.test\t.tiktok.com/", 'https://evil.test%2f.tiktok.com/',
            'https://business-api.tiktok.com:8443/', 'https://evil.test\\@business-api.tiktok.com/'] as $url) {
            $this->assertSame(ApiException::PERMANENT, $this->category(
                fn () => $this->provider->getAuthorizationUrl($this->app(['authorization_url' => $url]), 'S', 'C')
            ), $url);
        }
    }

    public function testTokenExchange(): void
    {
        $this->transport->queue(200, '{"message":"OK","code":0,"data":{"access_token":"tt-token","scope":[4],"advertiser_ids":["1"]},"request_id":"r"}');
        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'unused');

        $this->assertSame(['app_id' => 'ads-client', 'secret' => 'ads-secret', 'auth_code' => 'CODE'], json_decode((string) $this->transport->requests[0]['data'], true));
        $this->assertSame('tt-token', $token->accessToken);
        $this->assertNull($token->expiresAt);
        $this->assertSame([], $token->scopes);
    }

    public function testDiscoveryAndDailyMetrics(): void
    {
        $this->transport->queue(200, '{"code":0,"data":{"list":[{"advertiser_id":"7000000000000000001","advertiser_name":"A"}]}}');
        $this->transport->queue(200, '{"code":0,"data":{"list":[{"status":"STATUS_ENABLE","currency":"USD","timezone":"Etc/GMT+8",'
            . '"advertiser_id":"7000000000000000001","name":"Shop","display_timezone":"America/Los_Angeles"}]}}');
        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('tt-token'));

        $this->assertSame(['Shop', 'USD', 'America/Los_Angeles', 'tiktok'], [
            $accounts[0]->name, $accounts[0]->currency, $accounts[0]->timezone, $accounts[0]->network,
        ]);
        $this->assertSame('tt-token', $this->transport->requests[0]['headers']['Access-Token']);

        $this->transport->queue(200, '{"code":0,"data":{"list":[{"dimensions":{"advertiser_id":"1","stat_time_day":"2026-12-03 00:00:00"},'
            . '"metrics":{"spend":"12.34","impressions":"100","clicks":"5","conversion":"-"}}],"page_info":{"page":1,"total_page":1}}}');
        $days = $this->byDay($this->provider->fetchAccountMetrics($this->app(), $this->account(), $this->range('2026-12-03', '2026-12-03')));

        $this->assertEquals(['ads.spend' => 12.34, 'core.impressions' => 100, 'core.clicks' => 5], $days['2026-12-03']);
    }

    public function testErrorCodesCountEvenWithHttp200(): void
    {
        foreach (['40105' => ApiException::AUTH, '40001' => ApiException::PERMISSION, '40100' => ApiException::QUOTA, '50000' => ApiException::TEMPORARY] as $code => $category) {
            $this->transport->queue(200, '{"code":' . $code . ',"message":"failed","data":{}}');
            $this->assertSame($category, $this->category(fn () => $this->provider->validateConnection($this->app(), $this->account())), (string) $code);
        }
    }

    public function testLifetimeTotalsAreRequestedForAtMost30Campaigns(): void
    {
        $this->transport->respondWith(static fn (): array => [200, '{"code":0,"data":{"list":[],"page_info":{"page":1,"total_page":1}}}']);
        $this->provider->fetchPostMetrics($this->app(), $this->account(), array_map('strval', range(1, 31)));

        $this->assertCount(2, $this->transport->requests);
        $this->assertSame('true', $this->query(0)['query_lifetime']);
        $this->assertSame('["31"]', json_decode($this->query(1)['filtering'], true)[0]['filter_value']);
    }
}
