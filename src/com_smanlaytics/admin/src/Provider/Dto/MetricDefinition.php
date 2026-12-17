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
 * A metric a provider can deliver.
 *
 * Keys are either normalized ("core.views") when the platform's metric means the same as the
 * normalized one, or platform-specific ("youtube.subscribers_gained").
 *
 * @since  0.4.0
 */
final class MetricDefinition
{
    /**
     * @param   string  $key           Stored metric key.
     * @param   string  $sourceMetric  The platform's own metric name.
     * @param   string  $unit          count | seconds | percent
     */
    public function __construct(
        public readonly string $key,
        public readonly MetricKind $kind,
        public readonly string $sourceMetric,
        public readonly string $unit = 'count',
        public readonly string $origin = Capabilities::ORIGIN_ORGANIC
    ) {
    }

    public function isNormalized(): bool
    {
        return str_starts_with($this->key, 'core.');
    }
}
