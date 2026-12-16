<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Analytics;

use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Analytics view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractHtmlView
{
    protected bool $hasData = false;

    public function display($tpl = null): void
    {
        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\AnalyticsModel $model */
        $model         = $this->getModel();
        $this->hasData = $model->hasData();

        $this->getDocument()->getWebAssetManager()->useStyle('com_smanlaytics.admin');

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_ANALYTICS';
    }

    protected function getTitleIcon(): string
    {
        return 'chart';
    }
}
