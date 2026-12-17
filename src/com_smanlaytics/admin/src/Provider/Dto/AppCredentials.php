<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The administrator's developer app on a platform. The secret is decrypted only in memory.
 *
 * @since  0.3.0
 */
final class AppCredentials
{
    /**
     * @param   array<string, mixed>  $settings  Non-secret provider-specific settings.
     */
    public function __construct(
        public readonly string $clientId,
        #[\SensitiveParameter]
        public readonly string $clientSecret,
        public readonly string $redirectUri,
        public readonly array $settings = []
    ) {
    }

    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId, 'clientSecret' => '[redacted]', 'redirectUri' => $this->redirectUri];
    }
}
