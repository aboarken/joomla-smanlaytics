<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Reports;

use Joomla\CMS\Toolbar\Toolbar;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractListView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Reports list view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractListView
{
    protected function addToolbarButtons(Toolbar $toolbar): void
    {
        $user = $this->getCurrentUser();

        if ($user->authorise('smanlaytics.report.manage', 'com_smanlaytics')) {
            $toolbar->addNew('report.add');

            if (!$this->isEmptyState) {
                $toolbar->delete('reports.delete')->message('JGLOBAL_CONFIRM_DELETE')->listCheck(true);
            }
        }
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_REPORTS';
    }

    protected function getTitleIcon(): string
    {
        return 'clipboard';
    }
}
