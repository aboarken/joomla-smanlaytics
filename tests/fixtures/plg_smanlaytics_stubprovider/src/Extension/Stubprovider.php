<?php

/**
 * TEST FIXTURE ONLY - not part of the distributed package.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Stubprovider\Extension;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Event\RegisterProvidersEvent;
use Smanlaytics\Plugin\Smanlaytics\Stubprovider\Provider\StubOAuthProvider;

\defined('_JEXEC') or die;

final class Stubprovider extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [RegisterProvidersEvent::NAME => 'onRegisterProviders'];
    }

    public function onRegisterProviders(RegisterProvidersEvent $event): void
    {
        $event->addProvider(new StubOAuthProvider());
    }
}
