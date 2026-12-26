<?php

/**
 * PHPStan bootstrap: Joomla constants and the Joomla core autoloader.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

$joomlaRoot = getenv('JOOMLA_ROOT');

if (!$joomlaRoot || !is_file($joomlaRoot . '/libraries/vendor/autoload.php')) {
    fwrite(STDERR, "Set JOOMLA_ROOT to an extracted Joomla 6 package.\n");
    exit(1);
}

\define('_JEXEC', 1);
\define('JPATH_ROOT', $joomlaRoot);
\define('JPATH_BASE', $joomlaRoot . '/administrator');
\define('JPATH_ADMINISTRATOR', $joomlaRoot . '/administrator');
\define('JPATH_PLUGINS', $joomlaRoot . '/plugins');
\define('JVERSION', '6.0.0');

require_once $joomlaRoot . '/libraries/vendor/autoload.php';

// Component and plugin classes (PSR-4 per the manifest namespaces).
spl_autoload_register(static function (string $class): void {
    $map = [
        'Smanlaytics\\Component\\Smanlaytics\\Administrator\\' => '/src/com_smanlaytics/admin/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Youtube\\'           => '/src/plugins/smanlaytics/youtube/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Facebook\\'          => '/src/plugins/smanlaytics/facebook/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Instagram\\'         => '/src/plugins/smanlaytics/instagram/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Threads\\'           => '/src/plugins/smanlaytics/threads/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Xads\\'         => '/src/plugins/smanlaytics/xads/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Pinterestads\\' => '/src/plugins/smanlaytics/pinterestads/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Tiktokads\\'    => '/src/plugins/smanlaytics/tiktokads/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Linkedinads\\'  => '/src/plugins/smanlaytics/linkedinads/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Metaads\\'      => '/src/plugins/smanlaytics/metaads/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Googleads\\'    => '/src/plugins/smanlaytics/googleads/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Snapchat\\'     => '/src/plugins/smanlaytics/snapchat/src/',
        'Smanlaytics\\Plugin\\Task\\Smanlaytics\\'         => '/src/plugins/task/smanlaytics/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\X\\'            => '/src/plugins/smanlaytics/x/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Tiktok\\'       => '/src/plugins/smanlaytics/tiktok/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Pinterest\\'    => '/src/plugins/smanlaytics/pinterest/src/',
        'Smanlaytics\\Plugin\\Smanlaytics\\Linkedin\\'     => '/src/plugins/smanlaytics/linkedin/src/',
    ];

    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = \dirname(__DIR__) . $dir . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        }
    }
});

// Core component classes used by the extension (the CMS registers these at runtime).
spl_autoload_register(static function (string $class) use ($joomlaRoot): void {
    $map = [
        'Joomla\\Component\\Scheduler\\Administrator\\'  => '/administrator/components/com_scheduler/src/',
        'Joomla\\Component\\Actionlogs\\Administrator\\' => '/administrator/components/com_actionlogs/src/',
    ];

    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $joomlaRoot . $dir . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        }
    }
});
