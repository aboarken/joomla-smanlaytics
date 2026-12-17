<?php

/**
 * TEST FIXTURE ONLY - not part of the distributed package.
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
use Smanlaytics\Plugin\Smanlaytics\Stubprovider\Extension\Stubprovider;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function () {
                $plugin = new Stubprovider((array) PluginHelper::getPlugin('smanlaytics', 'stubprovider'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
