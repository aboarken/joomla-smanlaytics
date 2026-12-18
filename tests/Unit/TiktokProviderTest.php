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
use Smanlaytics\Plugin\Smanlaytics\Tiktok\Provider\TiktokProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats of TikTok's Login Kit and Display API documentation (invented values).
 */
final class TiktokProviderTest extends TestCase
{
    private const OPEN_ID = '723f24d7-e717-40f8-a2b6-cb8464cd23b4';

    private FakeTransport $transport;

    private TiktokProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new TiktokProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('awkey123', 'tt-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::OPEN_ID, 'account', new TokenSet('act.token', 'rft.refresh', time() + 86400));
    }

    private function user(): string
    {
        return '{"data":{"user":{"open_id":"' . self::OPEN_ID . '","display_name":"Example Studio","username":"examplestudio",'
            . '"follower_count":1520,"following_count":31,"likes_count":20400,"video_count":48}},'
            . '"error":{"code":"ok","message":"","log_id":"20261217LOG"}}';
    }

    public function testAuthorizationUrlUsesClientKeyAndCommaScopes(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://www.tiktok.com/v2/auth/authorize/?', $url);
        $this->assertSame('awkey123', $query['client_key']);
        $this->assertArrayNotHasKey('client_id', $query);
        $this->assertSame('user.info.basic,user.info.profile,user.info.stats,video.list', $query['scope']);
        $this->assertSame('STATE', $query['state']);
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    public function testCodeExchangeSendsClientKeyAndSecretInTheForm(): void
    {
        $this->transport->queue(200, '{"access_token":"act.1","expires_in":86400,"open_id":"' . self::OPEN_ID . '","refresh_expires_in":31536000,'
            . '"refresh_token":"rft.1","scope":"user.info.basic,video.list","token_type":"Bearer"}');

        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'unused');

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('https://open.tiktokapis.com/v2/oauth/token/', $this->transport->requests[0]['url']);
        $this->assertSame('awkey123', $form['client_key']);
        $this->assertSame('tt-secret', $form['client_secret']);
        $this->assertSame('authorization_code', $form['grant_type']);
        $this->assertArrayNotHasKey('code_verifier', $form);
        $this->assertSame('rft.1', $token->refreshToken);
        $this->assertGreaterThan(time() + 364 * 86400, $token->refreshExpiresAt);
    }

    public function testRefreshReplacesTheRefreshToken(): void
    {
        $this->transport->queue(200, '{"access_token":"act.2","expires_in":86400,"open_id":"' . self::OPEN_ID . '","refresh_expires_in":31536000,'
            . '"refresh_token":"rft.2","scope":"user.info.basic","token_type":"Bearer"}');

        $token = $this->provider->refreshToken($this->app(), new TokenSet('act.1', 'rft.1', time() - 10));

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('refresh_token', $form['grant_type']);
        $this->assertSame('rft.1', $form['refresh_token']);
        $this->assertSame('rft.2', $token->refreshToken);
    }

    public function testTokenErrorInA200ResponseRequiresReauthorization(): void
    {
        $this->transport->queue(200, '{"error":"invalid_grant","error_description":"Authorization code is expired.","log_id":"x"}');

        try {
            $this->provider->exchangeCode($this->app(), 'CODE', 'unused');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }
    }

    public function testRevokeSendsTheAccessToken(): void
    {
        $this->transport->queue(200, '{}');

        $this->provider->revokeToken($this->app(), new TokenSet('act.1', 'rft.1', time() + 60));

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('https://open.tiktokapis.com/v2/oauth/revoke/', $this->transport->requests[0]['url']);
        $this->assertSame('act.1', $form['token']);
        $this->assertSame('awkey123', $form['client_key']);
    }

    public function testRevokeFailureReportedInA200ResponseIsRaised(): void
    {
        // The live API's answer to an invalid token (2026-12-18).
        $this->transport->queue(200, '{"error":"invalid_grant","error_description":"Access token is invalid or expired.","log_id":"x"}');

        try {
            $this->provider->revokeToken($this->app(), new TokenSet('act.1', 'rft.1', time() + 60));
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame('invalid_grant', $e->providerErrorCode);
        }
    }

    public function testDiscoversTheSignedInAccount(): void
    {
        $this->transport->queue(200, $this->user());

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('act.1'));

