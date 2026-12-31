<?php

/**
 * Tests of MetricStore: what is stored, kept and deleted.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use Joomla\Database\Sqlite\SqliteDriver;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\JobLostException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\MetricStore;
use Smanlaytics\Tests\Support\TestDatabase;

final class MetricStoreTest extends TestCase
{
    private SqliteDriver $db;
    private MetricStore $store;

    protected function setUp(): void
    {
        $this->db    = TestDatabase::create();
        $this->store = new MetricStore($this->db);
        TestDatabase::account($this->db, 1);
    }

    public function testADayIsReplacedNotAddedTo(): void
    {
        foreach ([3.0, 7.0] as $value) {
            $this->store->saveDailyMetrics(1, [new MetricValue('core.reactions', '2026-12-01', $value, MetricKind::Counter, 'likes')]);
        }

        $this->assertSame([[1, 7]], $this->rows('SELECT COUNT(*), SUM(value) FROM t_smanlaytics_metrics_daily'));
    }

    public function testNothingIsStoredForADisconnectedAccount(): void
    {
        $stores = [
            fn () => $this->store->saveDailyMetrics(9, [new MetricValue('core.reactions', '2026-12-01', 1.0, MetricKind::Counter, 'likes')]),
            fn () => $this->store->savePosts(9, [new PostItem('p', 'post', 'Post', '', null)]),
            fn () => $this->store->savePostMetrics(9, [new PostMetrics('p', ['core.reactions' => 1.0])], ['p' => 1], '2026-12-01'),
        ];

        foreach ($stores as $store) {
            try {
                $store();
                $this->fail('Expected JobLostException');
            } catch (JobLostException) {
                $this->addToAssertionCount(1);
            }
        }

        foreach (['metrics_daily', 'posts', 'post_metrics'] as $table) {
            $this->assertSame(0, (int) TestDatabase::value($this->db, 'SELECT COUNT(*) FROM t_smanlaytics_' . $table), $table);
        }
    }

    public function testOldCapturesAreDeletedButEachPostKeepsItsLatest(): void
    {
        // More posts than one step of the clean-up covers.
        $this->db->transactionStart();

        for ($post = 1; $post <= 1203; $post++) {
            foreach ($post % 2 ? ['2026-01-01', '2026-02-01'] : ['2026-01-01', '2026-11-30', '2026-12-01'] as $date) {
                $this->capture($post, $date);
            }
        }

        $this->db->transactionCommit();

        $deleted = $this->store->purgePostCaptures(new \DateTimeImmutable('2026-12-01'));

        // Odd posts keep 1 February, their latest; even posts keep 1 December only.
        $this->assertSame(602 + 2 * 601, $deleted);
        $this->assertSame(
            [['2026-02-01', 602], ['2026-12-01', 601]],
            $this->rows('SELECT capture_date, COUNT(*) FROM t_smanlaytics_post_metrics GROUP BY capture_date ORDER BY capture_date')
        );
        $this->assertSame(0, $this->store->purgePostCaptures(new \DateTimeImmutable('2026-12-01')));
    }

    public function testDataWithoutAnAccountOrPostIsDeleted(): void
    {
        $this->store->savePosts(1, [new PostItem('p', 'post', 'Post', '', null)]);
        $this->store->savePostMetrics(1, [new PostMetrics('p', ['core.reactions' => 1.0])], ['p' => 1], '2026-12-01');

        TestDatabase::insert($this->db, 'posts', ['id' => 50, 'account_id' => 9, 'external_id' => 'gone']);
        $this->capture(50, '2026-12-01');
        $this->capture(60, '2026-12-01');
        $this->db->setQuery(
            'INSERT INTO t_smanlaytics_metrics_daily (account_id, metric_date, metric_key, value, kind, fetched_at) '
            . "VALUES (9, '2026-12-01', 'core.reactions', 1, 'counter', '2026-12-01 00:00:00')"
        )->execute();

        $this->assertSame(4, $this->store->purgeOrphans());
        $this->assertSame([[1, 1]], $this->rows('SELECT (SELECT COUNT(*) FROM t_smanlaytics_posts), (SELECT COUNT(*) FROM t_smanlaytics_post_metrics)'));
        $this->assertSame(0, $this->store->purgeOrphans());
    }

    public function testOnlyFreshPostsAreReadAgainOnTheSameDay(): void
    {
        foreach (['old' => '2026-12-01 00:00:00', 'fresh' => '2026-12-30 20:00:00', 'unread' => '2026-12-02 00:00:00'] as $id => $published) {
            TestDatabase::insert($this->db, 'posts', [
                'account_id'      => 1,
                'external_id'     => $id,
                'published_at'    => $published,
                'last_metrics_at' => $id === 'unread' ? null : '2026-12-31 05:00:00',
            ]);
        }

        $since = new \DateTimeImmutable('2026-11-01');
        $read  = $this->store->postsPublishedSince(1, $since, 10, '2026-12-31 00:00:00', '2026-12-29 12:00:00');

        $this->assertEqualsCanonicalizing(['fresh', 'unread'], array_keys($read));
        $this->assertCount(3, $this->store->postsPublishedSince(1, $since, 10));
    }

    private function capture(int $post, string $date): void
    {
        $this->db->setQuery("INSERT INTO t_smanlaytics_post_metrics (post_id, capture_date, metric_key, value) VALUES ($post, '$date', 'core.reactions', 1)")
            ->execute();
    }

    /**
     * @return  list<list<mixed>>
     */
    private function rows(string $sql): array
    {
        return array_map(
            static fn (array $row): array => array_map(static fn (mixed $v): mixed => is_numeric($v) ? $v + 0 : $v, $row),
            $this->db->setQuery($sql)->loadRowList()
        );
    }
}
