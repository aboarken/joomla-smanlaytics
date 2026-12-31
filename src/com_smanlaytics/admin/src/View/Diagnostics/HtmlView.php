<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Diagnostics;

use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ViewGuard;
use Joomla\CMS\Toolbar\Toolbar;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Diagnostics view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractHtmlView
{
    /**
     * @var list<array{label: string, status: string, detail: string}>
     */
    protected $checks = [];

    /**
     * Stored values encrypted with an earlier key, if the user may encrypt them again.
     */
    protected int $outdatedSecrets = 0;

    public function display($tpl = null): void
    {
        ViewGuard::require($this->getCurrentUser(), 'smanlaytics.logs.view');

        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\DiagnosticsModel $model */
        $model        = $this->getModel();
        $this->checks = $model->getChecks();

        if ($this->getCurrentUser()->authorise('smanlaytics.credentials.manage', 'com_smanlaytics')) {
            $this->outdatedSecrets = $model->getOutdatedSecrets();
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_DIAGNOSTICS';
    }

    protected function getTitleIcon(): string
    {
        return 'health';
    }

    protected function addToolbarButtons(Toolbar $toolbar): void
    {
        $toolbar->linkButton('validate', 'COM_SMANLAYTICS_SUBMENU_VALIDATE')
            ->url('index.php?option=com_smanlaytics&view=validate')
            ->icon('icon-check-circle');
    }
}
