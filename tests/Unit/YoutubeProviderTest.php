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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Plugin\Smanlaytics\Youtube\Provider\YoutubeProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Uses constructed responses in the documented format (tests/fixtures/youtube).
 */
final class YoutubeProviderTest extends TestCase
{
    private const CHANNEL = 'UCtestChannel000000000001';

    private FakeTransport $transport;

    private YoutubeProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new YoutubeProvider();
        // The real ApiClient enforces HTTPS and the provider's host allow list on every request below.
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/youtube/' . $name . '.json');
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('client.apps.googleusercontent.com', 'GOCSPX-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::CHANNEL, 'channel', new TokenSet('ya29.token', 'refresh', time() + 3600));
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
     * @param   list<MetricValue>  $values
     *
     * @return  array<string, float>
     */
    private function byKeyAndDate(array $values): array
    {
        $map = [];

        foreach ($values as $value) {
            $map[$value->key . '@' . $value->date] = $value->value;
        }

        return $map;
    }

    public function testAuthorizationUrlRequestsOfflineAccessAndReadOnlyScopes(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        $this->assertSame('openid https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/yt-analytics.readonly', $query['scope']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame('consent', $query['prompt']);
        $this->assertSame('STATE', $query['state']);
        // PKCE is not documented for Google's web-server flow and is therefore not sent.
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    public function testCodeExchangeSendsClientSecretAndNoVerifier(): void
    {
        $this->transport->queue(200, '{"access_token":"ya29.a","refresh_token":"1//r","expires_in":3599,"scope":"openid https://www.googleapis.com/auth/youtube.readonly","token_type":"Bearer"}');

        $token = $this->provider->exchangeCode($this->app(), '4/code', 'unused');

        $this->assertSame('https://oauth2.googleapis.com/token', $this->transport->requests[0]['url']);
        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('GOCSPX-secret', $form['client_secret']);
        $this->assertArrayNotHasKey('code_verifier', $form);
        $this->assertSame('1//r', $token->refreshToken);
    }

    public function testIdentityUsesStableSubAndChannelTitle(): void
    {
        $this->transport->queue(200, $this->fixture('userinfo'));
        $this->transport->queue(200, $this->fixture('channels'));

        $identity = $this->provider->getIdentity($this->app(), $this->account()->token);

        $this->assertSame('110169484474386276334', $identity->externalUserId);
        $this->assertSame('Example Channel', $identity->name);
        $this->assertSame('https://openidconnect.googleapis.com/v1/userinfo', $this->transport->requests[0]['url']);
        $this->assertSame('Bearer ya29.token', $this->transport->requests[0]['headers']['Authorization']);
    }

    public function testDiscoverAccountsReturnsOwnedChannels(): void
    {
        $this->transport->queue(200, $this->fixture('channels'));

        $accounts = $this->provider->discoverAccounts($this->app(), $this->account()->token);

        $this->assertCount(1, $accounts);
        $this->assertSame(self::CHANNEL, $accounts[0]->externalId);
        $this->assertSame('channel', $accounts[0]->accountType);
        $this->assertSame('@examplechannel', $accounts[0]->handle);
        $this->assertSame('America/Los_Angeles', $accounts[0]->timezone);
        $this->assertNull($accounts[0]->token);
        $this->assertSame('true', $this->query(0)['mine']);
    }

    public function testDailyMetricsAreMappedAndDerived(): void
    {
        $this->transport->queue(200, $this->fixture('report-daily'));

        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02'));
        $map    = $this->byKeyAndDate($values);
        $query  = $this->query(0);

        $this->assertSame('https://youtubeanalytics.googleapis.com/v2/reports', strtok($this->transport->requests[0]['url'], '?'));
        $this->assertSame('channel==' . self::CHANNEL, $query['ids']);
        $this->assertSame('2026-12-01', $query['startDate']);
        $this->assertSame('day', $query['dimensions']);

        $this->assertSame(1000.0, $map['core.views@2026-12-01']);
        $this->assertSame(1000.0, $map['core.video_views@2026-12-01']);
        $this->assertSame(2500.0, $map['youtube.estimated_minutes_watched@2026-12-01']);
        $this->assertSame(150000.0, $map['core.watch_time_seconds@2026-12-01']);
        $this->assertSame(150.0, $map['core.avg_view_duration_seconds@2026-12-01']);
        $this->assertSame(80.0, $map['core.reactions@2026-12-01']);
        $this->assertSame(16.0, $map['core.follower_change@2026-12-01']);
        $this->assertSame(99.0, $map['core.engagements@2026-12-01']);
        $this->assertSame(20.0, $map['core.follower_change@2026-12-02']);

        // YouTube has no impressions or reach metric: nothing is invented for them.
        $this->assertArrayNotHasKey('core.impressions@2026-12-01', $map);
        $this->assertArrayNotHasKey('core.reach@2026-12-01', $map);

        foreach ($values as $value) {
            if ($value->key === 'core.avg_view_duration_seconds') {
                $this->assertSame(MetricKind::Ratio, $value->kind);
            }
        }
    }

    public function testEveryReturnedMetricIsDeclared(): void
    {
        $this->transport->queue(200, $this->fixture('report-daily'));
        $declared = array_map(static fn ($d) => $d->key, $this->provider->getMetricDefinitions());

        foreach ($this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02')) as $value) {
            $this->assertContains($value->key, $declared);
        }
    }

    public function testNoRowsMeansNoValues(): void
    {
        $this->transport->queue(200, $this->fixture('report-empty'));

        $this->assertSame([], $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02')));
    }

    public function testSnapshotReportsSubscriberGauge(): void
    {
        $this->transport->queue(200, $this->fixture('channels'));

        $map = [];

        foreach ($this->provider->fetchAccountSnapshot($this->app(), $this->account()) as $value) {
            $map[$value->key] = $value;
        }

        $this->assertSame(12300.0, $map['core.followers']->value);
        $this->assertSame(MetricKind::Gauge, $map['core.followers']->kind);
        $this->assertSame(321.0, $map['youtube.video_count']->value);
    }

    public function testPostsArePagedThroughTheUploadsPlaylist(): void
    {
        $this->transport->queue(200, $this->fixture('channels'));
        $this->transport->queue(200, $this->fixture('playlistitems-page1'));

        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame('UUtestChannel000000000001', $this->query(1)['playlistId']);
        $this->assertCount(2, $page->items);
        $this->assertSame('https://www.youtube.com/watch?v=vid00000002', $page->items[0]->permalink);
        $this->assertSame('2026-12-02', $page->items[0]->publishedAt?->format('Y-m-d'));
        // videoPublishedAt is omitted for private videos.
        $this->assertNull($page->items[1]->publishedAt);
        $this->assertNotNull($page->nextCursor);

        $this->transport->queue(200, $this->fixture('playlistitems-page2'));
        $page2 = $this->provider->fetchPosts($this->app(), $this->account(), $page->nextCursor);

        // The cursor carries the playlist; no second channels.list call is needed.
        $this->assertCount(3, $this->transport->requests);
        $this->assertSame('CDIQAA', $this->query(2)['pageToken']);
        $this->assertSame('vid00000000', $page2->items[0]->externalId);
        $this->assertNull($page2->nextCursor);
    }

    public function testPostMetricsAreRequestedInChunksOfFifty(): void
    {
        $ids = array_map(static fn (int $i): string => sprintf('vid%08d', $i), range(1, 120));

        $this->transport->queue(200, $this->fixture('videos'));
        $this->transport->queue(200, '{"items":[]}');
        $this->transport->queue(200, '{"items":[]}');

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), $ids);

        $this->assertCount(3, $this->transport->requests);
        $this->assertCount(50, explode(',', $this->query(0)['id']));
        $this->assertCount(20, explode(',', $this->query(2)['id']));
        $this->assertSame(['core.views' => 5000.0, 'core.reactions' => 300.0, 'core.comments' => 25.0], $metrics[0]->values);
        // A hidden like count is absent, not zero.
        $this->assertArrayNotHasKey('core.reactions', $metrics[1]->values);
    }

    public function testAudienceBreakdowns(): void
    {
        $this->transport->queue(200, $this->fixture('report-agegender'));
        $this->transport->queue(200, $this->fixture('report-country'));

        $audience = $this->provider->fetchAudience($this->app(), $this->account(), DateRange::fromStrings('2026-11-01', '2026-11-30'));

        $this->assertSame('ageGroup,gender', $this->query(0)['dimensions']);
        $this->assertSame('age_gender', $audience[0]->dimension);
        $this->assertSame('age18-24|female', $audience[0]->dimensionValue);
        $this->assertSame(22.5, $audience[0]->value);
        $this->assertSame('country', $audience[2]->dimension);
        $this->assertSame('DE', $audience[2]->dimensionValue);
    }

    public function testValidateConnection(): void
    {
        $this->transport->queue(200, $this->fixture('channels'));
        $this->assertTrue($this->provider->validateConnection($this->app(), $this->account())->ok);

        $this->transport->queue(200, '{"items":[]}');
        $this->assertFalse($this->provider->validateConnection($this->app(), $this->account())->ok);
    }

    public function testRevocationSendsOnlyTheToken(): void
    {
        $this->transport->queue(200, '');
        $this->provider->revokeToken($this->app(), new TokenSet('ya29.a', '1//refresh'));

        $this->assertSame('https://oauth2.googleapis.com/revoke', $this->transport->requests[0]['url']);
        $this->assertSame('token=1%2F%2Frefresh', $this->transport->requests[0]['data']);
    }

    public function testForbiddenAnalyticsIsReportedAsPermissionError(): void
    {
        $this->transport->queue(403, '{"error":{"code":403,"message":"Forbidden","status":"PERMISSION_DENIED"}}');

        $this->expectException(ApiException::class);
        $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings('2026-12-01', '2026-12-02'));
    }
}
