<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Accounts;

use Joomla\CMS\Toolbar\Toolbar;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractListView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Accounts list view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractListView
{
    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_ACCOUNTS';
    }

    protected function getTitleIcon(): string
    {
        return 'users';
    }

    protected function addToolbarButtons(Toolbar $toolbar): void
    {
        $user = $this->getCurrentUser();

        if ($user->authorise('smanlaytics.account.connect', 'com_smanlaytics')) {
            $toolbar->linkButton('new', 'COM_SMANLAYTICS_TOOLBAR_CONNECT')
                ->url('index.php?option=com_smanlaytics&view=connect')
                ->buttonClass('btn btn-success')
                ->icon('icon-plus');
        }

        if ($this->isEmptyState) {
            return;
        }

        if ($user->authorise('smanlaytics.account.connect', 'com_smanlaytics')) {
            $toolbar->standardButton('test', 'COM_SMANLAYTICS_TOOLBAR_TEST', 'accounts.test')
                ->icon('icon-heart')
                ->listCheck(true);
            $toolbar->standardButton('reauthorize', 'COM_SMANLAYTICS_TOOLBAR_REAUTHORIZE', 'oauth.reauthorize')
                ->icon('icon-refresh')
                ->listCheck(true);
        }

        if ($user->authorise('smanlaytics.sync.run', 'com_smanlaytics')) {
            $toolbar->standardButton('sync', 'COM_SMANLAYTICS_TOOLBAR_SYNC', 'accounts.sync')
                ->icon('icon-loop')
                ->listCheck(true);
        }

        if ($user->authorise('core.edit.state', 'com_smanlaytics')) {
            $toolbar->publish('accounts.publish')->listCheck(true);
            $toolbar->unpublish('accounts.unpublish')->listCheck(true);
        }

        if ($user->authorise('smanlaytics.account.delete', 'com_smanlaytics')) {
            $toolbar->delete('accounts.delete', 'COM_SMANLAYTICS_TOOLBAR_DISCONNECT')
                ->message('COM_SMANLAYTICS_CONFIRM_DISCONNECT')
                ->listCheck(true);
        }
    }
}
