<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Dashboard;

use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Dashboard view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractHtmlView
{
    /**
     * @var object
     */
    protected $summary;

    public function display($tpl = null): void
    {
        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\DashboardModel $model */
        $model         = $this->getModel();
        $this->summary = $model->getSummary();

        $this->getDocument()->getWebAssetManager()->useStyle('com_smanlaytics.admin');

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_DASHBOARD';
    }

    protected function getTitleIcon(): string
    {
        return 'chart';
    }
}
