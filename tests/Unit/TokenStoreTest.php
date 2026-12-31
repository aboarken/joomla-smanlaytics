<?php

/**
 * Tests of TokenStore.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\TokenStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\CryptoException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyProvider;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;
use Smanlaytics\Tests\Support\TestDatabase;

final class TokenStoreTest extends TestCase
{
    public function testATokenIsReplacedInPlaceAndStoredEncrypted(): void
    {
        $db    = TestDatabase::create();
        $store = new TokenStore($db, new TokenVault(new KeyProvider('test-site-secret')));
        $store->save(1, 0, 'ctx', new TokenSet('access-one', 'refresh-one', time() + 3600, ['a']));
        $id = TestDatabase::value($db, 'SELECT id FROM t_smanlaytics_tokens');

        $scopes = array_map(static fn (int $i): string => 'scope.number.' . $i, range(1, 300));
        $store->save(1, 0, 'ctx', new TokenSet('access-two', null, null, $scopes));

        // The same row: at no moment is the authorization without a token.
        $this->assertSame($id, TestDatabase::value($db, 'SELECT id FROM t_smanlaytics_tokens'));
        $this->assertSame(1, (int) TestDatabase::value($db, 'SELECT COUNT(*) FROM t_smanlaytics_tokens'));
        $this->assertSame(2048, (int) TestDatabase::value($db, 'SELECT LENGTH(scopes) FROM t_smanlaytics_tokens'));
        $this->assertStringNotContainsString('access-two', (string) TestDatabase::value($db, 'SELECT access_token_enc FROM t_smanlaytics_tokens'));

        $token = $store->load(1, 0, 'ctx');
        $this->assertSame('access-two', $token?->accessToken);
        $this->assertNull($token->refreshToken);
        $this->assertNull($token->expiresAt);
        $this->assertNull($store->load(1, 5, 'ctx'));
    }

    public function testATokenCannotBeMovedToAnotherAccount(): void
    {
        $store = new TokenStore(TestDatabase::create(), new TokenVault(new KeyProvider('test-site-secret')));
        $store->save(1, 0, 'account-a', new TokenSet('access'));

        $this->expectException(CryptoException::class);
        $store->load(1, 0, 'account-b');
    }
}
