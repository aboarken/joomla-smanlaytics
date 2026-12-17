<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Authenticated encryption of secrets at rest (XChaCha20-Poly1305 via libsodium).
 *
 * Each value is bound to a context string (for example "token|youtube|UC123|access") as
 * additional authenticated data, so a ciphertext copied into another row fails to decrypt.
 *
 * Format: smv1.<key id>.<base64(nonce || ciphertext)>
 *
 * @since  0.3.0
 */
final class TokenVault
{
    private const VERSION = 'smv1';

    private const SUBKEY_SECRETS = 1;

    public function __construct(private readonly KeyProvider $keys)
    {
    }

    public function encrypt(string $plaintext, string $context): string
    {
        $nonce      = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $plaintext,
            $this->additionalData($context),
            $nonce,
            $this->keys->deriveKey(self::SUBKEY_SECRETS)
        );

        return self::VERSION . '.' . $this->keys->getKeyId() . '.' . base64_encode($nonce . $ciphertext);
    }

    /**
     * @throws  CryptoException  If the value was encrypted with another key, for another context, or was altered.
     */
    public function decrypt(string $payload, string $context): string
    {
        $parts = explode('.', $payload, 3);

        if (\count($parts) !== 3 || $parts[0] !== self::VERSION) {
            throw new CryptoException('Unsupported encrypted value format.', CryptoException::INVALID_PAYLOAD);
        }

        if (!hash_equals($this->keys->getKeyId(), $parts[1])) {
            throw new CryptoException('The value was encrypted with a different key.', CryptoException::KEY_MISMATCH);
        }

        $raw = base64_decode($parts[2], true);

        if ($raw === false || \strlen($raw) <= SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            throw new CryptoException('Malformed encrypted value.', CryptoException::INVALID_PAYLOAD);
        }

        $nonce     = substr($raw, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($raw, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
            $this->additionalData($context),
            $nonce,
            $this->keys->deriveKey(self::SUBKEY_SECRETS)
        );

        if ($plaintext === false) {
            throw new CryptoException('The encrypted value failed authentication.', CryptoException::INVALID_PAYLOAD);
        }

        return $plaintext;
    }

    private function additionalData(string $context): string
    {
        return self::VERSION . '|' . $context;
    }
}
