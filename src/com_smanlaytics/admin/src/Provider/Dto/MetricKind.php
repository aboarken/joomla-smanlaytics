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
 * How values of a metric may be aggregated. Aggregation code must respect this, so that for
 * example reach (unique people) is never summed over days or platforms.
 *
 * @since  0.4.0
 */
enum MetricKind: string
{
    /** A level at a point in time (followers): take the latest value of a period, never sum over time. */
    case Gauge = 'gauge';

    /** An amount per day (views, likes): sum over time. */
    case Counter = 'counter';

    /** Unique people (reach): not summed over time. Totals across accounts add them and say so, because people can overlap. */
    case Unique = 'unique';

    /** An average or rate (average view duration): never summed; recompute from its parts. */
    case Ratio = 'ratio';
}
