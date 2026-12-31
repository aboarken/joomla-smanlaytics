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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DiscoveryProblem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Plugin\Smanlaytics\Instagram\Provider\InstagramProvider;
use Smanlaytics\Tests\Support\FakeTransport;

/**
 * Uses constructed responses in the documented format (tests/fixtures/instagram).
 */
final class InstagramProviderTest extends TestCase
{
    private const IG    = '17841405822304914';
    private const GRAPH = 'https://graph.facebook.com/v27.0';

    private FakeTransport $transport;

    private InstagramProvider $provider;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->provider  = new InstagramProvider();
        $this->provider->setApiClient(new ApiClient(new Http([], $this->transport), $this->provider->getAllowedHosts(), new LogSanitizer()));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/instagram/' . $name . '.json');
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('1122334455', 'app-secret', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    private function account(): AccountContext
    {
        return new AccountContext(1, self::IG, 'professional_account', new TokenSet('EAAuser'));
    }

    /**
     * @return  array<string, string>
     */
    private function query(int $request): array
    {
        parse_str((string) parse_url($this->transport->requests[$request]['url'], PHP_URL_QUERY), $query);

        return $query;
    }

    private function path(int $request): string
    {
        return substr((string) strtok($this->transport->requests[$request]['url'], '?'), \strlen(self::GRAPH));
    }

    public function testAuthorizationUsesFacebookLoginWithInstagramPermissions(): void
    {
        $url = $this->provider->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://www.facebook.com/v27.0/dialog/oauth?', $url);
        $this->assertSame('instagram_basic,instagram_manage_insights,pages_show_list,business_management,pages_read_engagement', $query['scope']);
        $this->assertSame('rerequest', $query['auth_type']);
        $this->assertArrayNotHasKey('code_challenge', $query);
        $this->assertFalse($this->provider->getCapabilities()->supportsRefresh);
        $this->assertFalse($this->provider->getCapabilities()->supportsRevoke);
    }

    public function testDiscoveryFollowsPagesToTheirLinkedInstagramAccounts(): void
    {
        $this->transport->respondWith(function (string $method, string $url): array {
            return match (true) {
                str_contains($url, '/me/accounts')         => [200, $this->fixture('accounts')],
                str_contains($url, '/134895793791914?')    => [200, $this->fixture('page-linked')],
                str_contains($url, '/134895793791999?')    => [200, $this->fixture('page-unlinked')],
                str_contains($url, '/' . self::IG . '?')   => [200, $this->fixture('profile')],
                default                                    => [404, '{}'],
            };
        });

        $accounts = $this->provider->discoverAccounts($this->app(), new TokenSet('EAAuser'));

        $this->assertCount(1, $accounts);
        $this->assertSame(self::IG, $accounts[0]->externalId);
        $this->assertSame('@example.ig', $accounts[0]->handle);
        // Instagram calls use the user token: no account-level token.
        $this->assertNull($accounts[0]->token);
        $this->assertSame('instagram_business_account', $this->query(1)['fields']);
        $this->assertSame('EAAuser', $this->query(1)['access_token']);
    }

    public function testNoLinkedAccountIsExplained(): void
    {
        $scopes = $this->provider->getCapabilities()->scopes;
        $this->transport->queue(200, (string) json_encode(['data' => array_map(static fn ($s) => ['permission' => $s, 'status' => 'granted'], $scopes)]));
        $this->transport->queue(200, '{"data": [{"id": "1", "name": "Example Page"}]}');

        $problem = $this->provider->explainNoAccounts($this->app(), new TokenSet('EAAuser'));

        $this->assertSame(DiscoveryProblem::NOT_LINKED, $problem?->reason);
        $this->assertSame(['Example Page'], $problem->details);
    }

    public function testDailyMetricsAreQueriedPerPacificDayAsTotals(): void
    {
        $this->transport->respondWith(function (string $method, string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

            return [200, $this->fixture(str_starts_with($q['metric'], 'comments') ? 'daily-optional' : 'daily-main')];
        });

        $today  = new \DateTimeImmutable('now', new \DateTimeZone('America/Los_Angeles'));
        $day    = $today->modify('-5 days')->format('Y-m-d');
        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings($day, $day));
        $map    = [];

        foreach ($values as $value) {
            $map[$value->key] = $value;
        }

        $this->assertCount(2, $this->transport->requests);
        $this->assertSame('total_value', $this->query(0)['metric_type']);
        $this->assertSame('day', $this->query(0)['period']);
        $this->assertSame((string) (new \DateTimeImmutable($day . ' 00:00:00', new \DateTimeZone('America/Los_Angeles')))->getTimestamp(), $this->query(0)['since']);

        $this->assertSame(224.0, $map['core.reach']->value);
        $this->assertSame(MetricKind::Unique, $map['core.reach']->kind);
        $this->assertSame(610.0, $map['instagram.views']->value);
        $this->assertSame(60.0, $map['core.engagements']->value);
        $this->assertSame(8.0, $map['core.comments']->value);
        $this->assertArrayNotHasKey('core.impressions', $map);

        $declared = array_map(static fn ($d) => $d->key, $this->provider->getMetricDefinitions());

        foreach ($values as $value) {
            $this->assertContains($value->key, $declared);
        }
    }

