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
 * A provider that needs non-secret settings besides the client ID and secret.
 *
 * @since  1.1.0
 */
interface SettingsFormInterface
{
    /**
     * Joomla form XML: <form><fields name="settings"><fieldset name="settings">…</fieldset></fields></form>.
     * The values arrive in AppCredentials::$settings.
     */
    public function getSettingsForm(): string;
}
