<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Account;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Outcome of a completed OAuth callback.
 *
 * @since  0.3.0
 */
final class AuthorizationResult
{
    public function __construct(
        public readonly int $connectionId,
        public readonly string $provider,
        public readonly int $pendingAccounts,
        public readonly int $updatedAccounts,
        public readonly bool $reauthorized
    ) {
    }
}
