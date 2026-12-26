<?php

/**
 * Writes the "Set it up, step by step" section of docs/providers/<platform>.md from the steps the
 * plugins show on the Configure screen, so that both always say the same.
 *
 * Usage: JOOMLA_ROOT=/path/to/joomla php build/setup-docs.php
 * tests/Unit/SetupGuideTest.php fails when the documents are out of date.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

require_once \dirname(__DIR__) . '/tests/bootstrap.php';

use Smanlaytics\Tests\SetupDocs;

foreach (SetupDocs::providers() as $key => $provider) {
    file_put_contents(SetupDocs::file($key), SetupDocs::render($key, $provider));
    echo $key, "\n";
}

file_put_contents(SetupDocs::guideFile(), SetupDocs::renderGuide());
echo "integration-guide\n";
