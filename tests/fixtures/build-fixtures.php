<?php

/**
 * Builds test-only fixture packages into dist/fixtures/. These are never part of pkg_smanlaytics.
 *
 * Usage: php tests/fixtures/build-fixtures.php
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

$root = \dirname(__DIR__, 2);
$out  = $root . '/dist/fixtures';

if (!is_dir($out)) {
    mkdir($out, 0775, true);
}

$source = __DIR__ . '/plg_smanlaytics_stubprovider';
$target = $out . '/plg_smanlaytics_stubprovider.zip';
$zip    = new ZipArchive();
$zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE);

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    $zip->addFile($file->getPathname(), substr($file->getPathname(), \strlen($source) + 1));
}

$zip->close();

echo "Built $target\n";
