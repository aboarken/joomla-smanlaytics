<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\CryptoException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyProvider;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;

final class TokenVaultTest extends TestCase
{
    private const SECRET = 'aB3dEfGh1JkLmN0p';

    private function vault(string $secret = self::SECRET): TokenVault
    {
        return new TokenVault(new KeyProvider($secret));
    }

    public function testRoundTrip(): void
    {
        $vault = $this->vault();
        $enc   = $vault->encrypt('access-token-value', 'token|youtube|account|UC1|access');

        $this->assertSame('access-token-value', $vault->decrypt($enc, 'token|youtube|account|UC1|access'));
    }

    public function testValuesOfAnEarlierKeyStayReadableUntilTheyAreEncryptedAgain(): void
    {
        $old   = $this->vault();
        $value = $old->encrypt('token', 'ctx');
        $new   = new TokenVault(new KeyProvider('another-site-secret-1'), [new KeyProvider(self::SECRET, '/missing.key'), new KeyProvider(self::SECRET)]);

        $this->assertFalse($new->isCurrent($value));
        $this->assertSame('token', $new->decrypt($value, 'ctx'));

        $again = $new->encrypt($new->decrypt($value, 'ctx'), 'ctx');
        $this->assertTrue($new->isCurrent($again));
        $this->expectExceptionCode(CryptoException::KEY_MISMATCH);
        $old->decrypt($again, 'ctx');
    }

    public function testCiphertextDoesNotContainPlaintextAndUsesFreshNonces(): void
    {
        $vault = $this->vault();
        $a     = $vault->encrypt('secret-value-123', 'ctx');
        $b     = $vault->encrypt('secret-value-123', 'ctx');

        $this->assertStringNotContainsString('secret-value-123', $a);
        $this->assertStringNotContainsString(base64_encode('secret-value-123'), $a);
        $this->assertNotSame($a, $b);
        $this->assertMatchesRegularExpression('/^smv1\.[a-f0-9]{8}\./', $a);
    }

    public function testCiphertextIsBoundToItsContext(): void
    {
        $vault = $this->vault();
        $enc   = $vault->encrypt('token', 'token|facebook|account|PAGE_A|access');

        $this->expectException(CryptoException::class);
        $this->expectExceptionCode(CryptoException::INVALID_PAYLOAD);
        $vault->decrypt($enc, 'token|facebook|account|PAGE_B|access');
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $vault        = $this->vault();
        $enc          = $vault->encrypt('token', 'ctx');
        [$v, $k, $b]  = explode('.', $enc);
        $raw          = base64_decode($b);
        $raw[30]      = \chr(\ord($raw[30]) ^ 1);

        $this->expectException(CryptoException::class);
        $vault->decrypt($v . '.' . $k . '.' . base64_encode($raw), 'ctx');
    }

    public function testChangedSiteSecretIsReportedAsKeyMismatch(): void
    {
        $enc = $this->vault()->encrypt('token', 'ctx');

        $this->expectException(CryptoException::class);
        $this->expectExceptionCode(CryptoException::KEY_MISMATCH);
        $this->vault('ZZZZZZZZZZZZZZZZ')->decrypt($enc, 'ctx');
    }

    public function testShortSiteSecretIsRefused(): void
    {
        $this->expectException(CryptoException::class);
        $this->expectExceptionCode(CryptoException::KEY_UNAVAILABLE);
        $this->vault('short')->encrypt('x', 'ctx');
    }

    public function testKeyFileOutsideWebRootIsUsed(): void
    {
        $dir     = sys_get_temp_dir() . '/smv-' . bin2hex(random_bytes(4));
        $webRoot = $dir . '/public';
        mkdir($webRoot, 0700, true);
        file_put_contents($dir . '/key', base64_encode(random_bytes(32)));

        try {
            $vault = new TokenVault(new KeyProvider(self::SECRET, $dir . '/key', $webRoot));
            $enc   = $vault->encrypt('value', 'ctx');
            $this->assertSame('value', $vault->decrypt($enc, 'ctx'));

            // The site secret alone cannot decrypt it.
            $this->expectException(CryptoException::class);
            $this->vault()->decrypt($enc, 'ctx');
        } finally {
            unlink($dir . '/key');
            rmdir($webRoot);
            rmdir($dir);
        }
    }

    public function testKeyFileInsideWebRootIsRefused(): void
    {
        $dir = sys_get_temp_dir() . '/smv-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        file_put_contents($dir . '/key', base64_encode(random_bytes(32)));

        try {
            $this->expectException(CryptoException::class);
            $this->expectExceptionCode(CryptoException::KEY_UNAVAILABLE);
            (new KeyProvider(self::SECRET, $dir . '/key', $dir))->getMasterKey();
        } finally {
            unlink($dir . '/key');
            rmdir($dir);
        }
    }

    public function testKeyFileWithWrongLengthIsRefused(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'smv');
        file_put_contents($file, base64_encode(random_bytes(16)));

        try {
            $this->expectException(CryptoException::class);
            (new KeyProvider(self::SECRET, $file))->getMasterKey();
        } finally {
            unlink($file);
        }
    }
}