    public function testOptionalMetricRejectionKeepsTheMainMetrics(): void
    {
        $this->transport->respondWith(function (string $method, string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

            return str_starts_with($q['metric'], 'comments')
                ? [400, '{"error":{"message":"(#100) metric in development","type":"OAuthException","code":100}}']
                : [200, $this->fixture('daily-main')];
        });

        $day    = (new \DateTimeImmutable('-3 days'))->format('Y-m-d');
        $values = $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings($day, $day));

        $this->assertCount(8, $values);
    }

    public function testHistoryIsLimitedToNinetyDays(): void
    {
        $this->transport->respondWith(fn (): array => [200, '{"data":[]}']);

        $start = (new \DateTimeImmutable('-200 days'))->format('Y-m-d');
        $end   = (new \DateTimeImmutable('-150 days'))->format('Y-m-d');

        $this->assertSame([], $this->provider->fetchAccountMetrics($this->app(), $this->account(), DateRange::fromStrings($start, $end)));
        $this->assertSame([], $this->transport->requests);
    }

    public function testSnapshot(): void
    {
        $this->transport->queue(200, '{"followers_count": 5400, "follows_count": 210, "media_count": 330, "id": "17841405822304914"}');

        $keys = array_map(static fn ($v) => $v->key . '=' . $v->value, $this->provider->fetchAccountSnapshot($this->app(), $this->account()));

        $this->assertSame(['core.followers=5400', 'instagram.follows_count=210', 'instagram.media_count=330'], $keys);
    }

    public function testMediaListAndPaging(): void
    {
        $this->transport->queue(200, $this->fixture('media-list'));

        $page = $this->provider->fetchPosts($this->app(), $this->account(), null);

        $this->assertSame('/' . self::IG . '/media', $this->path(0));
        $this->assertSame(['feed', 'reels'], array_map(static fn ($i) => $i->type, $page->items));
        $this->assertSame('A photo', $page->items[0]->title);
        $this->assertSame('{"after":"A1"}', $page->nextCursor);
    }

    public function testMediaMetricsUseTheMetricsForTheMediaType(): void
    {
        $this->transport->queue(200, $this->fixture('media-feed'));
        $this->transport->queue(200, $this->fixture('media-insights'));

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['18000000000000010']);

        $this->assertSame('reach,views,likes,comments,shares,saved,total_interactions', $this->query(1)['metric']);
        $this->assertSame(300.0, $metrics[0]->values['core.reach']);
        $this->assertSame(6.0, $metrics[0]->values['core.saves']);
        $this->assertSame(3.0, $metrics[0]->values['core.comments']);
    }

    public function testAlbumsHaveNoInsightsButKeepTheirCounts(): void
    {
        $this->transport->queue(200, $this->fixture('media-album'));

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['18000000000000011']);

        $this->assertCount(1, $this->transport->requests);
        $this->assertSame(['core.reactions' => 12.0, 'core.comments' => 1.0], $metrics[0]->values);
    }

    public function testStoryWithTooFewViewersKeepsCounts(): void
    {
        $this->transport->queue(200, '{"media_type":"VIDEO","media_product_type":"STORY","id":"1"}');
        $this->transport->queue(400, '{"error":{"message":"(#10) Not enough viewers for the media to show insights","type":"OAuthException","code":10}}');

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['1']);

        $this->assertSame([], $metrics[0]->values);
    }

    public function testFollowerDemographics(): void
    {
        $this->transport->respondWith(function (string $method, string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

            return [200, $q['breakdown'] === 'country' ? $this->fixture('demographics-country') : '{"data":[]}'];
        });

        $audience = $this->provider->fetchAudience($this->app(), $this->account(), DateRange::fromStrings('2026-11-01', '2026-11-30'));

        $this->assertCount(4, $this->transport->requests);
        $this->assertSame('this_month', $this->query(0)['timeframe']);
        $this->assertSame('lifetime', $this->query(0)['period']);
        $this->assertSame([['country', 'DE', 120.0], ['country', 'US', 80.0]], array_map(static fn ($a) => [$a->dimension, $a->dimensionValue, $a->value], $audience));
    }

    public function testErrorMapping(): void
    {
        $this->transport->queue(400, '{"error":{"message":"Session has expired","type":"OAuthException","code":190,"error_subcode":463}}');

        try {
            $this->provider->validateConnection($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }

        $this->transport->queue(400, '{"error":{"message":"Instagram BUC limit","type":"OAuthException","code":80002}}');

        try {
            $this->provider->fetchAccountSnapshot($this->app(), $this->account());
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::QUOTA, $e->category);
        }
    }

    public function testAPostThePlatformRefusesDoesNotLoseTheOthers(): void
    {
        $this->transport->respondWith(static fn (string $method, string $url): array => str_contains($url, '/222')
            ? [400, '{"error":{"code":100,"message":"Object does not exist","error_subcode":33}}']
            : [200, '{"like_count":3,"media_type":"IMAGE","media_product_type":"FEED"}']);

        $metrics = $this->provider->fetchPostMetrics($this->app(), $this->account(), ['111', '222', '333']);

        $this->assertSame(['111', '333'], array_map(static fn ($m): string => $m->externalId, $metrics));
        $this->assertStringContainsString('posts whose figures cannot be read', implode("\n", $this->provider->takeNotices()));
        $this->assertSame([], $this->provider->takeNotices());
    }
}
