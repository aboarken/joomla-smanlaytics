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
use Smanlaytics\Plugin\Smanlaytics\Pinterestads\Provider\PinterestadsProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of the Pinterest API v5 description (invented values).
 */
final class PinterestadsProviderTest extends TestCase
{
    private FakeTransport $transport;

    private PinterestadsProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new PinterestadsProvider();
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
    private function account(string $id = '549755885175', string $timezone = 'UTC', array $params = []): AccountContext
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

    public function testDiscoveryFollowsBookmarks(): void
    {
        $this->transport->queue(200, '{"items":[{"id":"549755885175","name":"Shop","currency":"GBP"}],"bookmark":"B1"}');
        $this->transport->queue(200, '{"items":[{"id":"549755885176","name":"Shop 2","currency":"USD"}],"bookmark":null}');

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('t'));

        $this->assertCount(2, $accounts);
        $this->assertSame(['GBP', 'pinterest', ['campaign_days' => 90]], [$accounts[0]->currency, $accounts[0]->network, $accounts[0]->params]);
        $this->assertSame('B1', $this->query(1)['bookmark']);
    }

    public function testDailyMetricsAreLimitedTo90DaysAndConverted(): void
    {
        $day = gmdate('Y-m-d', strtotime('-2 days'));
        $this->transport->queue(200, (string) json_encode([
            ['AD_ACCOUNT_ID' => '1', 'DATE' => $day, 'SPEND_IN_MICRO_DOLLAR' => 224113022, 'IMPRESSION_1' => 10],
            ['AD_ACCOUNT_ID' => '1', 'DATE' => gmdate('Y-m-d'), 'IMPRESSION_1' => 99],
        ]));

        $days = $this->byDay($this->provider->fetchAccountMetrics($this->app(), $this->account(), $this->range('-200 days', $day)));

        $this->assertEquals([$day => ['core.impressions' => 10, 'ads.spend' => 224.113022]], $days);
        $this->assertSame(gmdate('Y-m-d', strtotime('-89 days')), $this->query(0)['start_date']);
    }

    public function testACampaignWithoutRecentActivityGetsZeros(): void
    {
        $this->transport->queue(200, '[{"CAMPAIGN_ID":"11","IMPRESSION_1":5}]');
        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['11', '12']);

        $this->assertSame(5.0, $metrics[0]->values['core.impressions']);
        $this->assertSame(0.0, $metrics[0]->values['ads.spend']);
        $this->assertSame(['12', 0.0], [$metrics[1]->externalId, $metrics[1]->values['core.impressions']]);
    }

    public function testUnauthorizedIsAnAuthorizationFailure(): void
    {
        $this->transport->queue(401, '{"code":2,"message":"Authentication failed."}');
        $this->assertSame(ApiException::AUTH, $this->category(fn () => $this->provider->validateConnection($this->app(), $this->account())));
    }
}
