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
 * Synchronization and API log entries. Entries are sanitized before they are written,
 * so they never contain tokens or client secrets.
 *
 * @since  0.2.0
 */
class LogsModel extends ListModel
{
    /**
     * @param   array<string, mixed>      $config   Model configuration.
     * @param   ?MVCFactoryInterface      $factory  The MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'l.id',
                'level', 'l.level',
                'provider', 'l.provider',
                'created', 'l.created',
                'account_id', 'l.account_id',
                'job_id', 'l.job_id',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'l.id', $direction = 'desc')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.level');
        $id .= ':' . $this->getState('filter.provider');
        $id .= ':' . $this->getState('filter.account_id');

        return parent::getStoreId($id);
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            [
                $db->quoteName('l.id'),
                $db->quoteName('l.job_id'),
                $db->quoteName('l.account_id'),
                $db->quoteName('l.provider'),
                $db->quoteName('l.level'),
                $db->quoteName('l.message'),
                $db->quoteName('l.context'),
                $db->quoteName('l.created'),
                $db->quoteName('a.name', 'account_name'),
            ]
        )
            ->from($db->quoteName('#__smanlaytics_logs', 'l'))
            ->join('LEFT', $db->quoteName('#__smanlaytics_accounts', 'a'), $db->quoteName('a.id') . ' = ' . $db->quoteName('l.account_id'));

        $level = (string) $this->getState('filter.level');

        if ($level !== '') {
            $query->where($db->quoteName('l.level') . ' = :level')
                ->bind(':level', $level);
        }

        $provider = (string) $this->getState('filter.provider');

        if ($provider !== '') {
            $query->where($db->quoteName('l.provider') . ' = :provider')
                ->bind(':provider', $provider);
        }

        $accountId = (int) $this->getState('filter.account_id');

        if ($accountId > 0) {
            $query->where($db->quoteName('l.account_id') . ' = :accountId')
                ->bind(':accountId', $accountId, ParameterType::INTEGER);
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $like = '%' . str_replace(' ', '%', addcslashes(mb_strtolower($search), '%_\\')) . '%';
            $query->where('LOWER(' . $db->quoteName('l.message') . ') LIKE :search')
                ->bind(':search', $like);
        }

        $ordering  = $this->getState('list.ordering', 'l.id');
        $direction = strtoupper((string) $this->getState('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $query->order($db->quoteName($db->escape($ordering)) . ' ' . $direction);

        return $query;
    }
}
