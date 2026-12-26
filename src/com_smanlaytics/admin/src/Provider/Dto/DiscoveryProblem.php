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
 * Why a sign-in offered no account.
 *
 * @since  1.1.4
 */
final class DiscoveryProblem
{
    /** Permissions were not granted; the details are their names. */
    public const PERMISSION = 'PERMISSION';

    /** The user may not view the statistics of the accounts found; the details are their names. */
    public const ROLE = 'ROLE';

    /** The accounts found have no linked account of this platform; the details are their names. */
    public const NOT_LINKED = 'NOT_LINKED';

    /**
     * @param   self::*       $reason
     * @param   list<string>  $details
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $details
    ) {
    }
}
