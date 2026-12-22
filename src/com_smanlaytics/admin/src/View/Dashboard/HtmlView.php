<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Dashboard;

use Joomla\CMS\Factory;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\FilterState;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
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

    protected AnalyticsFilter $filter;

    /**
     * @var array<int, array{id: int, provider: string, name: string, timezone: string, currency: string}>
     */
    protected array $accounts = [];

    /**
     * @var array<string, array{kind: string, value: float, accounts: int, growth: float|null, growthAccounts: int}>
     */
    protected array $totals = [];

    /**
     * @var array{rate: float, accounts: int}|null
     */
    protected ?array $engagementRate = null;

    /**
     * @var array<string, mixed>
     */
    protected array $followers = [];

    /**
     * @var array<string, mixed>
     */
    protected array $engagements = [];

    /**
     * @var array<string, array{value: float, accounts: int}>
     */
    protected array $platformImpressions = [];

    /**
     * @var list<array<string, mixed>>
     */
    protected array $topPosts = [];

    protected string $topPostsMetric = '';

    /**
     * Accounts covered by the current filter.
     */
    protected int $scopeAccounts = 0;

    public function display($tpl = null): void
    {
        /** @var \Smanlaytics\Component\Smanlaytics\Administrator\Model\DashboardModel $model */
        $model         = $this->getModel();
        $this->summary = $model->getSummary();

        if ($this->summary->metric_rows > 0) {
            $app       = Factory::getApplication();
            $component = $app->bootComponent('com_smanlaytics');

            if ($component instanceof SmanlayticsComponent && $app instanceof \Joomla\CMS\Application\CMSApplication) {
                $analytics    = $component->getAnalyticsService();
                $this->filter = FilterState::fromRequest($app);
                $all          = new AnalyticsFilter($this->filter->start, $this->filter->end, [], [], $this->filter->includePaid);

                $this->accounts            = $analytics->accounts($all);
                $this->scopeAccounts       = \count($analytics->accounts($this->filter));
                $this->totals              = $analytics->totals($this->filter);
                $this->engagementRate      = $analytics->engagementRate($this->filter);
                $this->followers           = $analytics->series($this->filter, 'core.followers', 'platform');
                $this->engagements         = $analytics->series($this->filter, 'core.engagements', 'total');
                $this->platformImpressions = $analytics->byPlatform($this->filter, 'core.impressions');

                $postKeys             = $analytics->postMetricKeys($this->filter);
                $preferred            = array_intersect(['core.video_views', 'core.impressions', 'core.reactions'], $postKeys);
                $this->topPostsMetric = current($preferred) ?: ($postKeys[0] ?? '');
                $this->topPosts       = $this->topPostsMetric !== '' ? $analytics->topPosts($this->filter, $this->topPostsMetric, 10) : [];

                $this->getDocument()->getWebAssetManager()->useScript('com_smanlaytics.charts');
            }
        }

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
