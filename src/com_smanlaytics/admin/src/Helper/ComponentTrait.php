<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Helper;

use Joomla\CMS\Factory;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Access to the booted component (and through it, its services) from MVC classes.
 *
 * @since  0.3.0
 */
trait ComponentTrait
{
    protected function smanlaytics(): SmanlayticsComponent
    {
        $component = Factory::getApplication()->bootComponent('com_smanlaytics');

        if (!$component instanceof SmanlayticsComponent) {
            throw new \LogicException('com_smanlaytics is not available.');
        }

        return $component;
    }
}
