<?php

/**
 * Tests of AnalyticsService: totals, rankings and campaigns.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use Joomla\Database\Sqlite\SqliteDriver;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsService;
use Smanlaytics\Tests\Support\TestDatabase;

final class AnalyticsServiceTest extends TestCase
{
    private SqliteDriver $db;
    private AnalyticsFilter $filter;

    protected function setUp(): void
    {
        $this->db     = TestDatabase::create();
        $this->filter = new AnalyticsFilter(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-10'));
        TestDatabase::account($this->db, 1);
        TestDatabase::account($this->db, 2, ['provider' => 'fakeads']);
    }

    public function testTotalsAddCountersInsideTheRangeAndLeavePaidOut(): void
    {
        $this->daily(1, '2026-11-30', 100, 'organic');
        $this->daily(1, '2026-12-01', 3, 'organic');
        $this->daily(1, '2026-12-10', 4, 'organic');
        $this->daily(2, '2026-12-05', 50, 'paid');

        $service = new AnalyticsService($this->db);
        $paid    = new AnalyticsFilter($this->filter->start, $this->filter->end, [], [], true);

        $this->assertEquals(7, $service->totals($this->filter)['core.impressions']['value']);
        $this->assertEquals(57, $service->totals($paid)['core.impressions']['value']);
    }

    public function testTopPostsUseTheLatestCaptureAndOnlyPostsOfTheRange(): void
    {
        $this->post(1, 'first', '2026-12-02', ['2026-12-03' => 90, '2026-12-20' => 10]);
        $this->post(1, 'second', '2026-12-04', ['2026-12-05' => 5, '2026-12-20' => 40]);
        $this->post(1, 'before', '2026-10-01', ['2026-12-20' => 999]);

        $top = (new AnalyticsService($this->db))->topPosts($this->filter, 'core.reactions');

        $this->assertSame([['second', 40.0], ['first', 10.0]], array_map(static fn (object|array $p): array => [
            (string) ((array) $p)['title'], (float) ((array) $p)['value'],
        ], $top));
    }

    public function testCampaignsShowTheirLatestCapture(): void
    {
        $this->post(2, 'Campaign', '2026-12-02', ['2026-12-03' => 90, '2026-12-20' => 120], 'campaign');

        $campaigns = (new AnalyticsService($this->db))->campaigns(new AnalyticsFilter($this->filter->start, $this->filter->end, [], [], true));

        $this->assertCount(1, $campaigns);
        $this->assertStringContainsString('120', (string) json_encode($campaigns));
        $this->assertStringNotContainsString('90', (string) json_encode(array_column(array_map(static fn (object|array $c): array => (array) $c, $campaigns), 'metrics')));
    }

    private function daily(int $account, string $date, int $value, string $origin): void
    {
        $this->db->setQuery(
            'INSERT INTO t_smanlaytics_metrics_daily (account_id, metric_date, metric_key, value, kind, origin, fetched_at) '
            . "VALUES ($account, '$date', 'core.impressions', $value, 'counter', '$origin', '2026-12-11 00:00:00')"
        )->execute();
    }

    /**
     * @param   array<string, int>  $captures
     */
    private function post(int $account, string $title, string $published, array $captures, string $type = 'post'): void
    {
        $id = TestDatabase::insert($this->db, 'posts', [
            'account_id' => $account, 'external_id' => $title, 'title' => $title, 'post_type' => $type, 'published_at' => $published . ' 12:00:00',
        ]);

        foreach ($captures as $date => $value) {
            $this->db->setQuery("INSERT INTO t_smanlaytics_post_metrics (post_id, capture_date, metric_key, value) VALUES ($id, '$date', 'core.reactions', $value)")
                ->execute();
        }
    }
}
