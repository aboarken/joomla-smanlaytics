<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The administrator screens use Joomla's own icons, buttons and badge colours.
 */
final class AdminStyleTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../src/com_smanlaytics/admin';

    /**
     * @return iterable<string, array{string}>
     */
    public static function files(): iterable
    {
        foreach (['tmpl', 'layouts', 'src/View', 'src/Helper'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ADMIN . '/' . $folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    yield substr($file->getPathname(), \strlen(self::ADMIN) + 1) => [$file->getPathname()];
                }
            }
        }
    }

    #[DataProvider('files')]
    public function testIconsExistInJoomla(string $file): void
    {
        $css  = (string) file_get_contents(getenv('JOOMLA_ROOT') . '/media/system/css/joomla-fontawesome.css');
        $code = (string) file_get_contents($file);
        preg_match_all('/\bicon-[a-z][a-z-]*[a-z]\b/', $code, $used);
        preg_match_all("/'(fa-(?!brands|fw)[a-z][a-z-]*[a-z])'/", $code, $brands);

        foreach (array_unique($brands[1]) as $brand) {
            self::assertMatchesRegularExpression('/\\.' . $brand . '\\b/', $css, $brand . ' is not an icon Joomla ships');
        }

        preg_match_all("/function getTitleIcon\(\): string\s*\{\s*return '([a-z-]+)'/", $code, $titles);

        foreach (array_unique([...$used[0], ...array_map(static fn (string $name): string => 'icon-' . $name, $titles[1])]) as $icon) {
            self::assertMatchesRegularExpression('/\.' . $icon . ':{1,2}before/', $css, $icon . ' is not a Joomla icon');
        }

        self::assertNotSame('', $css);
    }

    #[DataProvider('files')]
    public function testButtonsAndBadgesAreReadableInBothModes(string $file): void
    {
        $code = (string) file_get_contents($file);

        self::assertStringNotContainsString('btn-outline-', $code, 'Outline buttons are unreadable in dark mode');
        self::assertStringNotContainsString('bg-info text-dark', $code, "Joomla's bg-info badge needs light text");
    }
}
