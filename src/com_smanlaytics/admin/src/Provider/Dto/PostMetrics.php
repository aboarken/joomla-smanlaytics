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
 * Lifetime metric values of one content item, as reported now.
 *
 * @since  0.4.0
 */
final class PostMetrics
{
    /**
     * @param   array<string, float>  $values  Metric key => lifetime value.
     */
    public function __construct(
        public readonly string $externalId,
        public readonly array $values
    ) {
    }
}
