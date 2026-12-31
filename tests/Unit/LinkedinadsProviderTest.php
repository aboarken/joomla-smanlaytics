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
use Smanlaytics\Plugin\Smanlaytics\Linkedinads\Provider\LinkedinadsProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of the LinkedIn Advertising API documentation (version 202611) (invented values).
 */
final class LinkedinadsProviderTest extends TestCase
{
    private FakeTransport $transport;

    private LinkedinadsProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new LinkedinadsProvider();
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
    private function account(string $id = '507404993', string $timezone = 'UTC', array $params = []): AccountContext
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

    public function testDiscoverySkipsTestAndRemovedAccounts(): void
    {
        $this->transport->queue(200, '{"elements":[{"test":false,"currency":"USD","id":507404993,"name":"Dunder Mifflin Account","status":"ACTIVE"},'
            . '{"test":true,"id":1,"status":"ACTIVE"}],"metadata":{"nextPageToken":"DgGerr1"}}');
        $this->transport->queue(200, '{"elements":[{"test":false,"id":2,"status":"REMOVED"}],"metadata":{}}');

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('t'));

        $this->assertCount(1, $accounts);
        $this->assertSame(['507404993', 'USD', 'linkedin', 'UTC'], [
            $accounts[0]->externalId, $accounts[0]->currency, $accounts[0]->network, $accounts[0]->timezone,
        ]);
        $this->assertStringEndsWith('&pageToken=DgGerr1', $this->transport->requests[1]['url']);
        $this->assertSame('202611', $this->transport->requests[0]['headers']['Linkedin-Version']);
    }

    public function testDailyMetrics(): void
    {
        $this->transport->queue(200, '{"elements":[{"pivotValues":["urn:li:sponsoredAccount:507404993"],"dateRange":{"start":{"month":5,"year":2026,"day":8},'
            . '"end":{"month":5,"year":2026,"day":8}},"costInLocalCurrency":"19.91833","impressions":6,"clicks":1,"externalWebsiteConversions":0}]}');

        $yesterday = new \DateTimeImmutable('yesterday');
        $days      = $this->byDay($this->provider->fetchAccountMetrics($this->app(), $this->account(), new DateRange($yesterday, $yesterday)));

        $this->assertEquals(['core.impressions' => 6, 'core.clicks' => 1, 'ads.spend' => 19.91833, 'ads.conversions' => 0], $days['2026-05-08']);
        // Rest.li syntax stays unencoded, the URN is encoded.
        $this->assertStringContainsString('&dateRange=(start:(year:' . $yesterday->format('Y,\m\o\n\t\h:n,\d\a\y:j') . ')', $this->transport->requests[0]['url']);
        $this->assertStringContainsString('&accounts=List(urn%3Ali%3AsponsoredAccount%3A507404993)&', $this->transport->requests[0]['url']);
    }

    public function testDataOlderThanAYearIsNotRequested(): void
    {
        $this->assertSame([], $this->provider->fetchAccountMetrics($this->app(), $this->account(), $this->range('2020-01-01', '2020-02-01')));
        $this->assertSame([], $this->transport->requests);
        $this->assertSame(365, $this->provider->getCapabilities()->maxStorageDays);
    }

    public function testCampaignsAndTotalsStayBelowTheUrlLimit(): void
    {
        $this->transport->queue(200, '{"elements":[{"id":145282384,"name":"Campaign B","test":false,"runSchedule":{"start":1767225600000}}],"metadata":{}}');
        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);
        $this->assertSame('2026-01-01', $page->items[0]->publishedAt?->format('Y-m-d'));
        $this->assertNull($page->nextCursor);

        $this->transport->queue(200, '{"elements":[{"clicks":177,"impressions":54494,"pivotValues":["urn:li:sponsoredCampaign:100000001"]}]}');
        $this->transport->queue(200, '{"elements":[]}');
        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), array_map('strval', range(100000001, 100000100)));

        $this->assertEquals(['core.clicks' => 177, 'core.impressions' => 54494], $metrics[0]->values);
        $this->assertCount(3, $this->transport->requests);
        $this->assertLessThan(4096, \strlen((string) parse_url($this->transport->requests[1]['url'], PHP_URL_QUERY)));
    }
}
