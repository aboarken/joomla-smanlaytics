<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Overview dashboard data. Everything shown here is read from the local database;
 * nothing is estimated or generated.
 *
 * @since  0.2.0
 */
class DashboardModel extends BaseDatabaseModel
{
    /**
     * Counts that drive the dashboard's setup checklist and health widget.
     *
     * @return  object{
     *     accounts_total: int,
     *     accounts_active: int,
     *     accounts_attention: int,
     *     platforms_configured: int,
     *     metric_rows: int,
     *     last_success_at: ?string,
     *     failed_jobs_24h: int
     * }
     */
    public function getSummary(): object
    {
        $db = $this->getDatabase();

        $status    = $db->quoteName('status');
        $isActive  = $status . ' = ' . $db->quote('active') . ' AND ' . $db->quoteName('state') . ' = 1';
        $attention = $status . ' IN (' . $db->quote('reauth_required') . ', ' . $db->quote('error') . ')';

        $query = $db->createQuery()
            ->select(
                [
                    'COUNT(*) AS ' . $db->quoteName('total'),
                    'SUM(CASE WHEN ' . $isActive . ' THEN 1 ELSE 0 END) AS ' . $db->quoteName('active'),
                    'SUM(CASE WHEN ' . $attention . ' THEN 1 ELSE 0 END) AS ' . $db->quoteName('attention'),
                    'MAX(' . $db->quoteName('last_success_at') . ') AS ' . $db->quoteName('last_success_at'),
                ]
            )
            ->from($db->quoteName('#__smanlaytics_accounts'))
            ->where($status . ' <> ' . $db->quote('pending'));
        $accounts = $db->setQuery($query)->loadObject();

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__smanlaytics_platforms'))
            ->where($db->quoteName('enabled') . ' = 1');
        $platforms = (int) $db->setQuery($query)->loadResult();

        // Only "is there any data" is needed; counting every row is slow on large sites.
        $query = $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__smanlaytics_metrics_daily'))
            ->setLimit(1);
        $metricRows = (int) $db->setQuery($query)->loadResult();

        $since = Factory::getDate('-24 hours')->toSql();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($db->quoteName('status') . ' = ' . $db->quote('failed'))
            ->where($db->quoteName('created') . ' >= :since')
            ->bind(':since', $since, ParameterType::STRING);
        $failedJobs = (int) $db->setQuery($query)->loadResult();

        return (object) [
            'accounts_total'       => (int) ($accounts->total ?? 0),
            'accounts_active'      => (int) ($accounts->active ?? 0),
            'accounts_attention'   => (int) ($accounts->attention ?? 0),
            'platforms_configured' => $platforms,
            'metric_rows'          => $metricRows,
            'last_success_at'      => $accounts->last_success_at ?? null,
            'failed_jobs_24h'      => $failedJobs,
        ];
    }
}
