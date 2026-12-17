<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Event;

use Joomla\Event\Event;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Dispatched to plugins in the "smanlaytics" group so that each can register its provider.
 *
 * Plugin usage:
 *   public static function getSubscribedEvents(): array
 *   {
 *       return [RegisterProvidersEvent::NAME => 'onRegisterProviders'];
 *   }
 *
 *   public function onRegisterProviders(RegisterProvidersEvent $event): void
 *   {
 *       $event->addProvider(new MyProvider());
 *   }
 *
 * @since  0.3.0
 */
class RegisterProvidersEvent extends Event
{
    public const NAME = 'onSmanlayticsRegisterProviders';

    /**
     * @var list<ProviderInterface>
     */
    private array $providers = [];

    public function __construct()
    {
        parent::__construct(self::NAME);
    }

    public function addProvider(ProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    /**
     * @return  list<ProviderInterface>
     */
    public function getProviders(): array
    {
        return $this->providers;
    }
}
