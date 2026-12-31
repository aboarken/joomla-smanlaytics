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
use Smanlaytics\Plugin\Smanlaytics\Googleads\Provider\GoogleadsProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of the Google Ads API v26 documentation (invented values).
 */
final class GoogleadsProviderTest extends TestCase
{
    private FakeTransport $transport;

    private GoogleadsProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new GoogleadsProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('g-client', 'g-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        $token = new TokenSet('g-access', 'g-refresh', time() + 3000);

        return new AccountContext(1, '2222222222', 'ad_account', $token, ['login_customer_id' => '1111111111'], 'Europe/Amsterdam');
    }

    private function gaql(int $request): string
    {
        return (string) json_decode((string) $this->transport->requests[$request]['data'], true)['query'];
    }

    /**
     * @return  array<string, mixed>
     */
    private static function customer(string $id, string $name, bool $manager = false, string $status = 'ENABLED', bool $test = false): array
    {
        return [
            'id' => $id, 'descriptiveName' => $name, 'currencyCode' => 'EUR', 'timeZone' => 'Europe/Amsterdam',
            'manager' => $manager, 'testAccount' => $test, 'status' => $status,
        ];
    }

    public function testAuthorizationUrlAsksForOfflineAccess(): void
    {
        parse_str((string) parse_url($this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE'), PHP_URL_QUERY), $query);

        $this->assertSame('openid https://www.googleapis.com/auth/adwords', $query['scope']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    public function testDiscoveryCoversDirectAndManagedAccounts(): void
    {
        $closed = '{"error":{"code":403,"status":"PERMISSION_DENIED","message":"The caller does not have permission","details":[{"errors":'
            . '[{"errorCode":{"authorizationError":"CUSTOMER_NOT_ENABLED"},"message":"The customer account can\'t be accessed."}]}]}}';
        $this->transport->queue(200, '{"resourceNames":["customers/1111111111","customers/3333333333","customers/4444444444"]}');
        $this->transport->queue(200, (string) json_encode(['results' => [['customer' => self::customer('1111111111', 'Agency', true)]]]));
        $this->transport->queue(200, (string) json_encode(['results' => [
            ['customerClient' => self::customer('2222222222', 'Client')],
            ['customerClient' => self::customer('3333333333', 'Direct via manager')],
            ['customerClient' => self::customer('5555555555', 'Test', false, 'ENABLED', true)],
        ]]));
        $this->transport->queue(200, (string) json_encode(['results' => [['customer' => self::customer('3333333333', 'Direct')]]]));
        $this->transport->queue(403, $closed);

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('g-access'));

        // The direct entry wins over the one found through the manager; the closed and test accounts are left out.
        $this->assertSame(['3333333333' => '3333333333', '2222222222' => '1111111111'], array_combine(
            array_map(static fn ($a) => $a->externalId, $accounts),
            array_map(static fn ($a) => $a->params['login_customer_id'], $accounts)
        ));
        $this->assertSame(['youtube', 'EUR', 'Europe/Amsterdam', '222-222-2222'], [
            $accounts[1]->network, $accounts[1]->currency, $accounts[1]->timezone, $accounts[1]->handle,
        ]);
        $this->assertSame('1111111111', $this->transport->requests[2]['headers']['login-customer-id']);
    }

    public function testDiscoveryReportsWhyNothingIsAccessible(): void
    {
        $this->transport->queue(200, '{"resourceNames":["customers/1111111111"]}');
        $this->transport->queue(403, '{"error":{"code":403,"status":"PERMISSION_DENIED","message":"denied","details":[{"errors":'
            . '[{"errorCode":{"authorizationError":"CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION"},"message":"Only test accounts."}]}]}}');

        try {
            $this->provider->discoverAccounts($this->app(), new TokenSet('g-access'));
            $this->fail('Expected an exception.');
        } catch (ApiException $e) {
            $this->assertSame('CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION', $e->providerErrorCode);
            $this->assertSame(ApiException::PERMISSION, $e->category);
        }
    }

    public function testDailyMetricsAreYoutubeOnlyConvertedAndZeroFilled(): void
    {
        $this->transport->queue(200, (string) json_encode(['results' => [[
            'segments' => ['date' => '2026-12-02', 'adNetworkType' => 'YOUTUBE'],
            'metrics'  => ['impressions' => '10922', 'clicks' => '31', 'costMicros' => '12340000', 'videoTrueviewViews' => '900',
                'conversions' => 2.5, 'conversionsValue' => 99.5],
        ]]]));

        $values = $this->provider->fetchAccountMetrics(
            $this->app(),
            $this->account(),
            new DateRange(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-02'))
        );
        $byDay = [];

        foreach ($values as $v) {
            $byDay[$v->date][$v->key] = $v->value;
            $this->assertSame('paid', $v->origin);
        }

        $this->assertSame(0.0, $byDay['2026-12-01']['ads.spend']);
        $this->assertEquals(
            ['core.impressions' => 10922, 'core.clicks' => 31, 'core.video_views' => 900, 'ads.spend' => 12.34, 'ads.conversions' => 2.5, 'ads.conversion_value' => 99.5],
            $byDay['2026-12-02']
        );
        $this->assertStringContainsString("segments.ad_network_type = 'YOUTUBE'", $this->gaql(0));
        $this->assertSame('https://googleads.googleapis.com/v26/customers/2222222222/googleAds:search', $this->transport->requests[0]['url']);
        $this->assertSame('1111111111', $this->transport->requests[0]['headers']['login-customer-id']);
    }

    public function testDailyFiguresAreReadToTheLastPage(): void
    {
        $row = static fn (string $day): array => ['segments' => ['date' => $day], 'metrics' => ['impressions' => '5']];
        $this->transport->queue(200, (string) json_encode(['results' => [$row('2026-12-01')], 'nextPageToken' => 'P2']));
        $this->transport->queue(200, (string) json_encode(['results' => [$row('2026-12-02')]]));
        $values = $this->provider->fetchAccountMetrics(
            $this->app(),
            $this->account(),
            new DateRange(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-02'))
        );
        $impressions = array_values(array_filter($values, static fn ($v) => $v->key === 'core.impressions'));

        $this->assertSame([5.0, 5.0], array_map(static fn ($v) => (float) $v->value, $impressions));
        $this->assertStringContainsString('P2', (string) $this->transport->requests[1]['data']);
    }

    public function testLongRangesAreSplitWithoutGapsOrOverlap(): void
    {
        $this->transport->respondWith(static fn (): array => [200, '{"results":[]}']);
        $values = $this->provider->fetchAccountMetrics(
            $this->app(),
            $this->account(),
            new DateRange(new \DateTimeImmutable('2026-10-01'), new \DateTimeImmutable('2026-11-30'))
        );

        $this->assertCount(3, $this->transport->requests);
        $this->assertStringContainsString("BETWEEN '2026-10-01' AND '2026-10-30'", $this->gaql(0));
        $this->assertStringContainsString("BETWEEN '2026-10-31' AND '2026-11-29'", $this->gaql(1));
        $this->assertStringContainsString("BETWEEN '2026-11-30' AND '2026-11-30'", $this->gaql(2));
        $this->assertCount(61, array_unique(array_map(static fn ($v) => $v->date, $values)));
    }

    public function testCampaignsAndTheirTotals(): void
    {
        $this->transport->queue(200, '{"results":[{"campaign":{"id":"77","name":"Launch","startDateTime":"2026-03-01 00:00:00"}}],"nextPageToken":"NEXT"}');
        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame('NEXT', $page->nextCursor);
        $this->assertSame('campaign', $page->items[0]->type);
        $this->assertSame('2026-03-01T00:00:00+01:00', $page->items[0]->publishedAt?->format('c'));

        $this->transport->queue(200, '{"results":[{"campaign":{"id":"77"},"metrics":{"impressions":"5","costMicros":"2500000"}}]}');
        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['77', "1) OR (1"]);

        // Fields missing from a returned row are left out, not stored as 0.
        $this->assertSame(['core.impressions' => 5.0, 'ads.spend' => 2.5], $metrics[0]->values);
        $this->assertStringEndsWith('campaign.id IN (77)', $this->gaql(1));
    }

    public function testInvalidTokenIsAnAuthorizationFailure(): void
    {
        $this->transport->queue(401, '{"error":{"code":401,"message":"Request had invalid authentication credentials.","status":"UNAUTHENTICATED"}}');

        try {
            $this->provider->validateConnection($this->app(), $this->account());
            $this->fail('Expected an exception.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }
    }
}
