<?php

/**
 * Writes dist/changelog.xml, the changelog Joomla shows under System > Update and System > Manage > Extensions,
 * from CHANGELOG.md.
 *
 * usage: php build/changelog-xml.php
 *
 * @license  GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

$document               = new DOMDocument('1.0', 'UTF-8');
$document->formatOutput = true;
$root                   = $document->appendChild($document->createElement('changelogs'));
$count                  = 0;

$add = static function (DOMNode $parent, string $name, string $text) use ($document): void {
    $parent->appendChild($document->createElement($name))->appendChild($document->createTextNode($text));
};

foreach (preg_split('/^## /m', (string) file_get_contents(\dirname(__DIR__) . '/CHANGELOG.md')) ?: [] as $section) {
    // Release candidates were never offered as an update.
    if (!preg_match('/^(\d+\.\d+\.\d+)\s/', $section, $match)) {
        continue;
    }

    $groups   = [];
    $security = false;

    foreach (\array_slice(explode("\n", $section), 1) as $line) {
        if (!str_starts_with($line, '- ')) {
            // A line of text above a list names its subject.
            $security = trim($line) === '' ? $security : str_starts_with($line, 'Security');

            continue;
        }

        $type = match (true) {
            $security                             => 'security',
            str_starts_with($line, '- **Fixed:**') => 'fix',
            default                               => 'change',
        };
        $text            = (string) preg_replace('/\[([^]]+)]\([^)]+\)/', '$1', substr($line, 2));
        $groups[$type][] = ucfirst(trim(str_replace(['**Fixed:** ', '**', '*', '`'], '', $text)));
    }

    if (!$groups) {
        continue;
    }

    $changelog = $root->appendChild($document->createElement('changelog'));
    $add($changelog, 'element', 'pkg_smanlaytics');
    $add($changelog, 'type', 'package');
    $add($changelog, 'version', $match[1]);

    foreach (['security', 'fix', 'change'] as $type) {
        if (isset($groups[$type])) {
            $list = $changelog->appendChild($document->createElement($type));

            foreach ($groups[$type] as $item) {
                $add($list, 'item', $item);
            }
        }
    }

    $count++;
}

$version = (string) simplexml_load_file(\dirname(__DIR__) . '/src/pkg_smanlaytics.xml')->version;

if (!str_contains((string) $document->saveXML(), '<version>' . $version . '</version>')) {
    fwrite(STDERR, "CHANGELOG.md has no list of changes for version $version\n");
    exit(1);
}

$target = \dirname(__DIR__) . '/dist/changelog.xml';
$document->save($target);
echo 'Wrote ' . $target . " with $count versions\n";
