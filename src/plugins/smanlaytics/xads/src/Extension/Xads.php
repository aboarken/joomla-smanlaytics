<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_xads
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Xads\Extension;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Event\RegisterProvidersEvent;
use Smanlaytics\Plugin\Smanlaytics\Xads\Provider\XadsProvider;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Registers the Xads provider with Social Media Analytics.
 *
 * @since  0.6.0
 */
final class Xads extends CMSPlugin implements SubscriberInterface
{
    /**
     * @return  array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [RegisterProvidersEvent::NAME => 'onRegisterProviders'];
    }

    public function onRegisterProviders(RegisterProvidersEvent $event): void
    {
        $event->addProvider(new XadsProvider());
    }
}
