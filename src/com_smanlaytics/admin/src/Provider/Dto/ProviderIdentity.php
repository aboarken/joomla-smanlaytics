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
 * The platform user who granted access (the owner of an authorization).
 *
 * @since  0.3.0
 */
final class ProviderIdentity
{
    public function __construct(
        public readonly string $externalUserId,
        public readonly string $name = ''
    ) {
    }
}
