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
 * A provider that explains, step by step, how to create its developer app.
 *
 * @since  1.1.2
 */
interface SetupGuideInterface
{
    /**
     * The steps up to copying the client ID and secret; the component adds saving, connecting and validating.
     * The texts belong in the language file of the plugin plg_smanlaytics_<provider key>.
     *
     * @return  list<\Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\SetupStep>
     */
    public function getSetupSteps(): array;
}
