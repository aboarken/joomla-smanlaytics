<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Base class of the component's HTML views: title and common toolbar buttons.
 *
 * @since  0.2.0
 */
abstract class AbstractHtmlView extends BaseHtmlView
{
    /**
     * Language key of the toolbar title.
     */
    abstract protected function getTitleKey(): string;

    /**
     * Icon class of the toolbar title.
     */
    abstract protected function getTitleIcon(): string;

    public function display($tpl = null): void
    {
        $this->getDocument()->getWebAssetManager()->useStyle('com_smanlaytics.admin')->useScript('com_smanlaytics.admin');
        Text::script('COM_SMANLAYTICS_SYNC_BUSY');

        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        $canDo   = ContentHelper::getActions('com_smanlaytics');
        $toolbar = $this->getToolbar();

        ToolbarHelper::title(Text::_($this->getTitleKey()), $this->getTitleIcon());

        $this->addToolbarButtons($toolbar);

        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            $toolbar->preferences('com_smanlaytics');
        }
    }

    /**
     * Hook for view-specific toolbar buttons.
     */
    protected function addToolbarButtons(Toolbar $toolbar): void
    {
    }

    /**
     * The document toolbar. Only HTML documents have one.
     */
    protected function getToolbar(): Toolbar
    {
        $document = $this->getDocument();
        $toolbar  = $document instanceof HtmlDocument ? $document->getToolbar() : null;

        if ($toolbar === null) {
            throw new \RuntimeException('The toolbar is only available in HTML documents.');
        }

        return $toolbar;
    }
}
