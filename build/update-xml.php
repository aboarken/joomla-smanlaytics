<?php

/**
 * Writes dist/update.xml, the file Joomla's updater reads (see <updateservers> in src/pkg_smanlaytics.xml).
 *
 * Usage: php build/update-xml.php <package.zip> <download URL> [info URL]
 *
 * The release workflow attaches the result to every release. The manifest points to the file of the
 * latest full release, so publishing a release is all that is needed to offer it to sites.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

[, $zip, $download] = $argv + [null, '', ''];
$info               = $argv[3] ?? '';

if (!is_file((string) $zip) || !str_starts_with((string) $download, 'https://')) {
    fwrite(STDERR, "Usage: php build/update-xml.php <package.zip> <https download URL> [info URL]\n");
    exit(1);
}

$archive = new ZipArchive();

if ($archive->open($zip) !== true || ($manifest = simplexml_load_string((string) $archive->getFromName('pkg_smanlaytics.xml'))) === false) {
    fwrite(STDERR, "Not a pkg_smanlaytics package: $zip\n");
    exit(1);
}

$document               = new DOMDocument('1.0', 'UTF-8');
$document->formatOutput = true;
$update                 = $document->appendChild($document->createElement('updates'))->appendChild($document->createElement('update'));

$add = static function (DOMNode $parent, string $name, string $text = '', array $attributes = []) use ($document): DOMElement {
    $element = $document->createElement($name);
    $element->appendChild($document->createTextNode($text));

    foreach ($attributes as $key => $value) {
        $element->setAttribute($key, $value);
    }

    $parent->appendChild($element);

    return $element;
};

$add($update, 'name', 'Social Media Analytics');
$add($update, 'description', 'Organic and paid social media analytics in the Joomla administrator');
$add($update, 'element', 'pkg_smanlaytics');
$add($update, 'type', 'package');
$add($update, 'client', 'site');
$add($update, 'version', (string) $manifest->version);

if ($info !== '') {
    $add($update, 'infourl', $info, ['title' => 'Social Media Analytics ' . $manifest->version]);
}

$add($add($update, 'downloads'), 'downloadurl', $download, ['type' => 'full', 'format' => 'zip']);
$add($add($update, 'tags'), 'tag', 'stable');
$add($update, 'changelogurl', 'https://github.com/aboarken/joomla-smanlaytics/releases/latest/download/changelog.xml');
$add($update, 'maintainer', 'Smanlaytics Project');
$add($update, 'maintainerurl', 'https://github.com/aboarken/joomla-smanlaytics');
// Same limits as the installer scripts: Joomla 5.3 or later 5.x, and Joomla 6; PHP 8.1.
$add($update, 'targetplatform', '', ['name' => 'joomla', 'version' => '(5\.([3-9]|[1-9][0-9])|6\.[0-9]+)']);
$add($update, 'php_minimum', '8.1.0');
$add($update, 'sha256', hash_file('sha256', $zip));
$add($update, 'sha512', hash_file('sha512', $zip));

$target = \dirname(__DIR__) . '/dist/update.xml';
$document->save($target);
echo 'Wrote ' . $target . ' for version ' . $manifest->version . "\n";
