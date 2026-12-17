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
 * What a dashboard, chart or report looks at: a date range (whole days, inclusive), optionally
 * limited to platforms and accounts, with or without paid (advertising) data.
 *
 * @since  0.10.0
 */
final class AnalyticsFilter
{
    /**
     * @param   list<string>  $providers   Empty: all platforms.
     * @param   list<int>     $accountIds  Empty: all accounts.
     */
    public function __construct(
        public readonly \DateTimeImmutable $start,
        public readonly \DateTimeImmutable $end,
        public readonly array $providers = [],
        public readonly array $accountIds = [],
        public readonly bool $includePaid = false,
        public readonly string $preset = 'custom'
    ) {
        if ($end < $start) {
            throw new \InvalidArgumentException('The end of the range must not be before its start.');
        }
    }

    public function startDate(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function endDate(): string
    {
        return $this->end->format('Y-m-d');
    }

    /**
     * Number of days in the range.
     */
    public function days(): int
    {
        return (int) $this->start->diff($this->end)->days + 1;
    }

    /**
     * Stable identifier of the filter, for caching.
     */
    public function key(): string
    {
        $providers = $this->providers;
        $accounts  = $this->accountIds;
        sort($providers);
        sort($accounts);

        return sha1(json_encode([$this->startDate(), $this->endDate(), $providers, $accounts, $this->includePaid]) ?: '');
    }
}
