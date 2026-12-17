<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_facebook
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
use Smanlaytics\Plugin\Smanlaytics\Facebook\Extension\Facebook;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function () {
                $plugin = new Facebook((array) PluginHelper::getPlugin('smanlaytics', 'facebook'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
