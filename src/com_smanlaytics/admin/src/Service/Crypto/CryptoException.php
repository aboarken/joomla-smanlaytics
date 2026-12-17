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
 * A secret could not be encrypted or decrypted. Messages never contain key material or plaintext.
 *
 * @since  0.3.0
 */
class CryptoException extends \RuntimeException
{
    /**
     * The ciphertext was produced with a different key (site secret or key file changed).
     */
    public const KEY_MISMATCH = 1;

    /**
     * The ciphertext is malformed, was tampered with, or belongs to another record.
     */
    public const INVALID_PAYLOAD = 2;

    /**
     * The encryption key is not available or not valid.
     */
    public const KEY_UNAVAILABLE = 3;
}
