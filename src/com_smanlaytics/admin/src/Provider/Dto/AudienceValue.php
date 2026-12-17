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
 * One cell of an audience breakdown, e.g. dimension "country", value "DE", metric "core.views".
 *
 * @since  0.4.0
 */
final class AudienceValue
{
    public function __construct(
        public readonly string $dimension,
        public readonly string $dimensionValue,
        public readonly string $metricKey,
        public readonly float $value
    ) {
    }
}