        $this->assertCount(1, $accounts);
        $this->assertSame(self::OPEN_ID, $accounts[0]->externalId);
        $this->assertSame('Example Studio', $accounts[0]->name);
        $this->assertSame('@examplestudio', $accounts[0]->handle);
        $this->assertSame('Bearer act.1', $this->transport->requests[0]['headers']['Authorization']);
        $this->assertStringContainsString('fields=open_id', $this->transport->requests[0]['url']);
    }

    public function testSnapshotMapsProfileCounts(): void
    {
        $this->transport->queue(200, $this->user());

        $values = [];

        foreach ($this->provider->fetchAccountSnapshot($this->app(), $this->account()) as $value) {
            $values[$value->key] = $value->value;
        }

        $this->assertSame(1520.0, $values['core.followers']);
        $this->assertSame(48.0, $values['tiktok.video_count']);
        $this->assertArrayHasKey('tiktok.likes_total', $values);
        $this->assertSame([], $this->provider->fetchAccountMetrics($this->app(), $this->account(), new DateRange(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-10'))));
    }

    public function testMissingCountsAreLeftOut(): void
    {
        $this->transport->queue(200, '{"data":{"user":{"open_id":"' . self::OPEN_ID . '","display_name":"Example"}},"error":{"code":"ok"}}');

        $this->assertSame([], $this->provider->fetchAccountSnapshot($this->app(), $this->account()));
    }

    public function testVideoListPagesWithTheMillisecondCursor(): void
    {
        $this->transport->queue(200, '{"data":{"videos":[{"id":"7451234567890","create_time":1765843200,"title":"Behind the scenes",'
            . '"share_url":"https://www.tiktok.com/@examplestudio/video/7451234567890","view_count":900}],'
            . '"cursor":1765843200000,"has_more":true},"error":{"code":"ok"}}');
        $this->transport->queue(200, '{"data":{"videos":[],"cursor":0,"has_more":false},"error":{"code":"ok"}}');

        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertCount(1, $page->items);
        $this->assertSame('7451234567890', $page->items[0]->externalId);
        $this->assertSame('Behind the scenes', $page->items[0]->title);
        $this->assertSame('2025-12-16', $page->items[0]->publishedAt?->format('Y-m-d'));
        $this->assertSame(['max_count' => 20], json_decode((string) $this->transport->requests[0]['data'], true));
        $this->assertNotNull($page->nextCursor);

        $last = $this->provider->fetchPosts($this->app(), $this->account(), $page->nextCursor);

        $this->assertSame(['max_count' => 20, 'cursor' => 1765843200000], json_decode((string) $this->transport->requests[1]['data'], true));
        $this->assertNull($last->nextCursor);
    }

    public function testVideoQueryChunksIdsAndMapsCounts(): void
    {
        $ids = array_map(static fn (int $i): string => (string) (7450000000000 + $i), range(1, 25));
        $this->transport->queue(200, '{"data":{"videos":[{"id":"7450000000001","view_count":1000,"like_count":80,"comment_count":5,"share_count":3}]},"error":{"code":"ok"}}');
        $this->transport->queue(200, '{"data":{"videos":[{"id":"7450000000025","like_count":2}]},"error":{"code":"ok"}}');

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), $ids);

        $first = json_decode((string) $this->transport->requests[0]['data'], true);
        $this->assertCount(20, $first['filters']['video_ids']);
        $this->assertCount(5, json_decode((string) $this->transport->requests[1]['data'], true)['filters']['video_ids']);
        $this->assertSame(['core.video_views' => 1000.0, 'core.reactions' => 80.0, 'core.comments' => 5.0, 'core.shares' => 3.0], $metrics[0]->values);
        $this->assertSame(['core.reactions' => 2.0], $metrics[1]->values);
    }

    public function testInvalidTokenIsAnAuthError(): void
    {
        $this->transport->queue(401, '{"data":{},"error":{"code":"access_token_invalid","message":"The access token is invalid or not found in the request.","log_id":"x"}}');

        try {
            $this->provider->fetchAccountSnapshot($this->app(), $this->account());
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
            $this->assertSame('access_token_invalid', $e->providerErrorCode);
        }
    }

    public function testErrorInsideA200ResponseIsRaised(): void
    {
        $this->transport->queue(200, '{"data":{},"error":{"code":"scope_not_authorized","message":"The user did not authorize the scope required."}}');

        $this->expectException(ApiException::class);
        $this->provider->fetchPosts($this->app(), $this->account(), null);
    }

    public function testAudienceIsNotOffered(): void
    {
        $this->assertSame([], $this->provider->fetchAudience($this->app(), $this->account(), new DateRange(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-10'))));
        $this->assertCount(0, $this->transport->requests);
    }
}
