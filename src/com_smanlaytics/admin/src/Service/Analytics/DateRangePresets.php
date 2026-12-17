<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The date filters offered everywhere: today, yesterday, the last 7, 30 or 90 days, this month,
 * last month and a custom range. "Last N days" are the N complete days up to yesterday, because
 * platforms report a day only after it has ended.
 *
 * @since  0.10.0
 */
final class DateRangePresets
{
    public const PRESETS = ['today', 'yesterday', 'last7', 'last30', 'last90', 'this_month', 'last_month', 'custom'];

    /**
     * Longest custom range, in days.
     */
    public const MAX_DAYS = 1100;

    /**
     * @return  array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: string}  Start, end, preset actually used
     */
    public static function resolve(string $preset, string $from, string $to, \DateTimeZone $timezone, ?\DateTimeImmutable $now = null): array
    {
        $today = ($now ?? new \DateTimeImmutable('now', $timezone))->setTimezone($timezone)->setTime(0, 0);

        switch ($preset) {
            case 'today':
                return [$today, $today, $preset];

            case 'yesterday':
                $day = $today->modify('-1 day');

                return [$day, $day, $preset];

            case 'last7':
            case 'last30':
            case 'last90':
                $days = (int) substr($preset, 4);

                return [$today->modify('-' . $days . ' days'), $today->modify('-1 day'), $preset];

            case 'this_month':
                return [$today->modify('first day of this month'), $today, $preset];

            case 'last_month':
                $first = $today->modify('first day of last month');

                return [$first, $first->modify('last day of this month'), $preset];

            case 'custom':
                $start = self::parse($from, $timezone);
                $end   = self::parse($to, $timezone);

                if ($start !== null && $end !== null) {
                    if ($end < $start) {
                        [$start, $end] = [$end, $start];
                    }

                    if ((int) $start->diff($end)->days >= self::MAX_DAYS) {
                        $start = $end->modify('-' . (self::MAX_DAYS - 1) . ' days');
                    }

                    return [$start, $end, $preset];
                }
                break;
        }

        return [$today->modify('-30 days'), $today->modify('-1 day'), 'last30'];
    }

    private static function parse(string $value, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
