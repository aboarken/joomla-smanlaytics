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
 * Content items (posts, videos, pins …) collected from connected accounts.
 *
 * @since  0.2.0
 */
class PostsModel extends ListModel
{
    /**
     * @param   array<string, mixed>      $config   Model configuration.
     * @param   ?MVCFactoryInterface      $factory  The MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id', 'p.id',
                'title', 'p.title',
                'post_type', 'p.post_type',
                'published_at', 'p.published_at',
                'account_name', 'a.name',
                'provider', 'a.provider',
                'account_id', 'p.account_id',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'p.published_at', $direction = 'desc')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.provider');
        $id .= ':' . $this->getState('filter.account_id');
        $id .= ':' . $this->getState('filter.post_type');

        return parent::getStoreId($id);
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            [
                $db->quoteName('p.id'),
                $db->quoteName('p.account_id'),
                $db->quoteName('p.external_id'),
                $db->quoteName('p.post_type'),
                $db->quoteName('p.permalink'),
                $db->quoteName('p.title'),
                $db->quoteName('p.published_at'),
                $db->quoteName('p.last_metrics_at'),
                $db->quoteName('a.name', 'account_name'),
                $db->quoteName('a.provider'),
            ]
        )
            ->from($db->quoteName('#__smanlaytics_posts', 'p'))
            ->join('INNER', $db->quoteName('#__smanlaytics_accounts', 'a'), $db->quoteName('a.id') . ' = ' . $db->quoteName('p.account_id'));

        $provider = (string) $this->getState('filter.provider');

        if ($provider !== '') {
            $query->where($db->quoteName('a.provider') . ' = :provider')
                ->bind(':provider', $provider);
        }

        $accountId = (int) $this->getState('filter.account_id');

        if ($accountId > 0) {
            $query->where($db->quoteName('p.account_id') . ' = :accountId')
                ->bind(':accountId', $accountId, ParameterType::INTEGER);
        }

        $postType = (string) $this->getState('filter.post_type');

        if ($postType !== '') {
            $query->where($db->quoteName('p.post_type') . ' = :postType')
                ->bind(':postType', $postType);
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $like = '%' . str_replace(' ', '%', $search) . '%';
            $query->where($db->quoteName('p.title') . ' LIKE :search')
                ->bind(':search', $like);
        }

        $ordering  = $this->getState('list.ordering', 'p.published_at');
        $direction = strtoupper((string) $this->getState('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $query->order($db->quoteName($db->escape($ordering)) . ' ' . $direction);

        return $query;
    }
}
