<?php

/**
 * Tests of SyncService: jobs, and what happens when two runs or a disconnect meet.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\DI\Container;
use Joomla\Registry\Registry;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderRegistry;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\PlatformRepository;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\TokenStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyProvider;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\ActivityLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\AuditLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\MetricStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\RateLimitStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\SyncService;
use Smanlaytics\Tests\Support\FakeProvider;
use Smanlaytics\Tests\Support\TestDatabase;

final class SyncServiceTest extends TestCase
{
    private SqliteDriver $db;
    private FakeProvider $provider;
    private SyncService $sync;

    protected function setUp(): void
    {
        // Joomla's Factory::getDate() asks for the current language, and Date::toSql() for the database.
        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');
        Factory::$language = $language;
        $this->db       = TestDatabase::create();
        $this->provider = new FakeProvider();

        Factory::$container = new Container();
        Factory::$container->share(DatabaseInterface::class, $this->db);
        Factory::$container->alias('DatabaseDriver', DatabaseInterface::class);

        $vault     = new TokenVault(new KeyProvider('test-site-secret'));
        $logger    = new ActivityLogger($this->db, new LogSanitizer());
        $registry  = (new \ReflectionClass(ProviderRegistry::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(ProviderRegistry::class, 'providers'))->setValue($registry, ['fake' => $this->provider]);
        $tokens    = new TokenStore($this->db, $vault);
        $accounts  = new AccountService(
            $this->db,
            $registry,
            new PlatformRepository($this->db, $vault, 'https://example.test/'),
            $tokens,
            static fn () => throw new \LogicException('No sign-in in this test.'),
            $logger,
            (new \ReflectionClass(AuditLogger::class))->newInstanceWithoutConstructor()
        );
        $this->sync = new SyncService(
            $this->db,
            $accounts,
            new MetricStore($this->db),
            new RateLimitStore($this->db),
            $logger,
            $registry,
            new Registry(['backfill_days' => 7])
        );

        $now = '2026-01-01 00:00:00';
        TestDatabase::insert($this->db, 'platforms', [
            'provider'          => 'fake',
            'enabled'           => 1,
            'client_id'         => 'client',
            'client_secret_enc' => $vault->encrypt('secret', PlatformRepository::secretContext('fake')),
            'settings'          => '{}',
            'created'           => $now,
            'modified'          => $now,
        ]);
        TestDatabase::insert($this->db, 'connections', ['provider' => 'fake', 'external_user_id' => 'user', 'created' => $now, 'modified' => $now]);
        TestDatabase::account($this->db, 1);
        $tokens->save(1, 0, TokenStore::connectionContext('fake', 'user'), new TokenSet('access', null, time() + 86400));
    }

    protected function tearDown(): void
    {
        Factory::$language  = null;
        Factory::$container = null;
    }

    public function testAJobStoresFiguresAndFinishes(): void
    {
        $this->queue('scheduled');
        $result = $this->sync->runQueue(30);

        $this->assertSame(['done', ''], $this->job());
        $this->assertSame(0, $result['failed']);
        $this->assertSame(1, $this->rowCount('metrics_daily'));
    }

    public function testDisconnectingDuringAJobLeavesNoData(): void
    {
        $this->provider->duringMetrics = function (): void {
            foreach (['accounts' => 'id', 'sync_jobs' => 'account_id'] as $table => $column) {
                $this->db->setQuery("DELETE FROM t_smanlaytics_$table WHERE $column = 1")->execute();
            }
        };
        $this->queue('scheduled');
        $result = $this->sync->runQueue(30);

        $this->assertSame(0, $result['failed']);
        $this->assertSame([0, 0, 0], [$this->rowCount('metrics_daily'), $this->rowCount('posts'), $this->rowCount('sync_jobs')]);
    }

    public function testARunThatLostItsJobDoesNotChangeIt(): void
    {
        $this->provider->duringMetrics = function (): void {
            $this->db->setQuery("UPDATE t_smanlaytics_sync_jobs SET claimed_by = 'other-run'")->execute();
        };
        $this->queue('scheduled');
        $this->sync->runQueue(30);

        $this->assertSame(['running', ''], $this->job());
        $this->assertSame('other-run', TestDatabase::value($this->db, 'SELECT claimed_by FROM t_smanlaytics_sync_jobs'));
    }

    public function testALostJobWhoseRequestFailsDoesNotMarkTheAccount(): void
    {
        $this->provider->duringMetrics = function (): void {
            $this->db->setQuery("UPDATE t_smanlaytics_sync_jobs SET claimed_by = 'other-run'")->execute();

            throw new ApiException('Rejected', ApiException::AUTH, 401);
        };
        $this->queue('scheduled');
        $this->sync->runQueue(30);

        $this->assertSame('active', TestDatabase::value($this->db, 'SELECT status FROM t_smanlaytics_accounts WHERE id = 1'));
    }

    public function testScheduledRunsReadOlderPostsOnceADayAndSyncNowAlways(): void
    {
        $this->provider->posts = [
            new PostItem('old', 'post', 'Old', '', new \DateTimeImmutable('-10 days')),
            new PostItem('new', 'post', 'New', '', new \DateTimeImmutable('-2 hours')),
        ];

        foreach (['scheduled', 'scheduled', 'manual'] as $trigger) {
            $this->db->setQuery('DELETE FROM t_smanlaytics_sync_jobs')->execute();
            $this->queue($trigger);
            $this->sync->runQueue(30);
        }

        $sorted = array_map(static function (array $ids): array {
            sort($ids);

            return $ids;
        }, $this->provider->requestedPosts);

        $this->assertSame([['new', 'old'], ['new'], ['new', 'old']], $sorted);
    }

    public function testTheCleanupTaskRemovesUnfinishedSignIns(): void
    {
        TestDatabase::insert($this->db, 'connections', [
            'id' => 7, 'provider' => 'fake', 'external_user_id' => 'left', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        TestDatabase::account($this->db, 8, ['connection_id' => 7, 'status' => 'pending']);
        TestDatabase::insert($this->db, 'tokens', [
            'connection_id' => 7, 'account_id' => 0, 'access_token_enc' => 'x', 'modified' => '2026-01-01 00:00:00',
        ]);

        $this->sync->purge();

        $this->assertSame([1, 1, 1], [$this->rowCount('accounts'), $this->rowCount('connections'), $this->rowCount('tokens')]);
    }

    private function queue(string $trigger): void
    {
        $this->assertSame(1, $this->sync->queueAccounts([1], $trigger, 0));
    }

    /**
     * @return  array{0: string, 1: string}
     */
    private function job(): array
    {
        $row = $this->db->setQuery('SELECT status, error_code FROM t_smanlaytics_sync_jobs')->loadRow();

        return [(string) $row[0], (string) $row[1]];
    }

    private function rowCount(string $table): int
    {
        return (int) TestDatabase::value($this->db, 'SELECT COUNT(*) FROM t_smanlaytics_' . $table);
    }
}
