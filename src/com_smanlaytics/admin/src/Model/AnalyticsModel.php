<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Model;

use Joomla\CMS\MVC\Model\BaseDatabaseModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Analytics data access.
 *
 * @since  0.2.0
 */
class AnalyticsModel extends BaseDatabaseModel
{
    /**
     * Whether any collected data exists for this view.
     */
    public function hasData(): bool
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__smanlaytics_metrics_daily'))
            ->setLimit(1);

        return (bool) $db->setQuery($query)->loadResult();
    }
}
