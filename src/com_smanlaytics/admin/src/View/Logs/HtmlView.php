<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Logs;

use Joomla\CMS\Toolbar\Toolbar;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractListView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Logs list view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractListView
{
    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_LOGS';
    }

    protected function getTitleIcon(): string
    {
        return 'info-circle';
    }

    protected function addToolbarButtons(Toolbar $toolbar): void
    {
        $toolbar->linkButton('diagnostics', 'COM_SMANLAYTICS_TOOLBAR_DIAGNOSTICS')
            ->url('index.php?option=com_smanlaytics&view=diagnostics')
            ->icon('icon-heartbeat');
        $toolbar->linkButton('validate', 'COM_SMANLAYTICS_SUBMENU_VALIDATE')
            ->url('index.php?option=com_smanlaytics&view=validate')
            ->icon('icon-check');
    }
}
