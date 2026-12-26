<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Logs;

use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ViewGuard;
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
    public function display($tpl = null): void
    {
        ViewGuard::require($this->getCurrentUser(), 'smanlaytics.logs.view');

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_LOGS';
    }

    protected function getTitleIcon(): string
    {
        return 'info-circle';
    }
}
