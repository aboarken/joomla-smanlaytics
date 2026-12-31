<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\PlatformRepository;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\TokenStore;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Encrypts stored secrets and tokens again with the current key after the key was changed.
 *
 * @since  1.1.12
 */
final class KeyRotation
{
    public function __construct(private readonly DatabaseInterface $db, private readonly TokenVault $vault)
    {
    }

    /**
     * Stored values that are not encrypted with the current key.
     */
    public function countOutdated(): int
    {
        $outdated = 0;

        foreach ($this->values() as $value) {
            $outdated += $this->vault->isCurrent($value['payload']) ? 0 : 1;
        }

        return $outdated;
    }

    /**
     * @return  array{changed: int, failed: int}  failed: values whose old key is not available
     */
    public function run(): array
    {
        $result = ['changed' => 0, 'failed' => 0];

        foreach ($this->values() as $value) {
            if ($this->vault->isCurrent($value['payload'])) {
                continue;
            }

            try {
                $new = $this->vault->encrypt($this->vault->decrypt($value['payload'], $value['context']), $value['context']);
            } catch (CryptoException) {
                $result['failed']++;

                continue;
            }

            // Only if the value is still the one that was read: a token may be refreshed at the same moment.
            $query = $this->db->createQuery()
                ->update($this->db->quoteName($value['table']))
                ->set($this->db->quoteName($value['column']) . ' = :new')
                ->where($this->db->quoteName('id') . ' = :id')
                ->where($this->db->quoteName($value['column']) . ' = :old')
                ->bind(':new', $new)
                ->bind(':id', $value['id'], ParameterType::INTEGER)
                ->bind(':old', $value['payload']);
            $this->db->setQuery($query)->execute();
            $result['changed'] += (int) $this->db->getAffectedRows();
        }

        return $result;
    }

    /**
     * Every stored encrypted value with the context it is bound to.
     *
     * @return  list<array{table: string, column: string, id: int, payload: string, context: string}>
     */
    private function values(): array
    {
        $values = [];
        $query  = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'provider', 'client_secret_enc']))
            ->from($this->db->quoteName('#__smanlaytics_platforms'));

        foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
            if ((string) $row->client_secret_enc !== '') {
                $values[] = [
                    'table'   => '#__smanlaytics_platforms',
                    'column'  => 'client_secret_enc',
                    'id'      => (int) $row->id,
                    'payload' => (string) $row->client_secret_enc,
                    'context' => PlatformRepository::secretContext((string) $row->provider),
                ];
            }
        }

        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['t.id', 't.account_id', 't.access_token_enc', 't.refresh_token_enc', 'c.provider', 'c.external_user_id']))
            ->select($this->db->quoteName('a.external_id'))
            ->from($this->db->quoteName('#__smanlaytics_tokens', 't'))
            ->join('INNER', $this->db->quoteName('#__smanlaytics_connections', 'c'), $this->equals('c.id', 't.connection_id'))
            ->join('LEFT', $this->db->quoteName('#__smanlaytics_accounts', 'a'), $this->equals('a.id', 't.account_id'));

        foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
            $context = (int) $row->account_id > 0
                ? TokenStore::accountContext((string) $row->provider, (string) $row->external_id)
                : TokenStore::connectionContext((string) $row->provider, (string) $row->external_user_id);

            foreach (['access', 'refresh'] as $type) {
                $payload = (string) $row->{$type . '_token_enc'};

                if ($payload !== '') {
                    $values[] = [
                        'table'   => '#__smanlaytics_tokens',
                        'column'  => $type . '_token_enc',
                        'id'      => (int) $row->id,
                        'payload' => $payload,
                        'context' => $context . '|' . $type,
                    ];
                }
            }
        }

        return $values;
    }

    private function equals(string $left, string $right): string
    {
        return $this->db->quoteName($left) . ' = ' . $this->db->quoteName($right);
    }
}
