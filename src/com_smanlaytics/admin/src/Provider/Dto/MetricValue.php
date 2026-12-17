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
 * One value of one metric for one day.
 *
 * @since  0.4.0
 */
final class MetricValue
{
    public function __construct(
        public readonly string $key,
        public readonly string $date,
        public readonly float $value,
        public readonly MetricKind $kind,
        public readonly string $sourceMetric,
        public readonly string $origin = Capabilities::ORIGIN_ORGANIC
    ) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new \InvalidArgumentException('Metric dates must be Y-m-d.');
        }
    }
}
