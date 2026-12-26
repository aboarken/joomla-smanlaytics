<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Tests\SetupDocs;

/**
 * Every bundled platform explains its setup, with texts and HTTPS links, and its document says the same.
 */
final class SetupGuideTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ProviderInterface}>
     */
    public static function providers(): iterable
    {
        foreach (SetupDocs::providers() as $key => $provider) {
            yield $key => [$key, $provider];
        }
    }

    #[DataProvider('providers')]
    public function testStepsHaveTextsAndLinks(string $key, ProviderInterface $provider): void
    {
        self::assertInstanceOf(SetupGuideInterface::class, $provider);

        $strings = SetupDocs::strings($key);
        $all     = '';
        $links   = 0;

        foreach ($provider->getSetupSteps() as $step) {
            self::assertArrayHasKey($step->text, $strings);
            self::assertNotSame('', trim($strings[$step->text]));
            self::assertSame(strip_tags($strings[$step->text]), $strings[$step->text]);
            $all .= $strings[$step->text];

            foreach ($step->links as $label => $url) {
                self::assertNotSame('', trim((string) $label));
                self::assertStringStartsWith('https://', $url);
                $links++;
            }
        }

        self::assertGreaterThan(0, $links);
        self::assertStringContainsString('OAuth Redirect URI', $all);
        self::assertCount(\count($provider->getSetupSteps()), preg_grep('/_SETUP_(\d+|SIGN_IN)$/', array_keys($strings)) ?: []);
    }

    /**
     * A language key defined twice silently replaces the first text on another screen.
     */
    public function testLanguageKeysAreUnique(): void
    {
        foreach (glob(\dirname(__DIR__, 2) . '/src/{com_smanlaytics/admin,plugins/*/*}/language/en-GB/*.ini', GLOB_BRACE) ?: [] as $file) {
            preg_match_all('/^([A-Z][A-Z0-9_]+)=/m', (string) file_get_contents($file), $keys);
            self::assertSame([], array_keys(array_filter(array_count_values($keys[1]), static fn (int $n): bool => $n > 1)), $file);
        }
    }

    /**
     * The permissions explained to the administrator are exactly the ones requested at sign-in.
     */
    #[DataProvider('providers')]
    public function testEveryRequestedPermissionIsExplained(string $key, ProviderInterface $provider): void
    {
        self::assertInstanceOf(SetupGuideInterface::class, $provider);

        $strings   = SetupDocs::strings($key);
        $explained = [];

        foreach ($provider->getSetupSteps() as $step) {
            foreach ($step->permissions as $permission => $why) {
                self::assertNotSame('', trim($strings[$why] ?? ''), $why);
                $explained[] = $permission;
            }

            if ($step->permissions) {
                self::assertNotSame('', trim($strings[$step->note] ?? ''), $step->text);
            }
        }

        self::assertNotEmpty($explained);

        // TikTok for Business has no scopes at sign-in: they are chosen in the app.
        if ($key !== 'tiktokads') {
            self::assertEqualsCanonicalizing($provider->getCapabilities()->scopes, $explained);
        }
    }

    #[DataProvider('providers')]
    public function testDocumentIsUpToDate(string $key, ProviderInterface $provider): void
    {
        self::assertStringEqualsFile(SetupDocs::file($key), SetupDocs::render($key, $provider), 'Run build/setup-docs.php');
    }

    /**
     * TikTok refuses a redirect URI with parameters and LinkedIn drops them.
     */
    public function testIntegrationGuideIsUpToDate(): void
    {
        self::assertSame(
            SetupDocs::renderGuide(),
            (string) @file_get_contents(SetupDocs::guideFile()),
            'Run: JOOMLA_ROOT=... php build/setup-docs.php'
        );
    }

    public function testPlatformsThatNeedARedirectUriWithoutQuery(): void
    {
        $static = array_filter(SetupDocs::providers(), static fn (ProviderInterface $p): bool => $p->getCapabilities()->staticRedirectUri);

        self::assertSame(['linkedin', 'linkedinads', 'tiktok', 'tiktokads'], array_keys($static));
    }
}
