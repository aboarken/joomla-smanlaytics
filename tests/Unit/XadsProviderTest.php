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
use Smanlaytics\Plugin\Smanlaytics\Xads\Provider\XadsProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of the X Ads API v12 documentation (invented values).
 */
final class XadsProviderTest extends TestCase
{
    private FakeTransport $transport;

    private XadsProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new XadsProvider();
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
    private function account(string $id = '18ce54d4x5t', string $timezone = 'UTC', array $params = []): AccountContext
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

    /**
     * @param   array<string, list<int>|null>  $metrics
     */
    private static function stats(string $id, array $metrics): string
    {
        return (string) json_encode(['data_type' => 'stats', 'data' => [['id' => $id, 'id_data' => [['segment' => null, 'metrics' => $metrics]]]]]);
    }

    public function testSignInUsesOneAccountListRequest(): void
    {
        $this->transport->queue(200, '{"next_cursor":null,"data":[{"name":"API McTestface","timezone":"America/Los_Angeles","id":"18ce54d4x5t","deleted":false}]}');
        $this->transport->queue(200, '{"data":{"user_id":"2417045708","permissions":["ACCOUNT_ADMIN"]}}');
        $this->transport->queue(200, '{"next_cursor":null,"data":[{"id":"lygyi","currency":"USD"},{"id":"lygyj","currency":"USD"}]}');

        $token    = new TokenSet('t');
        $identity = $this->provider->getIdentity($this->app(), $token);
        $accounts = $this->provider->discoverAccounts($this->app(), $token);

        $this->assertSame('2417045708', $identity->externalUserId);
        $this->assertSame(['USD', 'x', 'America/Los_Angeles'], [$accounts[0]->currency, $accounts[0]->network, $accounts[0]->timezone]);
        $this->assertSame(['campaign_days' => 28, 'mixed_currencies' => false], $accounts[0]->params);
        $this->assertCount(3, $this->transport->requests);
    }

    public function testAnEndlessAccountListStops(): void
    {
        $this->transport->respondWith(static fn (): array => [200, '{"next_cursor":"same","data":[{"id":"a1","name":"A"}]}']);
        $this->provider->discoverAccounts($this->app(), new TokenSet('t'));

        $this->assertLessThan(10, \count($this->transport->requests));
    }

    public function testActiveCampaignsAreReadOnceForAllCampaignTotals(): void
    {
        $day = gmdate('Y-m-d', time() - 3 * 86400);
        $this->transport->respondWith(static fn (string $method, string $url): array => [200, match (true) {
            str_contains($url, 'active_entities') => '{"data":[{"entity_id":"c1","activity_start_time":"' . $day . 'T10:00:00Z",'
                . '"activity_end_time":"' . $day . 'T12:00:00Z","placements":["ALL_ON_TWITTER"]}]}',
            default => self::stats('c1', ['impressions' => [5]]),
        }]);
        $first = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['c1']);
        $this->provider->fetchPostMetrics($this->app(), $this->account(), ['c2']);

        $this->assertSame(20.0, $first[0]->values['core.impressions']);
        $this->assertCount(1, array_filter($this->transport->requests, static fn (array $r): bool => str_contains($r['url'], 'active_entities')));
        $this->assertSame(7, $this->provider->getCapabilities()->maxRangeDays);
    }

    public function testMixedCurrenciesLeaveSpendOut(): void
    {
        $this->transport->respondWith(static fn (string $method, string $url): array => [200, match (true) {
            str_contains($url, 'active_entities') => '{"data":[{"entity_id":"c1","activity_start_time":"2026-12-01T10:00:00Z",'
                . '"activity_end_time":"2026-12-01T12:00:00Z","placements":["ALL_ON_TWITTER"]}]}',
            default => self::stats('c1', ['impressions' => [5], 'billed_charge_local_micro' => [1000000]]),
        }]);

        $values = $this->provider->fetchAccountMetrics(
            $this->app(),
            $this->account('18ce54d4x5t', 'UTC', ['mixed_currencies' => true]),
            $this->range('2026-12-01', '2026-12-01')
        );

        $this->assertSame(['2026-12-01' => ['core.impressions' => 5.0]], $this->byDay($values));
    }

    public function testDailyFiguresAreAddedUpOverActiveCampaignsAndPlacements(): void
    {
        $active = '{"data":[{"entity_id":"c1","activity_start_time":"2026-12-01T10:00:00Z","activity_end_time":"2026-12-09T12:00:00Z",'
            . '"placements":["ALL_ON_TWITTER","SPOTLIGHT","PUBLISHER_NETWORK"]},'
            . '{"entity_id":"later","activity_start_time":"2026-12-15T10:00:00Z","activity_end_time":"2026-12-15T12:00:00Z","placements":["ALL_ON_TWITTER"]}]}';
        $this->transport->respondWith(static fn (string $method, string $url): array => [200, match (true) {
            str_contains($url, 'active_entities') => $active,
            str_contains($url, 'start_time=2026-12-01') => self::stats('c1', ['impressions' => [1, 2, 0, 0, 0, 0, 7], 'url_clicks' => null, 'billed_charge_local_micro' => [2500000]]),
            default => self::stats('c1', ['impressions' => [10, 20], 'likes' => [3, 3]]),
        }]);

        $days  = $this->byDay($this->provider->fetchAccountMetrics($this->app(), $this->account(), $this->range('2026-12-01', '2026-12-09')));
        $stats = array_values(array_filter($this->transport->requests, static fn (array $r): bool => !str_contains($r['url'], 'active_entities')));

        // Two placements, two windows (7 + 2 days); the campaign active only later is not asked for.
        $this->assertCount(4, $stats);
        $this->assertStringNotContainsString('later', implode(' ', array_column($stats, 'url')));
        $this->assertEquals(['core.impressions' => 2, 'ads.spend' => 5], $days['2026-12-01']);
        $this->assertEquals(['core.impressions' => 14], $days['2026-12-07']);
        $this->assertEquals(['core.impressions' => 40], $days['2026-12-09']);
        $this->assertSame('2026-12-08T00:00:00Z', $this->queryOf($stats[0]['url'])['end_time']);
    }

    /**
     * @return  array<string, string>
     */
    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    public function testDaysStartAtMidnightInTheAccountsTimeZone(): void
    {
        $this->transport->respondWith(static fn (string $method, string $url): array => [200, str_contains($url, 'active_entities')
            ? '{"data":[{"entity_id":"c1","activity_start_time":"2026-12-01T10:00:00Z","activity_end_time":"2026-12-02T01:00:00Z","placements":["TREND"]}]}'
            : self::stats('c1', ['impressions' => [4]])]);

        $days = $this->byDay($this->provider->fetchAccountMetrics($this->app(), $this->account('18ce54d4x5t', 'Asia/Tokyo'), $this->range('2026-12-01', '2026-12-01')));

        $this->assertSame(['2026-12-01' => ['core.impressions' => 4.0]], $days);
        $this->assertSame('2026-11-30T15:00:00Z', $this->query(\count($this->transport->requests) - 1)['start_time']);
    }

    public function testCampaignsWithoutRecentActivityGetZeros(): void
    {
        $this->transport->respondWith(static fn (): array => [200, '{"data":[]}']);
        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['c1']);

        $this->assertSame(0.0, $metrics[0]->values['ads.spend']);
    }
}
