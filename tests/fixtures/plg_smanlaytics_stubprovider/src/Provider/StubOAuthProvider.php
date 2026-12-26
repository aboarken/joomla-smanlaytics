<?php

/**
 * TEST FIXTURE ONLY - not part of the distributed package.
 *
 * A provider for the local stub OAuth server (tests/fixtures/oauth-stub). It exercises the
 * component's real OAuth, token and account code paths without a real platform.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Stubprovider\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AudienceValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricDefinition;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;

\defined('_JEXEC') or die;

final class StubOAuthProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface
{
    private const BASE = 'https://oauthstub.test';

    public function getKey(): string
    {
        return 'stubprovider';
    }

    public function getName(): string
    {
        return 'Stub Platform (test)';
    }

    public function getCapabilities(): Capabilities
    {
        // The test creates this file to switch to reading daily figures in steps.
        $steps = JPATH_ROOT . '/tmp/smanlaytics-stub-steps';

        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            ['stats.read', 'profile.read'],
            true,
            true,
            self::BASE . '/',
            maxRangeDays: is_file($steps) ? 30 : 0
        );
    }

    public function getAllowedHosts(): array
    {
        return ['oauthstub.test'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return self::BASE . '/authorize.php';
    }

    protected function getTokenEndpoint(): string
    {
        return self::BASE . '/token.php';
    }

    protected function getRevokeEndpoint(): string
    {
        return self::BASE . '/revoke.php';
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me = $this->api()->get(self::BASE . '/api.php', ['op' => 'me'], $this->bearer($token))->json();

        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['name'] ?? ''));
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $data     = $this->api()->get(self::BASE . '/api.php', ['op' => 'accounts'], $this->bearer($token))->json();
        $accounts = [];

        foreach ($data['accounts'] ?? [] as $item) {
            $accounts[] = new AccountDescriptor(
                (string) $item['id'],
                (string) $item['type'],
                (string) $item['name'],
                (string) ($item['handle'] ?? ''),
                '',
                isset($item['account_token']) ? new TokenSet((string) $item['account_token']) : null
            );
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $data = $this->api()->get(self::BASE . '/api.php', ['op' => 'account', 'id' => $account->externalId], $this->bearer($account->token))->json();

        return new ConnectionStatus(($data['id'] ?? '') === $account->externalId, (string) ($data['name'] ?? ''));
    }

    public function getMetricDefinitions(): array
    {
        return [
            new MetricDefinition('core.followers', MetricKind::Gauge, 'followers'),
            new MetricDefinition('core.impressions', MetricKind::Counter, 'impressions'),
            new MetricDefinition('core.engagements', MetricKind::Counter, 'engagements'),
        ];
    }

    public function getReportingTimezone(): string
    {
        return 'UTC';
    }

    public function getDataLatencyDays(): int
    {
        return 0;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $data   = $this->call($account, 'daily', ['since' => $range->start->format('Y-m-d'), 'until' => $range->end->format('Y-m-d')]);
        $values = [];

        foreach ($data['days'] ?? [] as $day) {
            foreach (['impressions' => 'core.impressions', 'engagements' => 'core.engagements'] as $field => $key) {
                if (isset($day[$field])) {
                    $values[] = new MetricValue($key, (string) $day['date'], (float) $day[$field], MetricKind::Counter, $field);
                }
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $data = $this->call($account, 'snapshot');

        return [new MetricValue('core.followers', gmdate('Y-m-d'), (float) $data['followers'], MetricKind::Gauge, 'followers')];
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $data  = $this->call($account, 'posts', ['page' => $cursor ?? '1']);
        $items = [];

        foreach ($data['posts'] ?? [] as $post) {
            $items[] = new PostItem((string) $post['id'], 'post', (string) $post['title'], '', new \DateTimeImmutable((string) $post['published']));
        }

        return new PostPage($items, isset($data['next']) ? (string) $data['next'] : null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $data   = $this->call($account, 'postmetrics', ['ids' => implode(',', $externalIds)]);
        $result = [];

        foreach ($data['metrics'] ?? [] as $row) {
            $result[] = new PostMetrics((string) $row['id'], ['core.video_views' => (float) $row['views'], 'core.reactions' => (float) $row['likes']]);
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $data   = $this->call($account, 'audience');
        $result = [];

        foreach ($data['countries'] ?? [] as $row) {
            $result[] = new AudienceValue('country', (string) $row['code'], 'share', (float) $row['share']);
        }

        return $result;
    }

    /**
     * @param   array<string, string>  $query
     *
     * @return  array<mixed>
     */
    private function call(AccountContext $account, string $op, array $query = []): array
    {
        // Tests write e.g. "slow:daily", "error:snapshot" or "exit:posts" to act like a slow platform,
        // a program error, or a server that stops PHP.
        $flag = JPATH_ROOT . '/tmp/smanlaytics-stub-behaviour';

        if (is_file($flag)) {
            [$act, $on] = explode(':', trim((string) file_get_contents($flag))) + ['', ''];

            if ($on === $op) {
                match ($act) {
                    'slow'  => sleep(21),
                    'error' => throw new \TypeError('Test error <b>access_token=STUB-SECRET-123</b>'),
                    'exit'  => exit('stopped'),
                    default => null,
                };
            }
        }

        return $this->api()->get(self::BASE . '/api.php', ['op' => $op] + $query, $this->bearer($account->token))->json();
    }
}
