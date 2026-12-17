<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Connect;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Factory;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PendingSelection;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\Toolbar;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Choose a platform to connect (default layout) and choose which discovered accounts to add (select layout).
 *
 * @since  0.3.0
 */
class HtmlView extends AbstractHtmlView
{
    /**
     * @var list<object>
     */
    protected $providers = [];

    /**
     * @var list<object>
     */
    protected $pending = [];

    protected int $connectionId = 0;

    protected string $connectionName = '';

    public function display($tpl = null): void
    {
        if (!$this->getCurrentUser()->authorise('smanlaytics.account.connect', 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\ConnectModel $model */
        $model = $this->getModel();

        if ($this->getLayout() === 'select') {
            $app                = Factory::getApplication();
            $this->connectionId = $app->getInput()->getInt('connection', 0);

            if (!$app instanceof CMSWebApplicationInterface || !PendingSelection::isAllowed($app->getSession(), $this->connectionId)) {
                throw new NotAllowed(Text::_('COM_SMANLAYTICS_ERROR_SELECTION_NOT_YOURS'), 403);
            }

            $this->pending        = $model->getPendingAccounts($this->connectionId);
            $this->connectionName = $model->getConnectionName($this->connectionId);
        } else {
            $this->providers = $model->getProviders();
        }

        $this->getDocument()->getWebAssetManager()->useStyle('com_smanlaytics.admin');

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_CONNECT';
    }

    protected function getTitleIcon(): string
    {
        return 'plus';
    }

    protected function addToolbarButtons(Toolbar $toolbar): void
    {
        $toolbar->linkButton('back', 'JTOOLBAR_BACK')
            ->url('index.php?option=com_smanlaytics&view=accounts')
            ->icon('icon-arrow-left');
    }
}
