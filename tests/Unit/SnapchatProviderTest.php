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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Plugin\Smanlaytics\Snapchat\Provider\SnapchatProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of Snap's Marketing API documentation (invented values).
 */
final class SnapchatProviderTest extends TestCase
{
    private const AD_ACCOUNT = '8adc3db7-8148-4fbf-999c-8d2266369d74';

    private FakeTransport $transport;

    private SnapchatProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new SnapchatProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('snap-client', 'snap-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(string $timezone = 'America/Los_Angeles'): AccountContext
    {
        return new AccountContext(1, self::AD_ACCOUNT, 'ad_account', new TokenSet('snap-access', 'snap-refresh', time() + 3000), [], $timezone);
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
     * One DAY time series in the documented shape.
     *
     * @param   list<array{0: string, 1: string, 2: array<string, int>}>  $points
     */
    private function series(array $points, string $finalized): string
    {
        $timeseries = array_map(static fn (array $p): array => ['start_time' => $p[0], 'end_time' => $p[1], 'stats' => $p[2]], $points);

        return (string) json_encode([
            'request_status'   => 'SUCCESS',
            'request_id'       => 'r1',
            'timeseries_stats' => [[
                'sub_request_status' => 'SUCCESS',
                'timeseries_stat'    => [
                    'id'                      => self::AD_ACCOUNT,
                    'type'                    => 'AD_ACCOUNT',
                    'granularity'             => 'DAY',
                    'finalized_data_end_time' => $finalized,
                    'timeseries'              => $timeseries,
                ],
            ]],
        ]);
    }

    public function testAuthorizationUrl(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://accounts.snapchat.com/login/oauth2/authorize?', $url);
        $this->assertSame('snapchat-marketing-api', $query['scope']);
        $this->assertSame('code', $query['response_type']);
        $this->assertArrayNotHasKey('code_challenge', $query);
        $this->assertSame(Capabilities::ORIGIN_PAID, $this->provider->getCapabilities()->dataOrigin);
    }

    public function testCodeExchangeSendsCredentialsInTheForm(): void
    {
        $this->transport->queue(200, '{"access_token":"snap-a","token_type":"Bearer","expires_in":3600,"refresh_token":"snap-r","scope":"snapchat-marketing-api"}');

        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'unused');

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('https://accounts.snapchat.com/login/oauth2/access_token', $this->transport->requests[0]['url']);
        $this->assertSame('snap-client', $form['client_id']);
        $this->assertSame('snap-secret', $form['client_secret']);
        $this->assertArrayNotHasKey('code_verifier', $form);
        $this->assertSame('snap-r', $token->refreshToken);
    }

    public function testDiscoversAdAccountsAndSkipsTestAccounts(): void
    {
        $this->transport->queue(200, '{"request_status":"SUCCESS","organizations":[{"sub_request_status":"SUCCESS","organization":{"id":"org-1","name":"Example Co",'
            . '"ad_accounts":[{"id":"' . self::AD_ACCOUNT . '","name":"Example Ads","timezone":"America/Los_Angeles","currency":"USD","status":"ACTIVE"},'
            . '{"id":"test-acc","name":"Sandbox","timezone":"UTC","test":true}]}}]}');

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('snap-a'));

        $this->assertCount(1, $accounts);
        $this->assertSame(self::AD_ACCOUNT, $accounts[0]->externalId);
        $this->assertSame('ad_account', $accounts[0]->accountType);
        $this->assertSame('America/Los_Angeles', $accounts[0]->timezone);
        $this->assertSame('true', $this->query(0)['with_ad_accounts']);
    }

    public function testIdentityDoesNotKeepTheEmailAddress(): void
    {
        $this->transport->queue(200, '{"request_status":"SUCCESS","me":{"id":"u-1","display_name":"Ads Manager","email":"person@example.test","organization_id":"org-1"}}');

        $identity = $this->provider->getIdentity($this->app(), new TokenSet('snap-a'));

        $this->assertSame('u-1', $identity->externalUserId);
        $this->assertSame('Ads Manager', $identity->name);
    }

