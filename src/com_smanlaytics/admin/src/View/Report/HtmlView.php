<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Report;

use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ViewGuard;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\FilterState;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AdvertisingService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\ReportBuilder;
use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractHtmlView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Edit form (layout "edit") and printable report (layout "print") of a saved report.
 *
 * @since  0.10.0
 */
class HtmlView extends AbstractHtmlView
{
    use ComponentTrait;

    /**
     * @var \Joomla\CMS\Form\Form|false
     */
    protected $form;

    /**
     * @var object|false
     */
    protected $item;

    protected ?AnalyticsFilter $filter = null;

    /**
     * @var list<array{title: string, head: list<string>, rows: list<list<string|int|float|null>>, kinds?: list<string>}>
     */
    protected array $sections = [];

    /**
     * @var list<array<string, mixed>>
     */
    protected array $charts = [];

    protected string $exportToken = '';

    public function display($tpl = null): void
    {
        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\ReportModel $model */
        $model      = $this->getModel();
        $this->item = $model->getItem();

        if ($this->getLayout() === 'print') {
            $this->displayPrint($tpl);

            return;
        }

        ViewGuard::require($this->getCurrentUser(), 'smanlaytics.report.manage');

        $this->form = $model->getForm();

        if (\count($errors = $model->getErrors())) {
            throw new GenericDataException(implode("\n", $errors), 500);
        }

        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $this->addToolbar();
        $this->form->addControlField('task');

        parent::display($tpl);
    }

    private function displayPrint(?string $tpl): void
    {
        $app = Factory::getApplication();

        if (!$this->item || empty($this->item->id)) {
            throw new GenericDataException(Text::_('COM_SMANLAYTICS_REPORT_NOT_FOUND'), 404);
        }

        if (!$this->getCurrentUser()->authorise('smanlaytics.report.export', 'com_smanlaytics')) {
            throw new \Joomla\CMS\Access\Exception\NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $analytics    = $this->smanlaytics()->getAnalyticsService();
        $config       = \is_array($this->item->config) ? $this->item->config : [];
        $this->filter = ReportBuilder::filterFor(
            (string) $this->item->period,
            $config,
            $app instanceof CMSApplication ? FilterState::timezone($app) : new \DateTimeZone('UTC')
        );

        // This report always shows paid figures; its heading must say so.
        if ((string) $this->item->report_type === 'advertising') {
            $this->filter = AdvertisingService::withPaid($this->filter);
        }

        $this->sections    = (new ReportBuilder($analytics))->build((string) $this->item->report_type, $this->filter);
        $this->exportToken = Session::getFormToken();

        $chartKeys = match ((string) $this->item->report_type) {
            'growth'     => [['core.followers', 'platform']],
            'engagement' => [['core.engagements', 'total']],
            'overview'   => [['core.followers', 'platform'], ['core.impressions', 'platform']],
            default      => [],
        };

        foreach ($chartKeys as [$key, $group]) {
            $series = $analytics->series($this->filter, $key, $group);

            if ($series['series']) {
                $this->charts[] = ['key' => $key, 'series' => $series];
            }
        }

        $wa = $this->getDocument()->getWebAssetManager();
        $wa->useScript('com_smanlaytics.charts');

        ToolbarHelper::title(Text::_('COM_SMANLAYTICS_TITLE_REPORT_VIEW'), 'clipboard');
        $toolbar = $this->getToolbar();
        $toolbar->linkButton('back', 'JTOOLBAR_BACK')->url(Route::_('index.php?option=com_smanlaytics&view=reports', false))->icon('icon-arrow-left');

        parent::display($tpl);
    }

    protected function getTitleKey(): string
    {
        return empty($this->item->id) ? 'COM_SMANLAYTICS_TITLE_REPORT_NEW' : 'COM_SMANLAYTICS_TITLE_REPORT_EDIT';
    }

    protected function getTitleIcon(): string
    {
        return 'clipboard';
    }

    protected function addToolbar(): void
    {
        $toolbar = $this->getToolbar();

        ToolbarHelper::title(Text::_($this->getTitleKey()), $this->getTitleIcon());

        $toolbar->apply('report.apply');
        $toolbar->save('report.save');
        $toolbar->cancel('report.cancel', empty($this->item->id) ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
    }
}
