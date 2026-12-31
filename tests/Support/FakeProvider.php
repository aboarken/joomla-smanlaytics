<?php

/**
 * A platform without a network connection, for tests of the synchronisation.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Support;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;

final class FakeProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface
{
    /** @var list<PostItem> */
    public array $posts = [];

    /** @var list<list<string>> Post IDs of each request for post figures. */
    public array $requestedPosts = [];

    /** @var (\Closure(): void)|null Runs while the daily figures are "read". */
    public ?\Closure $duringMetrics = null;

    public string $reportingTimezone = 'UTC';

    public string $origin = Capabilities::ORIGIN_ORGANIC;

    public function getKey(): string
    {
        return 'fake';
    }

    public function getName(): string
    {
        return 'Fake';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities($this->origin);
    }

    public function getAllowedHosts(): array
    {
        return ['fake.test'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return 'https://fake.test/authorize';
    }

    protected function getTokenEndpoint(): string
    {
        return 'https://fake.test/token';
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        return new ProviderIdentity('user', 'User');
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        return [];
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        return new ConnectionStatus(true, '');
    }

    public function getMetricDefinitions(): array
    {
        return [];
    }

    public function getReportingTimezone(): string
    {
        return $this->reportingTimezone;
    }

    public function getDataLatencyDays(): int
    {
        return 0;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        if ($this->duringMetrics !== null) {
            ($this->duringMetrics)();
        }

        return [new MetricValue('core.reactions', $range->startDate(), 5.0, MetricKind::Counter, 'likes')];
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        return [];
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        return new PostPage($this->posts, null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $this->requestedPosts[] = $externalIds;

        return array_map(static fn (string $id): PostMetrics => new PostMetrics($id, ['core.reactions' => 1.0]), $externalIds);
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        return [];
    }
}
