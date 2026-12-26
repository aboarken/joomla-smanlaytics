<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Platforms;

use Joomla\CMS\Toolbar\Toolbar;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Platforms view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractHtmlView
{
    /**
     * @var list<object>
     */
    protected $items = [];

    public function display($tpl = null): void
    {
        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\PlatformsModel $model */
        $model       = $this->getModel();
        $this->items = $model->getItems();


        $this->addToolbar();

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_PLATFORMS';
    }

    protected function getTitleIcon(): string
    {
        return 'plug';
    }

    protected function addToolbarButtons(Toolbar $toolbar): void
    {
        if ($this->getCurrentUser()->authorise('smanlaytics.logs.view', 'com_smanlaytics')) {
            $toolbar->linkButton('diagnostics', 'COM_SMANLAYTICS_TOOLBAR_DIAGNOSTICS')
                ->url('index.php?option=com_smanlaytics&view=diagnostics')
                ->icon('icon-health');
        }
    }
}
