<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_task_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Smanlaytics\Plugin\Task\Smanlaytics\Extension\Smanlaytics;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            // Not Container::lazy(): Joomla 5.3 does not have it, and an error here stops all scheduled tasks of the site.
            static function () {
                $plugin = new Smanlaytics((array) PluginHelper::getPlugin('task', 'smanlaytics'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
