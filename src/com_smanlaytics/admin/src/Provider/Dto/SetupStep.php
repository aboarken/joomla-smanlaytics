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
 * One step of a platform's setup instructions.
 *
 * @since  1.1.2
 */
final class SetupStep
{
    /**
     * @param   string                 $text   Language key of the instruction (plain text).
     * @param   array<string, string>  $links  Page name => HTTPS address, on the platform's own sites.
     */
    public function __construct(
        public readonly string $text,
        public readonly array $links = []
    ) {
    }
}
