<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Installer script for com_smanlaytics.
 *
 * Runs on every install and update, so it must never overwrite existing settings or data.
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class () implements InstallerScriptInterface, DatabaseAwareInterface {
                use DatabaseAwareTrait;

                /**
                 * Version installed before this update ('' on a fresh install).
                 */
                private string $previousVersion = '';

                /**
                 * Lowest supported versions. Form::addControlField() needs Joomla 5.3; APIs that came later
                 * are guarded (see docs/developer-guide.md). PHP 8.1 is Joomla 5's minimum.
                 */
                private const MINIMUM_PHP    = '8.1.0';
                private const MINIMUM_JOOMLA = '5.3.0';

                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $adapter): bool
                {
                    $this->disableActionLogging();

                    try {
                        Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                            ->createCacheController('output', ['defaultgroup' => 'com_smanlaytics'])->clean('com_smanlaytics');
                    } catch (\Throwable) {
                        // Cached figures expire by themselves.
                    }

                    return true;
                }

                /**
                 * Refuses to install on PHP or Joomla versions below the minimum, and older versions over newer
                 * ones. (Joomla 6's InstallerScriptTrait does the same, but Joomla 5 does not have it.)
                 */
                private function checkInstallable(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'uninstall') {
                        return true;
                    }

                    if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
                        Log::add(Text::sprintf('JLIB_INSTALLER_MINIMUM_PHP', self::MINIMUM_PHP), Log::WARNING, 'jerror');

                        return false;
                    }

                    if (version_compare(JVERSION, self::MINIMUM_JOOMLA, '<')) {
                        Log::add(Text::sprintf('JLIB_INSTALLER_MINIMUM_JOOMLA', self::MINIMUM_JOOMLA), Log::WARNING, 'jerror');

                        return false;
                    }

                    return $this->checkDowngrade($type, $adapter);
                }

                /**
                 * Refuses to install an older version over a newer one.
                 *
                 * The installed version is read from #__extensions. (Joomla 6's InstallerScriptTrait looks for the
                 * old manifest under a path that does not resolve for extensions installed from a package.)
                 */
                private function checkDowngrade(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'uninstall') {
                        return true;
                    }

                    $db      = $this->getDatabase();
                    $extType = 'component';
                    $element = 'com_smanlaytics';
                    $query   = $db->createQuery()
                        ->select($db->quoteName('manifest_cache'))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = :type')
                        ->where($db->quoteName('element') . ' = :element')
                        ->bind(':type', $extType)
                        ->bind(':element', $element);
                    $cache = (string) $db->setQuery($query)->loadResult();

                    if ($cache === '') {
                        return true;
                    }

                    $installed = (string) (json_decode($cache, true)['version'] ?? '');
                    $incoming  = (string) $adapter->getManifest()->version;

                    $this->previousVersion = $installed;

                    if ($installed !== '' && version_compare($installed, $incoming, '>')) {
                        Log::add(Text::sprintf('JLIB_INSTALLER_ERROR_DOWNGRADE', $installed, $incoming), Log::WARNING, 'jerror');

                        return false;
                    }

                    return true;
                }

                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    // Audit logging was added in 0.3.0: enable it on new installs and on the first update to 0.3.0 or later.
                    $upgradedFromOld = $type === 'update' && $this->previousVersion !== '' && version_compare($this->previousVersion, '0.3.0', '<');

                    if ($type === 'install' || $upgradedFromOld) {
                        $this->enableActionLogging();
                    }

                    return true;
                }

                /**
                 * Adds this component to the User Actions Log option "Events To Log".
                 * Administrators can remove it there; later updates do not add it again.
                 */
                private function enableActionLogging(): void
                {
                    $db      = $this->getDatabase();
                    $type    = 'component';
                    $element = 'com_actionlogs';
                    $query   = $db->createQuery()
                        ->select($db->quoteName(['extension_id', 'params']))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = :type')
                        ->where($db->quoteName('element') . ' = :element')
                        ->bind(':type', $type)
                        ->bind(':element', $element);
                    $row = $db->setQuery($query)->loadObject();

                    if (!$row) {
                        return;
                    }

                    $params = json_decode((string) $row->params, true);
                    $params = \is_array($params) ? $params : [];

                    // An unsaved com_actionlogs configuration uses the defaults from its config.xml.
                    $current = $params['loggable_extensions'] ?? $this->defaultLoggableExtensions();
                    $current = \is_array($current) ? $current : explode(',', (string) $current);

                    if (\in_array('com_smanlaytics', $current, true)) {
                        return;
                    }

                    $current[]                     = 'com_smanlaytics';
                    $params['loggable_extensions'] = array_values($current);
                    $encoded                       = json_encode($params);
                    $id                            = (int) $row->extension_id;

                    $query = $db->createQuery()
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('params') . ' = :params')
                        ->where($db->quoteName('extension_id') . ' = :id')
                        ->bind(':params', $encoded)
                        ->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
                    $db->setQuery($query)->execute();
                }

                /**
                 * Removes this component from "Events To Log" again.
                 */
                private function disableActionLogging(): void
                {
                    $db     = $this->getDatabase();
                    $where  = [
                        $db->quoteName('type') . ' = ' . $db->quote('component'),
                        $db->quoteName('element') . ' = ' . $db->quote('com_actionlogs'),
                    ];
                    $query  = $db->createQuery()->select($db->quoteName('params'))->from($db->quoteName('#__extensions'))->where($where);
                    $params = json_decode((string) $db->setQuery($query)->loadResult(), true);

                    if (!\is_array($params) || !\is_array($params['loggable_extensions'] ?? null)) {
                        return;
                    }

                    $params['loggable_extensions'] = array_values(array_diff($params['loggable_extensions'], ['com_smanlaytics']));
                    $query                         = $db->createQuery()
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
                        ->where($where);
                    $db->setQuery($query)->execute();
                }

                /**
                 * @return  list<string>
                 */
                private function defaultLoggableExtensions(): array
                {
                    $config = JPATH_ADMINISTRATOR . '/components/com_actionlogs/config.xml';
                    $xml    = is_file($config) ? simplexml_load_file($config) : false;

                    if ($xml) {
                        foreach ($xml->xpath('//field[@name="loggable_extensions"]') ?: [] as $field) {
                            return array_values(array_filter(array_map('trim', explode(',', (string) $field['default']))));
                        }
                    }

                    return [];
                }

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    if (!$this->checkInstallable($type, $adapter)) {
                        return false;
                    }

                    // Token encryption needs libsodium (native extension or the sodium_compat polyfill shipped with Joomla).
                    if ($type !== 'uninstall' && !\function_exists('sodium_crypto_secretbox')) {
                        Log::add(Text::_('COM_SMANLAYTICS_INSTALL_ERROR_SODIUM'), Log::WARNING, 'jerror');

                        return false;
                    }

                    return true;
                }
            }
        );
    }
};
