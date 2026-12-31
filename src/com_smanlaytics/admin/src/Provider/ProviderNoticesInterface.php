<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Optional: a platform that reports what it had to leave out (a withdrawn metric, a deleted post)
 * while the rest of the data was read. The notices go to the log.
 *
 * @since  1.1.11
 */
interface ProviderNoticesInterface
{
    /**
     * Notices collected since the last call. Taking them empties the list.
     *
     * @return  list<string>
     */
    public function takeNotices(): array;
}
