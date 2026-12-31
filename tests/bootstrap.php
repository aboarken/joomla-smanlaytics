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

// Some tests compare days with the current one. Midnight falls on a full hour (or half or quarter) in every
// time zone, so a run that would cross one waits; the whole suite takes about a second.
$untilNextQuarter = 900 - time() % 900;

if ($untilNextQuarter < 10) {
    sleep($untilNextQuarter + 1);
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'Smanlaytics\\Tests\\';

    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
});
