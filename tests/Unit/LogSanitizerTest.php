<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;

final class LogSanitizerTest extends TestCase
{
    /**
     * @return  array<string, array{string, string}>
     */
    public static function secrets(): array
    {
        return [
            'bearer header'    => ['Authorization: Bearer ya29.a0AfH6SMBx-secret', 'ya29.a0AfH6SMBx-secret'],
            'query string'     => ['GET https://x.test/me?fields=id&access_token=EAAB123secret&x=1', 'EAAB123secret'],
            'form body'        => ['client_id=abc&client_secret=s3cr3t-value&code=authcode123', 's3cr3t-value'],
            'auth code'        => ['client_id=abc&code=authcode123&state=1', 'authcode123'],
            'json token'       => ['{"access_token":"tok-123","expires_in":3600}', 'tok-123'],
            'json secret'      => ['{"client_secret": "abc-secret"}', 'abc-secret'],
            'jwt'              => ['id token eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl here', 'eyJhbGciOiJIUzI1NiJ9'],
            'own ciphertext'   => ['value smv1.0a1b2c3d.QUJDREVGR0hJSktMTU5PUA== end', 'QUJDREVGR0hJSktMTU5PUA=='],
            'json auth_code'   => ['{"auth_code":"abcdef123"}', 'abcdef123'],
            'token in prose'   => ['Malformed access token EAABsbCS1iHgBAKz0ZCexample', 'EAABsbCS1iHgBAKz0ZCexample'],
            'refresh in text'  => ['refresh_token: "1//0gSecretRefresh"', '1//0gSecretRefresh'],
        ];
    }

    #[DataProvider('secrets')]
    public function testSecretsAreRemovedFromText(string $input, string $secret): void
    {
        $clean = (new LogSanitizer())->sanitizeText($input);

        $this->assertStringNotContainsString($secret, $clean);
        $this->assertStringContainsString(LogSanitizer::REDACTED, $clean);
    }

    public function testOrdinaryTextIsKept(): void
    {
        $text = 'HTTP 403 (insufficientPermissions): The caller does not have permission for channel UC_x0LDA4.';

        $this->assertSame($text, (new LogSanitizer())->sanitizeText($text));
    }

    public function testSecretKeysAreRemovedFromArrays(): void
    {
        $clean = (new LogSanitizer())->sanitizeArray([
            'endpoint' => 'https://api.test/v1',
            'headers'  => ['Authorization' => 'Bearer abc', 'Accept' => 'application/json'],
            'body'     => ['access_token' => 'abc', 'nested' => ['client_secret' => 'xyz', 'id' => 5]],
            'object'   => new \stdClass(),
        ]);

        $this->assertSame('https://api.test/v1', $clean['endpoint']);
        $this->assertSame(LogSanitizer::REDACTED, $clean['headers']['Authorization']);
        $this->assertSame('application/json', $clean['headers']['Accept']);
        $this->assertSame(LogSanitizer::REDACTED, $clean['body']['access_token']);
        $this->assertSame(LogSanitizer::REDACTED, $clean['body']['nested']['client_secret']);
        $this->assertSame(5, $clean['body']['nested']['id']);
        $this->assertSame('stdClass', $clean['object']);
    }

    public function testLongTextIsTruncated(): void
    {
        $clean = (new LogSanitizer())->sanitizeText(str_repeat('x', 2000), 100);

        $this->assertSame(100, mb_strlen($clean));
    }

    public function testOAuthCredentialsAreRedactedButNotProse(): void
    {
        $s = new LogSanitizer();

        $this->assertSame('The OAuth 2.0 client was not found.', $s->sanitizeText('The OAuth 2.0 client was not found.'));
        $this->assertSame('Expected OAuth 2 access token', $s->sanitizeText('Expected OAuth 2 access token'));
        $this->assertStringNotContainsString('ya29.a0AfH6SMBx1234567890', $s->sanitizeText('OAuth ya29.a0AfH6SMBx1234567890'));
        $this->assertStringNotContainsString('abc123', $s->sanitizeText('Authorization: OAuth oauth_consumer_key="abc123",oauth_token="xyz"'));
    }
}
