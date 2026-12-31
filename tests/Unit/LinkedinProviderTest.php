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
use Smanlaytics\Plugin\Smanlaytics\Linkedin\Provider\LinkedinProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Constructed responses in the formats documented on learn.microsoft.com/linkedin (invented values).
 */
final class LinkedinProviderTest extends TestCase
{
    private const ORG = '2414183';

    private FakeTransport $transport;

    private LinkedinProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new LinkedinProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('78abcd', 'li-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::ORG, 'organization', new TokenSet('AQV-token'));
    }

    private function ms(string $date): int
    {
        return (new \DateTimeImmutable($date . ' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp() * 1000;
    }

    public function testMalformedPostsAreLeftOutAndANextLinkIsFollowed(): void
    {
        $this->transport->queue(200, json_encode([
            'elements' => ['text', ['commentary' => 'no id'], ['id' => 'urn:li:share:1', 'publishedAt' => 'soon'], ['id' => 'urn:li:share:2', 'publishedAt' => $this->ms('2026-05-01')]],
            'paging'   => ['start' => 0, 'count' => 100, 'links' => [['rel' => 'next', 'href' => '/rest/posts']]],
        ]));
        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame(['urn:li:share:1', 'urn:li:share:2'], array_map(static fn ($p) => $p->externalId, $page->items));
        $this->assertNull($page->items[0]->publishedAt);
        $this->assertSame('2026-05-01', $page->items[1]->publishedAt?->format('Y-m-d'));
        $this->assertNotNull($page->nextCursor);
    }

    public function testAuthorizationUrl(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://www.linkedin.com/oauth/v2/authorization?', $url);
        $this->assertSame('r_basicprofile rw_organization_admin r_organization_social', $query['scope']);
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    public function testTokenWithAndWithoutRefreshToken(): void
    {
        $this->transport->queue(200, '{"access_token":"AQV1","expires_in":5184000,"refresh_token":"AQX1","refresh_token_expires_in":31536000,"scope":"r_basicprofile"}');
        $token = $this->provider->exchangeCode($this->app(), 'CODE', 'unused');

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('li-secret', $form['client_secret']);
        $this->assertSame('AQX1', $token->refreshToken);
        $this->assertTrue($token->canRefresh(time()));

        // Apps that are not Marketing Developer Platform partners get no refresh token.
        $this->transport->queue(200, '{"access_token":"AQV2","expires_in":5184000}');
        $this->assertFalse($this->provider->exchangeCode($this->app(), 'CODE2', 'unused')->canRefresh(time()));
    }

    public function testIdentityComesFromTheBasicProfile(): void
    {
        $this->transport->queue(200, '{"localizedFirstName":"Bob","localizedLastName":"Smith","id":"yrZCpj2Z12"}');

        $identity = $this->provider->getIdentity($this->app(), new TokenSet('AQV'));

        $this->assertSame('https://api.linkedin.com/v2/me', $this->transport->requests[0]['url']);
        $this->assertSame('yrZCpj2Z12', $identity->externalUserId);
        $this->assertSame('Bob Smith', $identity->name);
    }

    public function testRequestsCarryVersionHeaders(): void
    {
        $this->transport->queue(200, '{"localizedName":"Example Org","vanityName":"example"}');

        $status = $this->provider->validateConnection($this->app(), $this->account());

        $headers = $this->transport->requests[0]['headers'];
        $this->assertTrue($status->ok);
        $this->assertSame('202611', $headers['Linkedin-Version']);
        $this->assertSame('2.0.0', $headers['X-Restli-Protocol-Version']);
        $this->assertSame('Bearer AQV-token', $headers['Authorization']);
    }

    public function testDiscoveryUsesOrganizationTarget(): void
    {
        $this->transport->queue(200, '{"elements":[{"roleAssignee":"urn:li:person:abc","role":"ADMINISTRATOR","state":"APPROVED","organizationTarget":"urn:li:organization:2414183"}]}');
        $this->transport->queue(200, '{"localizedName":"Example Org","vanityName":"example-org"}');

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('AQV'));

        $this->assertStringContainsString('/rest/organizationAcls?q=roleAssignee&role=ADMINISTRATOR&state=APPROVED', $this->transport->requests[0]['url']);
        $this->assertSame(self::ORG, $accounts[0]->externalId);
        $this->assertSame('Example Org', $accounts[0]->name);
        $this->assertSame('UTC', $accounts[0]->timezone);
    }

    public function testDailyShareAndFollowerStatistics(): void
    {
        $day  = (new \DateTimeImmutable('-10 days', new \DateTimeZone('UTC')))->format('Y-m-d');
        $from = $this->ms($day);
        $to   = $from + 86400000;

        $this->transport->queue(200, json_encode(['elements' => [[
            'organizationalEntity' => 'urn:li:organization:2414183',
            'timeRange'            => ['start' => $from, 'end' => $to],
            'totalShareStatistics' => [
                'impressionCount' => 900, 'uniqueImpressionsCount' => 500, 'clickCount' => 30,
                'likeCount' => 20, 'commentCount' => 5, 'shareCount' => 2, 'engagement' => 0.063,
            ],
        ]]]));
        $this->transport->queue(200, json_encode(['elements' => [[
            'timeRange'     => ['start' => $from, 'end' => $to],
            'followerGains' => ['organicFollowerGain' => 4, 'paidFollowerGain' => 1],
        ]]]));

        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings($day, $day));
        $map    = [];

        foreach ($values as $value) {
            $map[$value->key] = $value;
        }

        // Rest.li timeIntervals are passed unencoded; the URN is encoded.
        $this->assertStringContainsString(
            'organizationalEntity=urn%3Ali%3Aorganization%3A2414183&timeIntervals=(timeRange:(start:' . $from . ',end:' . $to . '),timeGranularityType:DAY)',
            $this->transport->requests[0]['url']
        );

        $this->assertSame(900.0, $map['core.impressions']->value);
        $this->assertSame(57.0, $map['core.engagements']->value);
        $this->assertSame(4.0, $map['core.follower_change']->value);
        $this->assertSame(Capabilities::ORIGIN_PAID, $map['linkedin.paid_follower_gain']->origin);
        $this->assertSame($day, $map['core.impressions']->date);
    }

    public function testFollowerStatisticsSkipTheLastTwoDays(): void
    {
        $this->transport->respondWith(fn (): array => [200, '{"elements":[]}']);
        $yesterday = (new \DateTimeImmutable('-1 day', new \DateTimeZone('UTC')))->format('Y-m-d');

        $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings($yesterday, $yesterday));

        // Only share statistics are requested for yesterday.
        $this->assertCount(1, $this->transport->requests);
        $this->assertStringContainsString('organizationalEntityShareStatistics', $this->transport->requests[0]['url']);
    }

