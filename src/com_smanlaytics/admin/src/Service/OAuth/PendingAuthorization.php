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
 * An authorization started by an administrator and not yet completed.
 *
 * @since  0.3.0
 */
final class PendingAuthorization
{
    public const PURPOSE_CONNECT = 'connect';

    public const PURPOSE_REAUTHORIZE = 'reauthorize';

    public function __construct(
        public readonly string $state,
        public readonly string $provider,
        public readonly int $userId,
        public readonly string $codeVerifier,
        public readonly string $purpose,
        public readonly int $connectionId,
        public readonly int $createdAt
    ) {
    }

    /**
     * @return  array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'provider'      => $this->provider,
            'user_id'       => $this->userId,
            'code_verifier' => $this->codeVerifier,
            'purpose'       => $this->purpose,
            'connection_id' => $this->connectionId,
            'created_at'    => $this->createdAt,
        ];
    }

    /**
     * @param   array<string, mixed>  $data
     */
    public static function fromArray(string $state, array $data): self
    {
        return new self(
            $state,
            (string) ($data['provider'] ?? ''),
            (int) ($data['user_id'] ?? 0),
            (string) ($data['code_verifier'] ?? ''),
            (string) ($data['purpose'] ?? self::PURPOSE_CONNECT),
            (int) ($data['connection_id'] ?? 0),
            (int) ($data['created_at'] ?? 0)
        );
    }
}
