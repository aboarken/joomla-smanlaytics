<?php

/**
 * @package     Smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Installer\InstallerScriptTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Package installer script: stops installation early on unsupported PHP or Joomla versions,
 * before any child extension is installed.
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class () implements InstallerScriptInterface, DatabaseAwareInterface {
                use DatabaseAwareTrait;
                use InstallerScriptTrait {
                    preflight as private traitPreflight;
                }

                public function __construct()
                {
                    // The trait declares these properties without defaults, so they are set here.
                    $this->minimumPhp    = '8.3.0';
                    $this->minimumJoomla = '6.0.0';
                }

                /**
                 * Provider plugins shipped in this package.
                 */
                private const BUNDLED_PLUGINS = ['youtube', 'facebook', 'instagram', 'threads', 'linkedin', 'pinterest', 'tiktok', 'x'];

                /**
                 * Bundled plugins that were already installed before this install/update.
                 *
                 * @var list<string>
                 */
                private array $existingPlugins = [];

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    if (!$this->traitPreflight($type, $adapter)) {
                        return false;
                    }

                    if ($type !== 'uninstall') {
                        $this->existingPlugins = $this->installedPlugins();
                    }

                    return true;
                }

                /**
                 * Joomla installs plugins disabled. A bundled provider plugin is enabled the first time it is
                 * installed (it does nothing until credentials are entered); afterwards the administrator's
                 * choice is kept.
                 */
                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    $this->removeFiles();

                    if ($type === 'uninstall') {
                        return true;
                    }

                    $new = array_values(array_diff(self::BUNDLED_PLUGINS, $this->existingPlugins));

                    if (!$new) {
                        return true;
                    }

                    $db      = $this->getDatabase();
                    $extType = 'plugin';
                    $folder  = 'smanlaytics';
                    $query   = $db->createQuery()
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('enabled') . ' = 1')
                        ->where($db->quoteName('type') . ' = :type')
                        ->where($db->quoteName('folder') . ' = :folder')
                        ->whereIn($db->quoteName('element'), $new, ParameterType::STRING)
                        ->bind(':type', $extType)
                        ->bind(':folder', $folder);
                    $db->setQuery($query)->execute();

                    return true;
                }

                /**
                 * @return  list<string>
                 */
                private function installedPlugins(): array
                {
                    $db      = $this->getDatabase();
                    $extType = 'plugin';
                    $folder  = 'smanlaytics';
                    $query   = $db->createQuery()
                        ->select($db->quoteName('element'))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = :type')
                        ->where($db->quoteName('folder') . ' = :folder')
                        ->whereIn($db->quoteName('element'), self::BUNDLED_PLUGINS, ParameterType::STRING)
                        ->bind(':type', $extType)
                        ->bind(':folder', $folder);

                    return array_values(array_map('strval', $db->setQuery($query)->loadColumn()));
                }

                /**
                 * Refuses to install an older version over a newer one.
                 *
                 * Replaces InstallerScriptTrait::checkDowngrade(), which looks for the old manifest under a
                 * path that does not resolve when the extension is installed from a package, so it never
                 * detected a downgrade. The installed version is read from #__extensions instead.
                 */
                protected function checkDowngrade(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'uninstall') {
                        return true;
                    }

                    $db      = $this->getDatabase();
                    $extType = 'package';
                    $element = 'pkg_smanlaytics';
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

                    if ($installed !== '' && version_compare($installed, $incoming, '>')) {
                        Log::add(Text::_('JLIB_INSTALLER_ERROR_DOWNGRADE'), Log::WARNING, 'jerror');

                        return false;
                    }

                    return true;
                }
            }
        );
    }
};
