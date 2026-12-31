<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\PlatformRepository;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\TokenStore;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyProvider;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\KeyRotation;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;
use Smanlaytics\Tests\Support\TestDatabase;

final class KeyRotationTest extends TestCase
{
    public function testEveryStoredValueIsReadableWithTheNewKeyAlone(): void
    {
        $db     = TestDatabase::create();
        $oldKey = new KeyProvider('old-site-secret-123');
        $newKey = new KeyProvider('new-site-secret-456');
        $old    = new TokenVault($oldKey);
        $now    = '2026-01-01 00:00:00';

        TestDatabase::insert($db, 'platforms', [
            'provider' => 'fake', 'client_secret_enc' => $old->encrypt('app-secret', PlatformRepository::secretContext('fake')),
            'params' => '{}', 'created' => $now, 'modified' => $now,
        ]);
        TestDatabase::insert($db, 'connections', ['id' => 1, 'provider' => 'fake', 'external_user_id' => 'User-A', 'created' => $now, 'modified' => $now]);
        TestDatabase::account($db, 5);

        $connection = TokenStore::connectionContext('fake', 'User-A');
        $account    = TokenStore::accountContext('fake', 'ext-5');
        $store      = new TokenStore($db, $old);
        $store->save(1, 0, $connection, new TokenSet('user-token', 'refresh-token'));
        $store->save(1, 5, $account, new TokenSet('page-token'));

        $this->assertSame(['changed' => 0, 'failed' => 4], (new KeyRotation($db, new TokenVault($newKey)))->run(), 'without the old key nothing is changed');

        $rotation = new KeyRotation($db, new TokenVault($newKey, [$oldKey]));
        $this->assertSame(4, $rotation->countOutdated());
        $this->assertSame(['changed' => 4, 'failed' => 0], $rotation->run());
        $this->assertSame(0, $rotation->countOutdated());

        $store = new TokenStore($db, new TokenVault($newKey));
        $this->assertSame('user-token', $store->load(1, 0, $connection)?->accessToken);
        $this->assertSame('refresh-token', $store->load(1, 0, $connection)?->refreshToken);
        $this->assertSame('page-token', $store->load(1, 5, $account)?->accessToken);
    }
}
