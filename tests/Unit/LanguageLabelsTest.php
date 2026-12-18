<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\SyncService;

/**
 * Every status and job type the code stores is shown through a language key built from its value
 * (COM_SMANLAYTICS_STATUS_<VALUE>, COM_SMANLAYTICS_JOB_TYPE_<VALUE>), so each one needs a string.
 */
final class LanguageLabelsTest extends TestCase
{
    /** @var array<string, string>|null */
    private static ?array $strings = null;

    /**
     * @return array<string, string>
     */
    private static function strings(): array
    {
        if (self::$strings === null) {
            $file          = \dirname(__DIR__, 2) . '/src/com_smanlaytics/admin/language/en-GB/com_smanlaytics.ini';
            self::$strings = parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];
        }

        return self::$strings;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function storedValues(): iterable
    {
        foreach ([SyncService::class, AccountService::class] as $class) {
            foreach ((new \ReflectionClass($class))->getConstants() as $name => $value) {
                if (str_starts_with($name, 'STATUS_')) {
                    yield $class . '::' . $name => ['COM_SMANLAYTICS_STATUS_' . strtoupper((string) $value)];
                } elseif (str_starts_with($name, 'JOB_')) {
                    yield $class . '::' . $name => ['COM_SMANLAYTICS_JOB_TYPE_' . strtoupper((string) $value)];
                }
            }
        }
    }

    #[DataProvider('storedValues')]
    public function testStoredValueHasALabel(string $key): void
    {
        self::assertArrayHasKey($key, self::strings(), $key . ' is missing from com_smanlaytics.ini');
        self::assertNotSame('', trim(self::strings()[$key]));
    }
}
