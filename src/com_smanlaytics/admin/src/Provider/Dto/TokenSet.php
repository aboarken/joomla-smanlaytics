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
 * OAuth tokens as returned by a platform. Never logged or sent to the browser.
 *
 * @since  0.3.0
 */
final class TokenSet
{
    /**
     * @param   list<string>  $scopes
     * @param   ?int          $expiresAt         Unix time the access token expires, null if it does not expire.
     * @param   ?int          $refreshExpiresAt  Unix time the refresh token expires, null if unknown/never.
     */
    public function __construct(
        #[\SensitiveParameter]
        public readonly string $accessToken,
        #[\SensitiveParameter]
        public readonly ?string $refreshToken = null,
        public readonly ?int $expiresAt = null,
        public readonly array $scopes = [],
        public readonly string $tokenType = 'bearer',
        public readonly ?int $refreshExpiresAt = null
    ) {
    }

    /**
     * Whether the access token expires within $leewaySeconds.
     */
    public function isExpired(int $now, int $leewaySeconds = 120): bool
    {
        return $this->expiresAt !== null && $this->expiresAt - $leewaySeconds <= $now;
    }

    public function canRefresh(int $now): bool
    {
        return $this->refreshToken !== null && $this->refreshToken !== ''
            && ($this->refreshExpiresAt === null || $this->refreshExpiresAt > $now);
    }

    /**
     * Returns a copy with a new access token, keeping the refresh token when the platform did not issue a new one.
     */
    public function withRefreshed(self $fresh): self
    {
        return new self(
            $fresh->accessToken,
            $fresh->refreshToken ?? $this->refreshToken,
            $fresh->expiresAt,
            $fresh->scopes ?: $this->scopes,
            $fresh->tokenType,
            $fresh->refreshToken !== null ? $fresh->refreshExpiresAt : $this->refreshExpiresAt
        );
    }

    public function __debugInfo(): array
    {
        return [
            'accessToken'  => '[redacted]',
            'refreshToken' => $this->refreshToken === null ? null : '[redacted]',
            'expiresAt'    => $this->expiresAt,
            'scopes'       => $this->scopes,
        ];
    }
}
