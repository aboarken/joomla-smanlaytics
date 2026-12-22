<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Analytics;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Toolbar;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\FilterState;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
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

    protected ?AnalyticsFilter $filter = null;

    /**
     * @var array<int, array{id: int, provider: string, name: string, timezone: string, currency: string}>
     */
    protected array $accounts = [];

    /**
     * @var list<array{key: string, kind: string, origin: string, accounts: int}>
     */
    protected array $metrics = [];

    protected string $metric = '';

    protected string $group = 'platform';

    /**
     * @var array<string, mixed>
     */
    protected array $series = [];

    /**
     * @var array<int, array<string, array{kind: string, origin: string, value: float, first: float, last: float, points: int}>>
     */
    protected array $perAccount = [];

    public function display($tpl = null): void
    {
        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\AnalyticsModel $model */
        $model         = $this->getModel();
        $this->hasData = $model->hasData();

        $wa = $this->getDocument()->getWebAssetManager();
        $wa->useStyle('com_smanlaytics.admin');

        $app       = Factory::getApplication();
        $component = $app->bootComponent('com_smanlaytics');

        if ($this->hasData && $component instanceof SmanlayticsComponent && $app instanceof CMSApplication) {
            $analytics    = $component->getAnalyticsService();
            $this->filter = FilterState::fromRequest($app);
            $all          = new AnalyticsFilter($this->filter->start, $this->filter->end, [], [], $this->filter->includePaid);

            $this->accounts = $analytics->accounts($all);
            $this->metrics  = $analytics->metrics($this->filter);
            $keys           = array_column($this->metrics, 'key');
            $requested      = (string) $app->getUserStateFromRequest('com_smanlaytics.analytics.metric', 'metric', 'core.impressions', 'string');
            $fallback       = \in_array('core.impressions', $keys, true) ? 'core.impressions' : ($keys[0] ?? '');
            $this->metric   = \in_array($requested, $keys, true) ? $requested : $fallback;
            $group          = (string) $app->getUserStateFromRequest('com_smanlaytics.analytics.group', 'group', 'platform', 'cmd');
            $this->group    = \in_array($group, ['platform', 'account', 'total'], true) ? $group : 'platform';

            if ($this->metric !== '') {
                $this->series     = $analytics->series($this->filter, $this->metric, $this->group);
                $this->perAccount = $analytics->perAccount($this->filter, [$this->metric]);
            }

            $wa->useScript('com_smanlaytics.charts');
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addToolbarButtons(Toolbar $toolbar): void
    {
        if ($this->filter === null || $this->metrics === [] || !$this->getCurrentUser()->authorise('smanlaytics.report.export', 'com_smanlaytics')) {
            return;
        }

        $token = Session::getFormToken();

        foreach (['csv' => 'COM_SMANLAYTICS_TOOLBAR_EXPORT_CSV', 'xlsx' => 'COM_SMANLAYTICS_TOOLBAR_EXPORT_XLSX'] as $format => $label) {
            $toolbar->linkButton('export-' . $format, $label)
                ->url(Route::_('index.php?option=com_smanlaytics&task=export.data&type=' . $format . '&' . $token . '=1', false))
                ->icon('icon-download');
        }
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
