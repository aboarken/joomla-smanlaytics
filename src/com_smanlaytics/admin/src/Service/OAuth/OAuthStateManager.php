<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Creates and validates OAuth "state" values and PKCE verifiers.
 *
 * - state: 256 random bits, single use, bound to the Joomla user who started the flow, 10 minute lifetime.
 * - PKCE: RFC 7636 S256 code challenge.
 * - At most MAX_PENDING authorizations are kept per session; the oldest are dropped.
 *
 * @since  0.3.0
 */
final class OAuthStateManager
{
    public const TTL_SECONDS = 600;

    private const MAX_PENDING = 5;

    private const STORAGE_KEY = 'com_smanlaytics.oauth.pending';

    /**
     * @var \Closure(): int
     */
    private \Closure $clock;

    /**
     * @param   ?\Closure(): int  $clock  Returns the current Unix time (injectable for tests).
     */
    public function __construct(private readonly StateStorageInterface $storage, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function begin(
        string $provider,
        int $userId,
        string $purpose = PendingAuthorization::PURPOSE_CONNECT,
        int $connectionId = 0
    ): PendingAuthorization {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('An authorization must be started by a logged-in user.');
        }

        $pending = new PendingAuthorization(
            bin2hex(random_bytes(32)),
            $provider,
            $userId,
            self::base64Url(random_bytes(48)),
            $purpose,
            $connectionId,
            ($this->clock)()
        );

        $all                  = $this->load();
        $all[$pending->state] = $pending->toArray();

        // Keep only the newest entries.
        uasort($all, static fn (array $a, array $b): int => $a['created_at'] <=> $b['created_at']);
        $all = \array_slice($all, -self::MAX_PENDING, null, true);

        $this->storage->set(self::STORAGE_KEY, $all);

        return $pending;
    }

    /**
     * Validates and removes a pending authorization. A state value can be consumed only once.
     *
     * @throws  InvalidStateException
     */
    public function consume(string $state, int $userId): PendingAuthorization
    {
        $all   = $this->load();
        $found = null;

        if (preg_match('/^[a-f0-9]{64}$/', $state)) {
            foreach (array_keys($all) as $key) {
                if (hash_equals((string) $key, $state)) {
                    $found = PendingAuthorization::fromArray((string) $key, $all[$key]);
                    unset($all[$key]);
                    break;
                }
            }
        }

        // Expired entries are removed on every call.
        $now = ($this->clock)();
        $all = array_filter($all, static fn (array $entry): bool => $now - (int) $entry['created_at'] <= self::TTL_SECONDS);
        $this->storage->set(self::STORAGE_KEY, $all);

        if ($found === null) {
            throw new InvalidStateException('Unknown or already used authorization state.');
        }

        if ($found->userId !== $userId) {
            throw new InvalidStateException('The authorization was started by a different user.');
        }

        if ($now - $found->createdAt > self::TTL_SECONDS) {
            throw new InvalidStateException('The authorization request has expired.');
        }

        return $found;
    }

    /**
     * PKCE S256 code challenge for a verifier.
     */
    public static function codeChallenge(string $verifier): string
    {
        return self::base64Url(hash('sha256', $verifier, true));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * @return  array<string, array<string, mixed>>
     */
    private function load(): array
    {
        $value = $this->storage->get(self::STORAGE_KEY);

        return \is_array($value) ? array_filter($value, 'is_array') : [];
    }
}
