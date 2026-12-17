<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * An inclusive range of calendar days, in the platform's reporting time zone.
 *
 * @since  0.4.0
 */
final class DateRange
{
    public function __construct(
        public readonly \DateTimeImmutable $start,
        public readonly \DateTimeImmutable $end
    ) {
        if ($end < $start) {
            throw new \InvalidArgumentException('The end of a date range must not be before its start.');
        }
    }

    public static function fromStrings(string $start, string $end): self
    {
        return new self(new \DateTimeImmutable($start . ' 00:00:00'), new \DateTimeImmutable($end . ' 00:00:00'));
    }

    public function startDate(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function endDate(): string
    {
        return $this->end->format('Y-m-d');
    }

    public function days(): int
    {
        return (int) $this->start->diff($this->end)->days + 1;
    }
}
