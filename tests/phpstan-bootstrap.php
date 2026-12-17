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
\define('JVERSION', '6.0.0');

require_once $joomlaRoot . '/libraries/vendor/autoload.php';

// Component classes (PSR-4 per the manifest namespace).
spl_autoload_register(static function (string $class): void {
    $prefix = 'Smanlaytics\\Component\\Smanlaytics\\Administrator\\';

    if (str_starts_with($class, $prefix)) {
        $file = \dirname(__DIR__) . '/src/com_smanlaytics/admin/src/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
});
