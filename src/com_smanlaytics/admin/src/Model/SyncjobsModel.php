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
 * Synchronization job queue and history.
 *
 * @since  0.2.0
 */
class SyncjobsModel extends ListModel
{
    /**
     * @param   array<string, mixed>      $config   Model configuration.
     * @param   ?MVCFactoryInterface      $factory  The MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'j.id',
                'status', 'j.status',
                'job_type', 'j.job_type',
                'trigger_src', 'j.trigger_src',
                'created', 'j.created',
                'finished_at', 'j.finished_at',
                'account_id', 'j.account_id',
                'account_name', 'a.name',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'j.id', $direction = 'desc')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.status');
        $id .= ':' . $this->getState('filter.job_type');
        $id .= ':' . $this->getState('filter.account_id');

        return parent::getStoreId($id);
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            [
                $db->quoteName('j.id'),
                $db->quoteName('j.account_id'),
                $db->quoteName('j.job_type'),
                $db->quoteName('j.status'),
                $db->quoteName('j.trigger_src'),
                $db->quoteName('j.range_start'),
                $db->quoteName('j.range_end'),
                $db->quoteName('j.attempts'),
                $db->quoteName('j.next_run_at'),
                $db->quoteName('j.started_at'),
                $db->quoteName('j.finished_at'),
                $db->quoteName('j.items_processed'),
                $db->quoteName('j.error_code'),
                $db->quoteName('j.error_message'),
                $db->quoteName('j.created'),
                $db->quoteName('a.name', 'account_name'),
                $db->quoteName('a.provider'),
            ]
        )
            ->from($db->quoteName('#__smanlaytics_sync_jobs', 'j'))
            ->join('LEFT', $db->quoteName('#__smanlaytics_accounts', 'a'), $db->quoteName('a.id') . ' = ' . $db->quoteName('j.account_id'));

        $status = (string) $this->getState('filter.status');

        if ($status !== '') {
            $query->where($db->quoteName('j.status') . ' = :status')
                ->bind(':status', $status);
        }

        $jobType = (string) $this->getState('filter.job_type');

        if ($jobType !== '') {
            $query->where($db->quoteName('j.job_type') . ' = :jobType')
                ->bind(':jobType', $jobType);
        }

        $accountId = (int) $this->getState('filter.account_id');

        if ($accountId > 0) {
            $query->where($db->quoteName('j.account_id') . ' = :accountId')
                ->bind(':accountId', $accountId, ParameterType::INTEGER);
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $like = '%' . str_replace(' ', '%', addcslashes(mb_strtolower($search), '%_\\')) . '%';
            $query->where('LOWER(' . $db->quoteName('a.name') . ') LIKE :search')
                ->bind(':search', $like);
        }

        $ordering  = $this->getState('list.ordering', 'j.id');
        $direction = strtoupper((string) $this->getState('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $query->order($db->quoteName($db->escape($ordering)) . ' ' . $direction);

        return $query;
    }
}
