<?php

/**
 * PHPUnit bootstrap: Joomla constants, the Joomla core autoloader and the component classes.
 *
 * Set JOOMLA_ROOT to an extracted Joomla 6 package.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

require __DIR__ . '/phpstan-bootstrap.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Smanlaytics\\Tests\\';

    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
});
