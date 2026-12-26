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
 * Saved report configurations.
 *
 * @since  0.2.0
 */
class ReportsModel extends ListModel
{
    /**
     * @param   array<string, mixed>      $config   Model configuration.
     * @param   ?MVCFactoryInterface      $factory  The MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'r.id',
                'title', 'r.title',
                'report_type', 'r.report_type',
                'period', 'r.period',
                'state', 'r.state',
                'modified', 'r.modified',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'r.title', $direction = 'asc')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.report_type');
        $id .= ':' . $this->getState('filter.state');

        return parent::getStoreId($id);
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            [
                $db->quoteName('r.id'),
                $db->quoteName('r.title'),
                $db->quoteName('r.report_type'),
                $db->quoteName('r.period'),
                $db->quoteName('r.state'),
                $db->quoteName('r.modified'),
                $db->quoteName('r.checked_out'),
                $db->quoteName('r.checked_out_time'),
            ]
        )
            ->from($db->quoteName('#__smanlaytics_reports', 'r'))
            ->select($db->quoteName('uc.name', 'editor'))
            ->join('LEFT', $db->quoteName('#__users', 'uc'), $db->quoteName('uc.id') . ' = ' . $db->quoteName('r.checked_out'));

        $reportType = (string) $this->getState('filter.report_type');

        if ($reportType !== '') {
            $query->where($db->quoteName('r.report_type') . ' = :reportType')
                ->bind(':reportType', $reportType);
        }

        $state = (string) $this->getState('filter.state');

        if (is_numeric($state)) {
            $state = (int) $state;
            $query->where($db->quoteName('r.state') . ' = :state')
                ->bind(':state', $state, ParameterType::INTEGER);
        } else {
            $query->whereIn($db->quoteName('r.state'), [0, 1]);
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $like = '%' . str_replace(' ', '%', addcslashes(mb_strtolower($search), '%_\\')) . '%';
            $query->where('LOWER(' . $db->quoteName('r.title') . ') LIKE :search')
                ->bind(':search', $like);
        }

        $ordering  = $this->getState('list.ordering', 'r.title');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order($db->quoteName($db->escape($ordering)) . ' ' . $direction);

        return $query;
    }
}
