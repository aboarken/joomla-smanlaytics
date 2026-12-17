<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Controller;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * List actions on connected accounts: publish/unpublish (inherited), disconnect, test connection.
 *
 * @since  0.3.0
 */
class AccountsController extends AdminController
{
    use ComponentTrait;

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_ACCOUNTS';

    /**
     * @param   string                $name
     * @param   string                $prefix
     * @param   array<string, mixed>  $config
     *
     * @return  \Joomla\CMS\MVC\Model\BaseDatabaseModel
     */
    public function getModel($name = 'Account', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Disconnects the selected accounts and deletes their collected data.
     *
     * @return  void
     */
    public function delete()
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('smanlaytics.account.delete', 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $ids   = $this->selectedIds();
        $count = $ids ? $this->smanlaytics()->getAccountService()->disconnect($ids) : 0;

        $this->setRedirect(
            Route::_('index.php?option=com_smanlaytics&view=accounts', false),
            $count ? Text::plural('COM_SMANLAYTICS_N_ACCOUNTS_DISCONNECTED', $count) : Text::_('JGLOBAL_NO_ITEM_SELECTED'),
            $count ? 'message' : 'warning'
        );
    }

    /**
     * Tests API access of the selected accounts.
     */
    public function test(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('smanlaytics.account.connect', 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $service = $this->smanlaytics()->getAccountService();
        $ids     = $this->selectedIds();

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('JGLOBAL_NO_ITEM_SELECTED'), 'warning');
        }

        foreach ($ids as $id) {
            $status  = $service->testConnection($id);
            $message = $status->message;
            $this->app->enqueueMessage(
                Text::sprintf(
                    $status->ok ? 'COM_SMANLAYTICS_TEST_OK' : 'COM_SMANLAYTICS_TEST_FAILED',
                    $id,
                    htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
                ),
                $status->ok ? 'message' : 'error'
            );
        }

        $this->setRedirect(Route::_('index.php?option=com_smanlaytics&view=accounts', false));
    }

    /**
     * @return  list<int>
     */
    private function selectedIds(): array
    {
        return array_values(array_filter(array_map('intval', (array) $this->input->get('cid', [], 'array'))));
    }
}