    public function testFollowerCountAndDemographics(): void
    {
        $this->transport->queue(200, '{"firstDegreeSize": 15231}');
        $snapshot = $this->provider->fetchAccountSnapshot($this->app(), $this->account());

        $this->assertStringContainsString('/rest/networkSizes/urn%3Ali%3Aorganization%3A2414183?edgeType=COMPANY_FOLLOWED_BY_MEMBER', $this->transport->requests[0]['url']);
        $this->assertSame(15231.0, $snapshot[0]->value);

        $this->transport->queue(200, '{"elements":[{"followerCountsByGeoCountry":[{"geo":"urn:li:geo:101282230","followerCounts":{"organicFollowerCount":800,"paidFollowerCount":3}}],'
            . '"followerCountsByFunction":[{"function":"urn:li:function:8","followerCounts":{"organicFollowerCount":120,"paidFollowerCount":0}}]}]}');
        $audience = $this->provider->fetchAudience($this->app(), $this->account(), DateRange::fromStrings('2026-11-01', '2026-11-30'));

        $this->assertSame([['country', 'urn:li:geo:101282230', 800.0], ['function', 'urn:li:function:8', 120.0]], array_map(static fn ($a) => [$a->dimension, $a->dimensionValue, $a->value], $audience));
        $this->assertStringNotContainsString('timeIntervals', $this->transport->requests[1]['url']);
    }

    public function testPostsAndPostStatistics(): void
    {
        $this->transport->queue(200, '{"elements":[{"id":"urn:li:share:7001","commentary":"Hello LinkedIn","publishedAt":1764590400000,"lifecycleState":"PUBLISHED"},{"id":"urn:li:ugcPost:7002","commentary":"","publishedAt":1764504000000}]}');
        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertStringContainsString('/rest/posts?q=author&author=urn%3Ali%3Aorganization%3A2414183&count=100&start=0', $this->transport->requests[0]['url']);
        $this->assertSame('urn:li:share:7001', $page->items[0]->externalId);
        $this->assertNull($page->nextCursor);

        $this->transport->queue(200, '{"elements":[{"share":"urn:li:share:7001","totalShareStatistics":{"impressionCount":300,"likeCount":12}}]}');
        $this->transport->queue(200, '{"elements":[{"ugcPost":"urn:li:ugcPost:7002","totalShareStatistics":{"impressionCount":50}}]}');
        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['urn:li:share:7001', 'urn:li:ugcPost:7002']);

        $this->assertStringContainsString('&shares=List(urn%3Ali%3Ashare%3A7001)', $this->transport->requests[1]['url']);
        $this->assertStringContainsString('&ugcPosts=List(urn%3Ali%3AugcPost%3A7002)', $this->transport->requests[2]['url']);
        $this->assertSame(['core.impressions' => 300.0, 'core.reactions' => 12.0], $metrics[0]->values);
    }

    public function testErrors(): void
    {
        $this->transport->queue(401, '{"message":"Invalid access token","serviceErrorCode":65600,"status":401}');

        try {
            $this->provider->validateConnection($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }

        $this->transport->queue(426, '{"message":"Requested version 20240101 is not active","status":426}');

        try {
            $this->provider->validateConnection($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertStringContainsString('no longer supports API version', $e->getMessage());
        }
    }
}
