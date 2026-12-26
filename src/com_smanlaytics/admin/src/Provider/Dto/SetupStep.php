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
     * @param   array<string, string>  $permissions  Permission, as the platform names it => language key of what it is for.
     * @param   string                 $note         Language key of what to leave out or to know about the permissions.
     * @param   bool  $atSignIn  Happens on the platform while connecting the account, after the credentials are saved.
     */
    public function __construct(
        public readonly string $text,
        public readonly array $links = [],
        public readonly array $permissions = [],
        public readonly string $note = '',
        public readonly bool $atSignIn = false
    ) {
    }
}
