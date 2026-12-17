<?php

/**
 * Builds dist/pkg_smanlaytics.zip from src/.
 *
 * Usage: php build/build.php
 *
 * Each child extension (src/com_*, src/plugins/<group>/<element>) is zipped on its own and
 * placed in the package's packages/ folder, as listed in src/pkg_smanlaytics.xml.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

$root = \dirname(__DIR__);
$src  = $root . '/src';
$dist = $root . '/dist';

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "The PHP zip extension is required.\n");
    exit(1);
}

$pkgManifest = simplexml_load_file($src . '/pkg_smanlaytics.xml');
$version     = (string) $pkgManifest->version;

/**
 * Child extensions: zip name => source directory, taken from the package manifest.
 */
$children = [];

foreach ($pkgManifest->files->file as $file) {
    $zipName = (string) $file;
    $type    = (string) $file['type'];
    $id      = (string) $file['id'];

    $dir = match ($type) {
        'component' => $src . '/' . $id,
        // For plugins the id is the plugin element (Joomla uses it to find the plugin on uninstall).
        'plugin'    => $src . '/plugins/' . $file['group'] . '/' . $id,
        default     => throw new RuntimeException("Unsupported child type $type"),
    };

    if (!is_dir($dir)) {
        fwrite(STDERR, "Missing source directory for $id: $dir\n");
        exit(1);
    }

    // Every child manifest must carry the package version.
    $manifests = glob($dir . '/*.xml') ?: [];
    $childVer  = null;

    foreach ($manifests as $manifestFile) {
        $xml = simplexml_load_file($manifestFile);

        if ($xml !== false && $xml->getName() === 'extension') {
            $childVer = (string) $xml->version;
        }
    }

    if ($childVer !== $version) {
        fwrite(STDERR, "Version mismatch: $id is " . var_export($childVer, true) . ", package is $version\n");
        exit(1);
    }

    $children[$zipName] = $dir;
}

/**
 * Add a directory tree to an archive in a stable order.
 */
function addTree(ZipArchive $zip, string $dir, string $prefix = ''): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $paths = [];

    foreach ($iterator as $item) {
        $paths[] = $item->getPathname();
    }

    sort($paths);

    foreach ($paths as $path) {
        $relative = $prefix . str_replace('\\', '/', substr($path, \strlen($dir) + 1));

        if (is_dir($path)) {
            $zip->addEmptyDir($relative);
        } else {
            $zip->addFile($path, $relative);
        }
    }
}

if (!is_dir($dist) && !mkdir($dist, 0775, true)) {
    fwrite(STDERR, "Cannot create $dist\n");
    exit(1);
}

$tmp = sys_get_temp_dir() . '/smanlaytics-build-' . bin2hex(random_bytes(4));
mkdir($tmp);

foreach ($children as $zipName => $dir) {
    $zip = new ZipArchive();
    $zip->open($tmp . '/' . $zipName, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    addTree($zip, $dir);
    $zip->close();
}

$target = $dist . '/pkg_smanlaytics.zip';
$zip    = new ZipArchive();
$zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFile($src . '/pkg_smanlaytics.xml', 'pkg_smanlaytics.xml');
$zip->addFile($src . '/script.php', 'script.php');
addTree($zip, $src . '/language', 'language/');
$zip->addEmptyDir('packages');

foreach (array_keys($children) as $zipName) {
    $zip->addFile($tmp . '/' . $zipName, 'packages/' . $zipName);
}

$zip->addFile($root . '/LICENSE', 'LICENSE.txt');
$zip->close();

foreach (array_keys($children) as $zipName) {
    unlink($tmp . '/' . $zipName);
}

rmdir($tmp);

printf("Built %s (version %s, %d bytes)\n", $target, $version, filesize($target));
