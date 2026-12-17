<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Minimal key/value storage for pending authorizations (the user's Joomla session in production).
 *
 * @since  0.3.0
 */
interface StateStorageInterface
{
    public function get(string $key): mixed;

    public function set(string $key, mixed $value): void;
}
