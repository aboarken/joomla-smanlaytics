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
use Smanlaytics\Plugin\Smanlaytics\Metaads\Provider\MetaadsProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of the Meta Marketing API v27.0 documentation (invented values).
 */
final class MetaadsProviderTest extends TestCase
{
    private FakeTransport $transport;

    private MetaadsProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new MetaadsProvider();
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
    private function account(string $id = 'act_123:instagram', string $timezone = 'UTC', array $params = []): AccountContext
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

    public function testAnAdAccountIsOfferedOncePerPlatform(): void
    {
        $this->transport->queue(200, '{"data":[{"id":"act_123","account_id":"123","name":"Shop","currency":"EUR","timezone_name":"Europe/Amsterdam",'
            . '"account_status":1},{"id":"act_9","name":"Closed","account_status":101}],"paging":{"cursors":{"after":"X"}}}');

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('t'));

        $this->assertSame(['act_123:facebook', 'act_123:instagram', 'act_123:threads'], array_map(static fn ($a) => $a->externalId, $accounts));
        $this->assertSame(['facebook', 'instagram', 'threads'], array_map(static fn ($a) => $a->network, $accounts));
        $this->assertSame(['Shop (Instagram)', 'EUR', 'Europe/Amsterdam'], [$accounts[1]->name, $accounts[1]->currency, $accounts[1]->timezone]);
        $this->assertCount(1, $this->transport->requests, 'A page without "next" is the last one.');
    }

    public function testDailyMetricsKeepOnlyTheAccountsPlatform(): void
    {
        $this->transport->queue(200, (string) json_encode([
            'data'   => [
                ['impressions' => '900', 'spend' => '50.00', 'publisher_platform' => 'facebook', 'date_start' => '2026-12-01', 'date_stop' => '2026-12-01'],
                ['impressions' => '33', 'clicks' => '4', 'spend' => '5339.5', 'publisher_platform' => 'instagram', 'date_start' => '2026-12-01',
                    'date_stop' => '2026-12-01', 'actions' => [['action_type' => 'video_view', 'value' => '12'], ['action_type' => 'link_click', 'value' => '3']]],
            ],
            'paging' => ['cursors' => ['after' => 'NEXT'], 'next' => 'https://graph.facebook.com/next'],
        ]));
        $this->transport->queue(200, '{"data":[{"impressions":"7","publisher_platform":"instagram","date_start":"2026-12-02"}]}');

        $days = $this->byDay($this->provider->fetchAccountMetrics($this->app(), $this->account(), $this->range('2026-12-01', '2026-12-02')));

        $this->assertEquals(['core.impressions' => 33, 'core.clicks' => 4, 'ads.spend' => 5339.5, 'core.video_views' => 12], $days['2026-12-01']);
        $this->assertEquals(['core.impressions' => 7], $days['2026-12-02'], 'Figures Meta leaves out stay missing.');
        $this->assertSame('{"since":"2026-12-01","until":"2026-12-02"}', $this->query(0)['time_range']);
        $this->assertSame('publisher_platform', $this->query(0)['breakdowns']);
        $this->assertSame('NEXT', $this->query(1)['after']);
    }

    public function testCampaignTotalsAreReadPerPlatform(): void
    {
        $this->transport->queue(200, '{"data":[{"campaign_id":"5","spend":"10","publisher_platform":"facebook"},'
            . '{"campaign_id":"5","spend":"2.5","publisher_platform":"instagram"}]}');

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['5']);

        $this->assertCount(1, $metrics);
        $this->assertSame(['ads.spend' => 2.5], $metrics[0]->values);
        $this->assertSame('[{"field":"campaign.id","operator":"IN","value":["5"]}]', $this->query(0)['filtering']);
    }

    public function testErrorsAreClassifiedByMetasCodes(): void
    {
        $cases = [
            '{"error":{"message":"Session expired","code":190,"error_subcode":463}}'    => ApiException::AUTH,
            '{"error":{"message":"Too many calls","code":80000}}'                       => ApiException::QUOTA,
            '{"error":{"message":"Permission Error","code":100,"error_subcode":3191001}}' => ApiException::PERMISSION,
            '{"error":{"message":"No access","code":200}}'                              => ApiException::PERMISSION,
            '{"error":{"message":"Bad field","code":100}}'                              => ApiException::PERMANENT,
            '{"error":{"message":"Service unavailable","code":2}}'                      => ApiException::TEMPORARY,
        ];

        foreach ($cases as $body => $expected) {
            $this->transport->queue(400, $body);
            $this->assertSame($expected, $this->category(fn () => $this->provider->validateConnection($this->app(), $this->account())), $body);
        }
    }

    public function testRevokeRemovesOnlyTheAdsPermission(): void
    {
        $this->transport->queue(200, '{"success":true}');
        $this->provider->revokeToken($this->app(), new TokenSet('t'));

        $this->assertStringContainsString('/me/permissions/ads_read?', $this->transport->requests[0]['url']);
    }
}
