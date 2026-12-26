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
     * Post metrics offered for ranking and shown as columns, in this order.
     */
    public const RANK_METRICS = [
        'core.video_views',
        'core.views',
        'core.impressions',
        'core.reactions',
        'core.comments',
        'core.shares',
        'core.saves',
    ];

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
                'rank_by',
            ];
        }

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'p.published_at', $direction = 'desc')
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * Adds the latest stored value of each post metric to the listed posts ($item->metrics).
     *
     * @return  array<int, object>|false
     */
    public function getItems()
    {
        $items = parent::getItems();

        if (!$items) {
            return $items;
        }

        $db     = $this->getDatabase();
        $ids    = array_map(static fn (object $i): int => (int) $i->id, $items);
        $latest = $db->createQuery()
            ->select([
                $db->quoteName('post_id'),
                $db->quoteName('metric_key'),
                'MAX(' . $db->quoteName('capture_date') . ') AS ' . $db->quoteName('captured'),
            ])
            ->from($db->quoteName('#__smanlaytics_post_metrics'))
            // Integers inlined: bound values of a subquery are lost when it is embedded as text.
            ->where($db->quoteName('post_id') . ' IN (' . implode(',', $ids) . ')')
            ->group($db->quoteName(['post_id', 'metric_key']));
        $query  = $db->createQuery()
            ->select($db->quoteName(['pm.post_id', 'pm.metric_key', 'pm.value']))
            ->from($db->quoteName('#__smanlaytics_post_metrics', 'pm'))
            ->join(
                'INNER',
                '(' . $latest . ') ' . $db->quoteName('l'),
                $db->quoteName('l.post_id') . ' = ' . $db->quoteName('pm.post_id')
                    . ' AND ' . $db->quoteName('l.metric_key') . ' = ' . $db->quoteName('pm.metric_key')
                    . ' AND ' . $db->quoteName('l.captured') . ' = ' . $db->quoteName('pm.capture_date')
            );

        $values = [];

        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $values[(int) $row->post_id][(string) $row->metric_key] = (float) $row->value;
        }

        foreach ($items as $item) {
            $item->metrics = $values[(int) $item->id] ?? [];
        }

        return $items;
    }

    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.provider');
        $id .= ':' . $this->getState('filter.account_id');
        $id .= ':' . $this->getState('filter.post_type');
        $id .= ':' . $this->getState('filter.rank_by');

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

        // Ad campaigns are listed on the Organic & Paid screen.
        $query->where($db->quoteName('p.post_type') . ' <> ' . $db->quote('campaign'));

        $provider = (string) $this->getState('filter.provider');

        if ($provider !== '') {
            $query->where($db->quoteName('a.network') . ' = :provider')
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
            $like = '%' . str_replace(' ', '%', addcslashes(mb_strtolower($search), '%_\\')) . '%';
            $query->where('LOWER(' . $db->quoteName('p.title') . ') LIKE :search')
                ->bind(':search', $like);
        }

        // Ranking: the latest stored value of one metric, highest first; posts without it come last.
        $rankBy = (string) $this->getState('filter.rank_by');

        if (\in_array($rankBy, self::RANK_METRICS, true)) {
            $latest = $db->createQuery()
                ->select([$db->quoteName('post_id'), 'MAX(' . $db->quoteName('capture_date') . ') AS ' . $db->quoteName('captured')])
                ->from($db->quoteName('#__smanlaytics_post_metrics'))
                ->where($db->quoteName('metric_key') . ' = :rank1')
                ->group($db->quoteName('post_id'));

            $query->select($db->quoteName('rm.value', 'rank_value'))
                ->join('LEFT', '(' . $latest . ') ' . $db->quoteName('rl'), $db->quoteName('rl.post_id') . ' = ' . $db->quoteName('p.id'))
                ->join(
                    'LEFT',
                    $db->quoteName('#__smanlaytics_post_metrics', 'rm'),
                    $db->quoteName('rm.post_id') . ' = ' . $db->quoteName('p.id')
                        . ' AND ' . $db->quoteName('rm.capture_date') . ' = ' . $db->quoteName('rl.captured')
                        . ' AND ' . $db->quoteName('rm.metric_key') . ' = :rank2'
                )
                ->bind(':rank1', $rankBy)
                ->bind(':rank2', $rankBy)
                ->order('CASE WHEN ' . $db->quoteName('rm.value') . ' IS NULL THEN 1 ELSE 0 END, ' . $db->quoteName('rm.value') . ' DESC');

            return $query;
        }

        $ordering  = $this->getState('list.ordering', 'p.published_at');
        $direction = strtoupper((string) $this->getState('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $query->order($db->quoteName($db->escape($ordering)) . ' ' . $direction);

        return $query;
    }
}
