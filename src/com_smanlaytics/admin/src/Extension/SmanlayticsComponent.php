<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Extension;

use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Psr\Container\ContainerInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderRegistry;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\PlatformRepository;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyRotation;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\ActivityLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\AuditLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\SyncService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Validation\AccountValidator;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Component class for com_smanlaytics. Gives the component's MVC classes typed access to the
 * services registered in services/provider.php.
 *
 * @since  0.2.0
 */
class SmanlayticsComponent extends MVCComponent implements BootableExtensionInterface
{
    private ?ContainerInterface $container = null;

    public function boot(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function getAccountService(): AccountService
    {
        return $this->service(AccountService::class);
    }

    public function getProviderRegistry(): ProviderRegistry
    {
        return $this->service(ProviderRegistry::class);
    }

    public function getPlatformRepository(): PlatformRepository
    {
        return $this->service(PlatformRepository::class);
    }

    public function getTokenVault(): TokenVault
    {
        return $this->service(TokenVault::class);
    }

    public function getKeyRotation(): KeyRotation
    {
        return $this->service(KeyRotation::class);
    }

    public function getActivityLogger(): ActivityLogger
    {
        return $this->service(ActivityLogger::class);
    }

    public function getAuditLogger(): AuditLogger
    {
        return $this->service(AuditLogger::class);
    }

    public function getSyncService(): SyncService
    {
        return $this->service(SyncService::class);
    }

    public function getAccountValidator(): AccountValidator
    {
        return $this->service(AccountValidator::class);
    }

    public function getAnalyticsService(): AnalyticsService
    {
        return $this->service(AnalyticsService::class);
    }

    /**
     * @template T of object
     *
     * @param   class-string<T>  $id
     *
     * @return  T
     */
    private function service(string $id): object
    {
        if ($this->container === null) {
            throw new \LogicException('The component has not been booted.');
        }

        $service = $this->container->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException('Service ' . $id . ' is not available.');
        }

        return $service;
    }
}
