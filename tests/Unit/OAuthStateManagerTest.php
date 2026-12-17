<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\InvalidStateException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\OAuthStateManager;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\PendingAuthorization;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\StateStorageInterface;

final class OAuthStateManagerTest extends TestCase
{
    private StateStorageInterface $storage;

    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        $this->storage = new class () implements StateStorageInterface {
            /** @var array<string, mixed> */
            public array $data = [];

            public function get(string $key): mixed
            {
                return $this->data[$key] ?? null;
            }

            public function set(string $key, mixed $value): void
            {
                $this->data[$key] = $value;
            }
        };
    }

    private function manager(): OAuthStateManager
    {
        return new OAuthStateManager($this->storage, fn (): int => $this->now);
    }

    public function testBeginAndConsume(): void
    {
        $pending = $this->manager()->begin('youtube', 42, PendingAuthorization::PURPOSE_REAUTHORIZE, 7);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $pending->state);
        $this->assertGreaterThanOrEqual(43, \strlen($pending->codeVerifier));

        $consumed = $this->manager()->consume($pending->state, 42);
        $this->assertSame('youtube', $consumed->provider);
        $this->assertSame($pending->codeVerifier, $consumed->codeVerifier);
        $this->assertSame(PendingAuthorization::PURPOSE_REAUTHORIZE, $consumed->purpose);
        $this->assertSame(7, $consumed->connectionId);
    }

    public function testStateCanBeUsedOnlyOnce(): void
    {
        $pending = $this->manager()->begin('youtube', 42);
        $this->manager()->consume($pending->state, 42);

        $this->expectException(InvalidStateException::class);
        $this->manager()->consume($pending->state, 42);
    }

    public function testStateIsBoundToTheUser(): void
    {
        $pending = $this->manager()->begin('youtube', 42);

        try {
            $this->manager()->consume($pending->state, 43);
            $this->fail('Another user must not complete the authorization.');
        } catch (InvalidStateException) {
            // Expected; the state is also burnt.
        }

        $this->expectException(InvalidStateException::class);
        $this->manager()->consume($pending->state, 42);
    }

    public function testExpiredStateIsRejected(): void
    {
        $pending    = $this->manager()->begin('youtube', 42);
        $this->now += OAuthStateManager::TTL_SECONDS + 1;

        $this->expectException(InvalidStateException::class);
        $this->manager()->consume($pending->state, 42);
    }

    public function testUnknownAndMalformedStatesAreRejected(): void
    {
        $this->manager()->begin('youtube', 42);

        foreach ([str_repeat('a', 64), '', '../../etc', str_repeat('Z', 64)] as $state) {
            try {
                $this->manager()->consume($state, 42);
                $this->fail('State ' . $state . ' must be rejected.');
            } catch (InvalidStateException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testOnlyTheNewestPendingAuthorizationsAreKept(): void
    {
        $states = [];

        for ($i = 0; $i < 7; $i++) {
            $this->now++;
            $states[] = $this->manager()->begin('youtube', 42)->state;
        }

        $this->assertCount(5, $this->storage->get('com_smanlaytics.oauth.pending'));

        $this->expectException(InvalidStateException::class);
        $this->manager()->consume($states[0], 42);
    }

    public function testPkceChallengeMatchesRfc7636Example(): void
    {
        // RFC 7636, Appendix B.
        $this->assertSame(
            'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
            OAuthStateManager::codeChallenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')
        );
    }

    public function testAnonymousUserCannotBegin(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->manager()->begin('youtube', 0);
    }
}
