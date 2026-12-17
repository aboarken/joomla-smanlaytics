<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Smanlaytics\Component\Smanlaytics\Administrator\Event\RegisterProvidersEvent;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClientFactory;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\ActivityLogger;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Collects the providers registered by enabled "smanlaytics" plugins.
 *
 * @since  0.3.0
 */
final class ProviderRegistry
{
    /**
     * @var array<string, ProviderInterface>|null
     */
    private ?array $providers = null;

    public function __construct(
        private readonly CMSApplicationInterface $app,
        private readonly ApiClientFactory $clientFactory,
        private readonly ActivityLogger $logger
    ) {
    }

    /**
     * @return  array<string, ProviderInterface>
     */
    public function all(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }

        $this->providers = [];
        $dispatcher      = $this->app->getDispatcher();

        PluginHelper::importPlugin('smanlaytics', null, true, $dispatcher);

        $event = new RegisterProvidersEvent();
        $dispatcher->dispatch(RegisterProvidersEvent::NAME, $event);

        foreach ($event->getProviders() as $provider) {
            $key = $provider->getKey();

            if (!preg_match('/^[a-z0-9_]{1,50}$/', $key) || isset($this->providers[$key])) {
                $this->logger->warning('Ignored a provider with an invalid or duplicate key.', ['key' => $key, 'class' => $provider::class]);
                continue;
            }

            if ($provider instanceof HttpClientAwareInterface) {
                $provider->setApiClient($this->clientFactory->create($provider->getAllowedHosts()));
            }

            $this->providers[$key] = $provider;
        }

        ksort($this->providers);

        return $this->providers;
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /**
     * @throws  \OutOfBoundsException  If no enabled plugin provides this platform.
     */
    public function get(string $key): ProviderInterface
    {
        $all = $this->all();

        if (!isset($all[$key])) {
            throw new \OutOfBoundsException('No enabled provider plugin for platform "' . $key . '".');
        }

        return $all[$key];
    }
}
