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
 * Supplies the 32-byte master key used to encrypt tokens and client secrets.
 *
 * The key comes from a key file outside the web root when one is configured, otherwise it is
 * derived from the site secret in configuration.php. Both live outside the database, so a
 * database dump alone cannot be decrypted.
 *
 * @since  0.3.0
 */
final class KeyProvider
{
    private ?string $masterKey = null;

    /**
     * @param   string  $siteSecret  The site secret from configuration.php.
     * @param   string  $keyFile     Absolute path to a key file (base64 of 32 random bytes), or '' to use the site secret.
     * @param   string  $webRoot     The site's web root; a key file inside it is refused.
     */
    public function __construct(
        private readonly string $siteSecret,
        private readonly string $keyFile = '',
        private readonly string $webRoot = ''
    ) {
    }

    /**
     * The master key (32 bytes).
     *
     * @throws  CryptoException  When no usable key is available.
     */
    public function getMasterKey(): string
    {
        if ($this->masterKey !== null) {
            return $this->masterKey;
        }

        if ($this->keyFile !== '') {
            $this->masterKey = $this->loadKeyFile($this->keyFile);
        } else {
            if (\strlen($this->siteSecret) < 16) {
                throw new CryptoException('The site secret is missing or too short to derive an encryption key.', CryptoException::KEY_UNAVAILABLE);
            }

            $this->masterKey = sodium_crypto_generichash('smanlaytics-master-key-v1|' . $this->siteSecret, '', SODIUM_CRYPTO_KDF_KEYBYTES);
        }

        return $this->masterKey;
    }

    /**
     * A short public fingerprint of the master key, stored with each ciphertext so that a changed
     * key is reported as such instead of as corrupt data. It does not reveal the key.
     */
    public function getKeyId(): string
    {
        return substr(bin2hex(sodium_crypto_generichash('smanlaytics-key-id|' . $this->getMasterKey(), '', 16)), 0, 8);
    }

    /**
     * Derives a purpose-specific subkey from the master key.
     *
     * @param   int  $subkeyId  Numeric subkey identifier (1 = token encryption).
     */
    public function deriveKey(int $subkeyId): string
    {
        return sodium_crypto_kdf_derive_from_key(
            SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES,
            $subkeyId,
            'smanlytx',
            $this->getMasterKey()
        );
    }

    private function loadKeyFile(string $path): string
    {
        $real = realpath($path);

        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new CryptoException('The configured encryption key file cannot be read.', CryptoException::KEY_UNAVAILABLE);
        }

        if ($this->webRoot !== '') {
            $root = realpath($this->webRoot);

            if ($root !== false && str_starts_with($real, rtrim($root, '/\\') . DIRECTORY_SEPARATOR)) {
                throw new CryptoException('The encryption key file must be stored outside the web root.', CryptoException::KEY_UNAVAILABLE);
            }
        }

        $decoded = base64_decode(trim((string) file_get_contents($real)), true);

        if ($decoded === false || \strlen($decoded) !== SODIUM_CRYPTO_KDF_KEYBYTES) {
            throw new CryptoException(
                'The encryption key file must contain the base64 encoding of exactly 32 random bytes.',
                CryptoException::KEY_UNAVAILABLE
            );
        }

        return $decoded;
    }
}
