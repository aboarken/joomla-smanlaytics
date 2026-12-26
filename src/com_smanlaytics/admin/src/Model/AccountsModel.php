<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Model;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * List of connected social accounts. Token data is never selected here.
 *
 * @since  0.2.0
 */
class AccountsModel extends ListModel
{
    /**
     * @param   array<string, mixed>      $config   Model configuration.
     * @param   ?MVCFactoryInterface      $factory  The MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'a.id',
                'name', 'a.name',
                'provider', 'a.provider',
                'status', 'a.status',
                'state', 'a.state',
                'last_success_at', 'a.last_success_at',
                'token_expires',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'a.name', $direction = 'asc')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.provider');
        $id .= ':' . $this->getState('filter.status');
        $id .= ':' . $this->getState('filter.state');

        return parent::getStoreId($id);
    }

    /**
     * Unconfirmed selections do not count as existing accounts for the empty state.
     *
     * @return  QueryInterface
     */
    protected function getEmptyStateQuery()
    {
        $db    = $this->getDatabase();
        $query = parent::getEmptyStateQuery();
        $query->where($db->quoteName('a.status') . ' <> ' . $db->quote('pending'));

        return $query;
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            $this->getState(
                'list.select',
                [
                    $db->quoteName('a.id'),
                    $db->quoteName('a.provider'),
                    $db->quoteName('a.external_id'),
                    $db->quoteName('a.account_type'),
                    $db->quoteName('a.name'),
                    $db->quoteName('a.handle'),
                    $db->quoteName('a.status'),
                    $db->quoteName('a.state'),
                    $db->quoteName('a.last_sync_at'),
                    $db->quoteName('a.last_success_at'),
                    $db->quoteName('a.last_error_code'),
                    $db->quoteName('a.last_error_message'),
                    $db->quoteName('a.checked_out'),
                    $db->quoteName('a.checked_out_time'),
                ]
            )
        )
            // The effective token: the account's own token if it has one, otherwise its authorization's token.
            ->select(
                'CASE WHEN ' . $db->quoteName('ta.id') . ' IS NOT NULL THEN ' . $db->quoteName('ta.expires_at')
                . ' ELSE ' . $db->quoteName('tc.expires_at') . ' END AS ' . $db->quoteName('token_expires')
            )
            ->from($db->quoteName('#__smanlaytics_accounts', 'a'))
            ->join(
                'LEFT',
                $db->quoteName('#__smanlaytics_tokens', 'ta'),
                $db->quoteName('ta.account_id') . ' = ' . $db->quoteName('a.id')
            )
            ->select($db->quoteName('uc.name', 'editor'))
            ->join('LEFT', $db->quoteName('#__users', 'uc'), $db->quoteName('uc.id') . ' = ' . $db->quoteName('a.checked_out'))
            ->join(
                'LEFT',
                $db->quoteName('#__smanlaytics_tokens', 'tc'),
                $db->quoteName('tc.connection_id') . ' = ' . $db->quoteName('a.connection_id') . ' AND ' . $db->quoteName('tc.account_id') . ' = 0'
            );

        // Accounts awaiting confirmation on the selection screen are not listed.
        $query->where($db->quoteName('a.status') . ' <> ' . $db->quote('pending'));

        $provider = (string) $this->getState('filter.provider');

        if ($provider !== '') {
            $query->where($db->quoteName('a.network') . ' = :provider')
                ->bind(':provider', $provider);
        }

        $status = (string) $this->getState('filter.status');

        if ($status !== '') {
            $query->where($db->quoteName('a.status') . ' = :status')
                ->bind(':status', $status);
        }

        $state = (string) $this->getState('filter.state');

        if (is_numeric($state)) {
            $state = (int) $state;
            $query->where($db->quoteName('a.state') . ' = :state')
                ->bind(':state', $state, ParameterType::INTEGER);
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            if (stripos($search, 'id:') === 0) {
                $id = (int) substr($search, 3);
                $query->where($db->quoteName('a.id') . ' = :id')
                    ->bind(':id', $id, ParameterType::INTEGER);
            } else {
                $like = '%' . str_replace(' ', '%', addcslashes(mb_strtolower($search), '%_\\')) . '%';
                $query->where(
                    '(' . 'LOWER(' . $db->quoteName('a.name') . ') LIKE :s1 OR ' . 'LOWER(' . $db->quoteName('a.handle') . ') LIKE :s2)'
                )
                    ->bind(':s1', $like)
                    ->bind(':s2', $like);
            }
        }

        $ordering  = $this->getState('list.ordering', 'a.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order($db->quoteName($db->escape($ordering)) . ' ' . $direction);

        return $query;
    }
}