    public function testDailyStatsUseAccountDayBoundariesAndStoreOnlyFinalizedDays(): void
    {
        $this->transport->queue(200, $this->series([
            ['2026-12-01T00:00:00.000-08:00', '2026-12-02T00:00:00.000-08:00', ['impressions' => 1000, 'swipes' => 40, 'spend' => 12500000, 'video_views' => 300, 'screen_time_millis' => 90500]],
            ['2026-12-02T00:00:00.000-08:00', '2026-12-03T00:00:00.000-08:00', ['impressions' => 800]],
        ], '2026-12-02T00:00:00.000-08:00'));

        $values = $this->provider->fetchAccountMetrics(
            $this->app(),
            $this->account(),
            new DateRange(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-02'))
        );

        $q = $this->query(0);
        $this->assertSame('DAY', $q['granularity']);
        $this->assertSame('2026-12-01T00:00:00.000-08:00', $q['start_time']);
        $this->assertSame('2026-12-03T00:00:00.000-08:00', $q['end_time']);

        $byKey = [];

        foreach ($values as $value) {
            $this->assertSame('2026-12-01', $value->date);
            $this->assertSame(Capabilities::ORIGIN_PAID, $value->origin);
            $byKey[$value->key] = $value->value;
        }

        $this->assertSame(1000.0, $byKey['core.impressions']);
        $this->assertSame(12.5, $byKey['snapchat.spend']);
        $this->assertSame(90.5, $byKey['snapchat.screen_time_seconds']);
        $this->assertSame(300.0, $byKey['core.video_views']);
    }

    public function testLongRangesAreSplitIntoSevenDayWindowsAcrossDaylightSaving(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->transport->queue(200, $this->series([], '2026-01-01T00:00:00.000-08:00'));
        }

        $this->provider->fetchAccountMetrics(
            $this->app(),
            $this->account(),
            new DateRange(new \DateTimeImmutable('2026-03-01'), new \DateTimeImmutable('2026-03-15'))
        );

        $this->assertCount(3, $this->transport->requests);
        $this->assertSame('2026-03-08T00:00:00.000-08:00', $this->query(1)['start_time']);
        $this->assertSame('2026-03-15T00:00:00.000-07:00', $this->query(1)['end_time']);
        $this->assertSame('2026-03-16T00:00:00.000-07:00', $this->query(2)['end_time']);
    }

    public function testCampaignsArePagedWithNextLink(): void
    {
        $next = 'https://adsapi.snapchat.com/v1/adaccounts/' . self::AD_ACCOUNT . '/campaigns?cursor=abc&limit=200';
        $this->transport->queue(200, '{"request_status":"SUCCESS","paging":{"next_link":"' . $next . '"},"campaigns":[{"sub_request_status":"SUCCESS",'
            . '"campaign":{"id":"c-1","name":"Winter sale","status":"ACTIVE","start_time":"2026-11-20T08:00:00.000Z","created_at":"2026-11-19T10:00:00.000Z"}}]}');
        $this->transport->queue(200, '{"request_status":"SUCCESS","campaigns":[]}');

        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame('200', $this->query(0)['limit']);
        $this->assertSame('campaign', $page->items[0]->type);
        $this->assertSame('Winter sale', $page->items[0]->title);

        $last = $this->provider->fetchPosts($this->app(), $this->account(), $page->nextCursor);

        $this->assertSame($next, $this->transport->requests[1]['url']);
        $this->assertNull($last->nextCursor);
    }

    public function testForeignNextLinkIsIgnored(): void
    {
        $this->transport->queue(200, '{"request_status":"SUCCESS","paging":{"next_link":"https://evil.example/steal"},"campaigns":[]}');

        $this->assertNull($this->provider->fetchPosts($this->app(), $this->account(), null)->nextCursor);
    }

    public function testCampaignLifetimeStats(): void
    {
        $this->transport->queue(200, '{"request_status":"SUCCESS","lifetime_stats":[{"sub_request_status":"SUCCESS","lifetime_stat":{"id":"c-1","type":"CAMPAIGN",'
            . '"granularity":"LIFETIME","stats":{"impressions":50000,"swipes":900,"spend":250000000}}}]}');

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['c-1']);

        $this->assertSame('LIFETIME', $this->query(0)['granularity']);
        $this->assertSame(['core.impressions' => 50000.0, 'snapchat.swipes' => 900.0, 'snapchat.spend' => 250.0], $metrics[0]->values);
    }

    public function testErrorStatusInsideA200ResponseIsRaised(): void
    {
        $this->transport->queue(200, '{"request_status":"ERROR","request_id":"r","error_code":"E1008","display_message":"Ad account not found"}');

        try {
            $this->provider->fetchPostMetrics($this->app(), $this->account(), ['c-1']);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame('E1008', $e->providerErrorCode);
        }
    }

    public function testExpiredTokenIsAnAuthError(): void
    {
        $this->transport->queue(401, '{"request_status":"ERROR","error_code":"E3003","display_message":"Unauthorized"}');

        try {
            $this->provider->fetchPosts($this->app(), $this->account(), null);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }
    }
}
