<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Account;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\TokenVault;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Encrypted storage of OAuth tokens.
 *
 * A token belongs either to a connection (account_id = 0: the authorization grant) or to one
 * account (an account-specific token such as a Facebook Page token). Each ciphertext is bound
 * to its owner's natural key, so it cannot be decrypted if copied to another row.
 *
 * @since  0.3.0
 */
final class TokenStore
{
    public function __construct(private readonly DatabaseInterface $db, private readonly TokenVault $vault)
    {
    }

    public static function connectionContext(string $provider, string $externalUserId): string
    {
        return 'token|' . $provider . '|connection|' . $externalUserId;
    }

    public static function accountContext(string $provider, string $externalId): string
    {
        return 'token|' . $provider . '|account|' . $externalId;
    }

    public function save(int $connectionId, int $accountId, string $context, TokenSet $token): void
    {
        $access   = $this->vault->encrypt($token->accessToken, $context . '|access');
        $refresh  = $token->refreshToken !== null ? $this->vault->encrypt($token->refreshToken, $context . '|refresh') : null;
        $scopes   = implode(' ', $token->scopes);
        $expires  = $token->expiresAt !== null ? gmdate('Y-m-d H:i:s', $token->expiresAt) : null;
        $rExpires = $token->refreshExpiresAt !== null ? gmdate('Y-m-d H:i:s', $token->refreshExpiresAt) : null;

        // One statement each: another process never finds the authorization without a token.
        $row = (object) [
            'connection_id'      => $connectionId,
            'account_id'         => $accountId,
            'access_token_enc'   => $access,
            'refresh_token_enc'  => $refresh,
            'token_type'         => $token->tokenType,
            'scopes'             => mb_substr($scopes, 0, 2048),
            'expires_at'         => $expires,
            'refresh_expires_at' => $rExpires,
            'key_version'        => 1,
            'modified'           => gmdate('Y-m-d H:i:s'),
        ];

        if ($this->exists($connectionId, $accountId)) {
            $this->db->updateObject('#__smanlaytics_tokens', $row, ['connection_id', 'account_id'], true);

            return;
        }

        $this->db->insertObject('#__smanlaytics_tokens', $row);
    }

    private function exists(int $connectionId, int $accountId): bool
    {
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__smanlaytics_tokens'))
            ->where($this->db->quoteName('connection_id') . ' = :conn')
            ->where($this->db->quoteName('account_id') . ' = :acct')
            ->bind(':conn', $connectionId, ParameterType::INTEGER)
            ->bind(':acct', $accountId, ParameterType::INTEGER);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }

    /**
     * @throws  \Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\CryptoException
     */
    public function load(int $connectionId, int $accountId, string $context): ?TokenSet
    {
        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName('#__smanlaytics_tokens'))
            ->where($this->db->quoteName('connection_id') . ' = :conn')
            ->where($this->db->quoteName('account_id') . ' = :acct')
            ->bind(':conn', $connectionId, ParameterType::INTEGER)
            ->bind(':acct', $accountId, ParameterType::INTEGER);
        $row = $this->db->setQuery($query)->loadObject();

        if (!$row) {
            return null;
        }

        return new TokenSet(
            $this->vault->decrypt($row->access_token_enc, $context . '|access'),
            $row->refresh_token_enc ? $this->vault->decrypt($row->refresh_token_enc, $context . '|refresh') : null,
            $row->expires_at ? (int) strtotime($row->expires_at . ' UTC') : null,
            preg_split('/\s+/', (string) $row->scopes, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            (string) $row->token_type,
            $row->refresh_expires_at ? (int) strtotime($row->refresh_expires_at . ' UTC') : null
        );
    }

    public function delete(int $connectionId, int $accountId): void
    {
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__smanlaytics_tokens'))
            ->where($this->db->quoteName('connection_id') . ' = :conn')
            ->where($this->db->quoteName('account_id') . ' = :acct')
            ->bind(':conn', $connectionId, ParameterType::INTEGER)
            ->bind(':acct', $accountId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    public function deleteConnection(int $connectionId): void
    {
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__smanlaytics_tokens'))
            ->where($this->db->quoteName('connection_id') . ' = :conn')
            ->bind(':conn', $connectionId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }
}
