<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_linkedinads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Smanlaytics\Plugin\Smanlaytics\Linkedinads\Extension\Linkedinads;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function () {
                $plugin = new Linkedinads((array) PluginHelper::getPlugin('smanlaytics', 'linkedinads'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
