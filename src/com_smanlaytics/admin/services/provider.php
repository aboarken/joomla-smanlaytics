<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderRegistry;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\PlatformRepository;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\TokenStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyProvider;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyRotation;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClientFactory;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\ActivityLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\AuditLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\OAuthStateManager;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\MetricStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Validation\AccountValidator;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\RateLimitStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\SyncService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\SessionStateStorage;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new MVCFactory('\\Smanlaytics\\Component\\Smanlaytics'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Smanlaytics\\Component\\Smanlaytics'));

        $params = static fn () => ComponentHelper::getParams('com_smanlaytics');
        $app    = static fn (): CMSApplicationInterface => Factory::getApplication();

        $container->share(LogSanitizer::class, static fn () => new LogSanitizer());

        $container->share(
            ActivityLogger::class,
            static fn (Container $c) => new ActivityLogger(
                $c->get(DatabaseInterface::class),
                $c->get(LogSanitizer::class),
                (bool) $params()->get('debug_logging', 0)
            )
        );

        $container->share(AuditLogger::class, static fn () => new AuditLogger($app()));

        $container->share(
            KeyProvider::class,
            static fn () => new KeyProvider((string) $app()->get('secret', ''), trim((string) $params()->get('key_file', '')), JPATH_ROOT)
        );

        $container->share(TokenVault::class, static function (Container $c) use ($app, $params): TokenVault {
            $secret   = (string) $app()->get('secret', '');
            $oldFile  = trim((string) $params()->get('key_file_previous', ''));
            $previous = [];

            // With a key file, values from before it are still encrypted with the key of the site secret.
            if (trim((string) $params()->get('key_file', '')) !== '') {
                $previous[] = new KeyProvider($secret);
            }

            if ($oldFile !== '') {
                $previous[] = new KeyProvider($secret, $oldFile, JPATH_ROOT);
            }

            return new TokenVault($c->get(KeyProvider::class), $previous);
        });

        $container->share(
            KeyRotation::class,
            static fn (Container $c) => new KeyRotation($c->get(DatabaseInterface::class), $c->get(TokenVault::class))
        );

        $container->share(
            ApiClientFactory::class,
            static fn (Container $c) => new ApiClientFactory($c->get(LogSanitizer::class), max(5, (int) $params()->get('http_timeout', 30)))
        );

        $container->share(
            ProviderRegistry::class,
            static fn (Container $c) => new ProviderRegistry($app(), $c->get(ApiClientFactory::class), $c->get(ActivityLogger::class))
        );

        $container->share(
            OAuthStateManager::class,
            static function () use ($app) {
                $application = $app();

                if (!$application instanceof CMSWebApplicationInterface) {
                    throw new \LogicException('OAuth authorization requires a web application with a session.');
                }

                return new OAuthStateManager(new SessionStateStorage($application->getSession()));
            }
        );

        $container->share(
            PlatformRepository::class,
            static fn (Container $c) => new PlatformRepository(
                $c->get(DatabaseInterface::class),
                $c->get(TokenVault::class),
                Uri::root()
            )
        );

        $container->share(
            TokenStore::class,
            static fn (Container $c) => new TokenStore($c->get(DatabaseInterface::class), $c->get(TokenVault::class))
        );

        $container->share(
            AccountService::class,
            static fn (Container $c) => new AccountService(
                $c->get(DatabaseInterface::class),
                $c->get(ProviderRegistry::class),
                $c->get(PlatformRepository::class),
                $c->get(TokenStore::class),
                static fn (): OAuthStateManager => $c->get(OAuthStateManager::class),
                $c->get(ActivityLogger::class),
                $c->get(AuditLogger::class)
            )
        );

        $container->share(MetricStore::class, static fn (Container $c) => new MetricStore($c->get(DatabaseInterface::class)));
        $container->share(RateLimitStore::class, static fn (Container $c) => new RateLimitStore($c->get(DatabaseInterface::class)));

        $container->share(
            AccountValidator::class,
            static fn (Container $c) => new AccountValidator($c->get(AccountService::class), $c->get(LogSanitizer::class))
        );

        $container->share(
            AnalyticsService::class,
            static function (Container $c) use ($params): AnalyticsService {
                $db      = $c->get(DatabaseInterface::class);
                $minutes = (int) $params()->get('cache_minutes', 15);

                if ($minutes <= 0) {
                    return new AnalyticsService($db);
                }

                $cache = $c->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
                    'defaultgroup' => 'com_smanlaytics',
                    'lifetime'     => $minutes,
                    'caching'      => true,
                ]);

                return new AnalyticsService(
                    $db,
                    static fn (string $id): mixed => $cache->get($id),
                    static fn (string $id, string $data): mixed => $cache->store($data, $id),
                    static fn (): mixed => $cache->clean('com_smanlaytics')
                );
            }
        );

        $container->share(
            SyncService::class,
            static fn (Container $c) => new SyncService(
                $c->get(DatabaseInterface::class),
                $c->get(AccountService::class),
                $c->get(MetricStore::class),
                $c->get(RateLimitStore::class),
                $c->get(ActivityLogger::class),
                $c->get(ProviderRegistry::class),
                $params(),
                static fn () => $c->get(AnalyticsService::class)->flush()
            )
        );

        $container->set(
            ComponentInterface::class,
            function (Container $container) {
                $component = new SmanlayticsComponent($container->get(ComponentDispatcherFactoryInterface::class));
                $component->setMVCFactory($container->get(MVCFactoryInterface::class));

                return $component;
            }
        );
    }
};
