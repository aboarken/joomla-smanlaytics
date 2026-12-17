<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\DateRangePresets;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\ReportBuilder;

final class DateRangePresetsTest extends TestCase
{
    /**
     * @return  array<string, array{0: string, 1: string, 2: string}>
     */
    public static function presets(): array
    {
        // "Now" is 2026-03-10 14:00 in Berlin.
        return [
            'today'      => ['today', '2026-03-10', '2026-03-10'],
            'yesterday'  => ['yesterday', '2026-03-09', '2026-03-09'],
            'last 7'     => ['last7', '2026-03-03', '2026-03-09'],
            'last 30'    => ['last30', '2026-02-08', '2026-03-09'],
            'last 90'    => ['last90', '2025-12-10', '2026-03-09'],
            'this month' => ['this_month', '2026-03-01', '2026-03-10'],
            'last month' => ['last_month', '2026-02-01', '2026-02-28'],
        ];
    }

    #[DataProvider('presets')]
    public function testPreset(string $preset, string $start, string $end): void
    {
        $tz  = new \DateTimeZone('Europe/Berlin');
        $now = new \DateTimeImmutable('2026-03-10 14:00', $tz);

        [$s, $e, $used] = DateRangePresets::resolve($preset, '', '', $tz, $now);

        $this->assertSame([$start, $end, $preset], [$s->format('Y-m-d'), $e->format('Y-m-d'), $used]);
    }

    public function testTodayFollowsTheAdministratorsTimeZone(): void
    {
        // 23:30 UTC on 9 March is already 10 March in Berlin.
        $now = new \DateTimeImmutable('2026-03-09 23:30', new \DateTimeZone('UTC'));

        [$s] = DateRangePresets::resolve('today', '', '', new \DateTimeZone('Europe/Berlin'), $now);

        $this->assertSame('2026-03-10', $s->format('Y-m-d'));
    }

    public function testCustomRangeIsValidatedOrderedAndCapped(): void
    {
        $tz = new \DateTimeZone('UTC');

        [$s, $e, $used] = DateRangePresets::resolve('custom', '2026-02-10', '2026-01-05', $tz);
        $this->assertSame(['2026-01-05', '2026-02-10', 'custom'], [$s->format('Y-m-d'), $e->format('Y-m-d'), $used]);

        [$s, $e] = DateRangePresets::resolve('custom', '2015-01-01', '2026-01-01', $tz);
        $this->assertSame(DateRangePresets::MAX_DAYS, (int) $s->diff($e)->days + 1);

        [, , $used] = DateRangePresets::resolve('custom', '2026-02-30', '2026-03-01', $tz);
        $this->assertSame('last30', $used, 'an impossible date falls back to the default range');

        [, , $used] = DateRangePresets::resolve('custom', '1 OR 1=1', '', $tz);
        $this->assertSame('last30', $used);
    }

    public function testUnknownPresetFallsBackToLast30Days(): void
    {
        [, , $used] = DateRangePresets::resolve('forever', '', '', new \DateTimeZone('UTC'));

        $this->assertSame('last30', $used);
    }

    public function testReportPeriods(): void
    {
        $tz  = new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('2026-03-10 09:00', $tz);

        $daily   = ReportBuilder::filterFor('daily', [], $tz, $now);
        $weekly  = ReportBuilder::filterFor('weekly', ['provider' => 'youtube', 'account' => '7', 'include_paid' => '1'], $tz, $now);
        $monthly = ReportBuilder::filterFor('monthly', [], $tz, $now);
        $custom  = ReportBuilder::filterFor('custom', ['from' => '2026-01-01', 'to' => '2026-01-31'], $tz, $now);

        $this->assertSame(['2026-03-09', '2026-03-09'], [$daily->startDate(), $daily->endDate()]);
        $this->assertSame(['2026-03-03', '2026-03-09'], [$weekly->startDate(), $weekly->endDate()]);
        $this->assertSame([['youtube'], [7], true], [$weekly->providers, $weekly->accountIds, $weekly->includePaid]);
        $this->assertSame(['2026-02-01', '2026-02-28'], [$monthly->startDate(), $monthly->endDate()]);
        $this->assertSame(31, $custom->days());
    }

    public function testFilterKeyIgnoresOrder(): void
    {
        $a = new AnalyticsFilter(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31'), ['x', 'facebook'], [3, 1]);
        $b = new AnalyticsFilter(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31'), ['facebook', 'x'], [1, 3]);
        $c = new AnalyticsFilter(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31'), ['facebook', 'x'], [1, 3], true);

        $this->assertSame($a->key(), $b->key());
        $this->assertNotSame($a->key(), $c->key());
    }
}
