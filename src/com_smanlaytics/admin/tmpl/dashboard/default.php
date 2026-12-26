<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ChartBuilder;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Dashboard\HtmlView $this */

$s       = $this->summary;
$layouts = JPATH_ADMINISTRATOR . '/components/com_smanlaytics/layouts';
$kpiKeys = array_values(array_unique(array_merge(
    array_filter(Presentation::CORE_ORDER, fn (string $k): bool => isset($this->totals[$k])),
    array_keys($this->totals)
)));

$steps = [
    [
        'done'  => $s->platforms_configured > 0,
        'title' => 'COM_SMANLAYTICS_SETUP_STEP_PLATFORM',
        'desc'  => 'COM_SMANLAYTICS_SETUP_STEP_PLATFORM_DESC',
        'link'  => 'index.php?option=com_smanlaytics&view=platforms',
    ],
    [
        'done'  => $s->accounts_total > 0,
        'title' => 'COM_SMANLAYTICS_SETUP_STEP_ACCOUNT',
        'desc'  => 'COM_SMANLAYTICS_SETUP_STEP_ACCOUNT_DESC',
        'link'  => 'index.php?option=com_smanlaytics&view=accounts',
    ],
    [
        'done'  => $s->metric_rows > 0,
        'title' => 'COM_SMANLAYTICS_SETUP_STEP_SYNC',
        'desc'  => 'COM_SMANLAYTICS_SETUP_STEP_SYNC_DESC',
        'link'  => 'index.php?option=com_smanlaytics&view=syncjobs',
    ],
];
?>
<div class="smanlaytics-dashboard">
    <?php if ($s->metric_rows === 0) : ?>
        <div class="card mb-4">
            <div class="card-header">
                <h2 class="h5 card-title mb-0"><?php echo Text::_('COM_SMANLAYTICS_SETUP_TITLE'); ?></h2>
            </div>
            <div class="card-body">
                <p class="text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_SETUP_INTRO'); ?></p>
                <ol class="list-group list-group-numbered">
                    <?php foreach ($steps as $step) : ?>
                        <li class="list-group-item d-flex justify-content-between align-items-start">
                            <div class="ms-2 me-auto">
                                <a class="fw-bold" href="<?php echo Route::_($step['link']); ?>"><?php echo Text::_($step['title']); ?></a>
                                <div class="small text-body-secondary"><?php echo Text::_($step['desc']); ?></div>
                            </div>
                            <?php if ($step['done']) : ?>
                                <span class="badge bg-success"><?php echo Text::_('COM_SMANLAYTICS_SETUP_DONE'); ?></span>
                            <?php else : ?>
                                <span class="badge bg-secondary"><?php echo Text::_('COM_SMANLAYTICS_SETUP_PENDING'); ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card h-100 smanlaytics-stat">
                <div class="card-body">
                    <div class="smanlaytics-stat__label"><?php echo Text::_('COM_SMANLAYTICS_STAT_ACCOUNTS'); ?></div>
                    <div class="smanlaytics-stat__value"><?php echo (int) $s->accounts_total; ?></div>
                    <div class="small text-body-secondary"><?php echo Text::sprintf('COM_SMANLAYTICS_STAT_ACCOUNTS_ACTIVE', (int) $s->accounts_active); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card h-100 smanlaytics-stat">
                <div class="card-body">
                    <div class="smanlaytics-stat__label"><?php echo Text::_('COM_SMANLAYTICS_STAT_ATTENTION'); ?></div>
                    <div class="smanlaytics-stat__value<?php echo $s->accounts_attention > 0 ? ' text-danger' : ''; ?>"><?php echo (int) $s->accounts_attention; ?></div>
                    <div class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_STAT_ATTENTION_DESC'); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card h-100 smanlaytics-stat">
                <div class="card-body">
                    <div class="smanlaytics-stat__label"><?php echo Text::_('COM_SMANLAYTICS_STAT_LAST_SYNC'); ?></div>
                    <div class="smanlaytics-stat__value smanlaytics-stat__value--small">
                        <?php echo $s->last_success_at ? HTMLHelper::_('date', $s->last_success_at, Text::_('DATE_FORMAT_LC5')) : Text::_('COM_SMANLAYTICS_NEVER'); ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card h-100 smanlaytics-stat">
                <div class="card-body">
                    <div class="smanlaytics-stat__label"><?php echo Text::_('COM_SMANLAYTICS_STAT_FAILED_JOBS'); ?></div>
                    <div class="smanlaytics-stat__value<?php echo $s->failed_jobs_24h > 0 ? ' text-danger' : ''; ?>"><?php echo (int) $s->failed_jobs_24h; ?></div>
                    <div class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_STAT_FAILED_JOBS_DESC'); ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($s->metric_rows === 0) : ?>
        <div class="alert alert-info">
            <span class="icon-info-circle" aria-hidden="true"></span>
            <?php echo Text::_('COM_SMANLAYTICS_NO_DATA_YET'); ?>
        </div>
    <?php else : ?>
        <?php echo LayoutHelper::render('filters', ['view' => 'dashboard', 'filter' => $this->filter, 'accounts' => $this->accounts], $layouts); ?>

        <h2 class="h4"><?php echo Text::_('COM_SMANLAYTICS_DASHBOARD_PERFORMANCE'); ?></h2>
        <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_DASHBOARD_TOTALS_NOTE'); ?></p>

        <?php if (!$this->totals) : ?>
            <div class="alert alert-info"><span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span> <?php echo Text::_('COM_SMANLAYTICS_NO_DATA_IN_RANGE'); ?></div>
        <?php else : ?>
            <div class="row g-3 mb-4" id="smanlaytics-kpis">
                <?php foreach ($kpiKeys as $key) : ?>
                    <?php $t = $this->totals[$key]; ?>
                    <div class="col-6 col-md-4 col-xl-3">
                        <div class="card h-100 smanlaytics-kpi" data-metric="<?php echo $this->escape($key); ?>">
                            <div class="card-body">
                                <div class="smanlaytics-stat__label"><?php echo $this->escape(Presentation::metricLabel($key)); ?></div>
                                <div class="smanlaytics-stat__value"><?php echo Presentation::number($t['value'], $t['kind']); ?></div>
                                <div class="smanlaytics-kpi__note">
                                    <?php echo $this->escape(Presentation::aggregateLabel($t['kind'])); ?> ·
                                    <?php echo Text::plural('COM_SMANLAYTICS_KPI_ACCOUNTS_N', $t['accounts'], $this->scopeAccounts); ?>
                                </div>
                                <?php if ($t['growth'] !== null) : ?>
                                    <div class="smanlaytics-kpi__note"><?php echo Text::sprintf('COM_SMANLAYTICS_KPI_GROWTH', Presentation::delta($t['growth']), $t['growthAccounts']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if ($this->engagementRate !== null) : ?>
                    <div class="col-6 col-md-4 col-xl-3">
                        <div class="card h-100 smanlaytics-kpi" data-metric="engagement_rate">
                            <div class="card-body">
                                <div class="smanlaytics-stat__label"><?php echo Text::_('COM_SMANLAYTICS_KPI_ENGAGEMENT_RATE'); ?></div>
                                <div class="smanlaytics-stat__value"><?php echo Presentation::percent($this->engagementRate['rate']); ?></div>
                                <div class="smanlaytics-kpi__note"><?php echo Text::plural('COM_SMANLAYTICS_KPI_ENGAGEMENT_RATE_NOTE', $this->engagementRate['accounts']); ?></div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="row g-3">
                <?php if ($this->followers['series']) : ?>
                    <div class="col-xl-6">
                        <?php echo LayoutHelper::render('chart', ChartBuilder::line('followers', Text::_('COM_SMANLAYTICS_CHART_FOLLOWERS'), $this->followers, Text::_('COM_SMANLAYTICS_CHART_FOLLOWERS_NOTE')), $layouts); ?>
                    </div>
                <?php endif; ?>
                <?php if ($this->engagements['series']) : ?>
                    <div class="col-xl-6">
                        <?php echo LayoutHelper::render('chart', ChartBuilder::line('engagements', Text::_('COM_SMANLAYTICS_CHART_ENGAGEMENTS'), $this->engagements, Text::_('COM_SMANLAYTICS_CHART_ENGAGEMENTS_NOTE')), $layouts); ?>
                    </div>
                <?php endif; ?>
                <?php if (\count($this->platformImpressions) > 0) : ?>
                    <div class="col-xl-6">
                        <?php echo LayoutHelper::render('chart', ChartBuilder::platformBars('platform-impressions', Text::_('COM_SMANLAYTICS_CHART_PLATFORM_IMPRESSIONS'), $this->platformImpressions, 'counter', Text::_('COM_SMANLAYTICS_CHART_PLATFORM_NOTE')), $layouts); ?>
                    </div>
                <?php endif; ?>
                <?php if ($this->topPosts) : ?>
                    <div class="col-xl-6">
                        <section class="card mb-3" aria-labelledby="top-posts-title">
                            <div class="card-header">
                                <h2 class="h5 card-title mb-0" id="top-posts-title"><?php echo Text::sprintf('COM_SMANLAYTICS_TOP_POSTS', $this->escape(Presentation::metricLabel($this->topPostsMetric))); ?></h2>
                            </div>
                            <div class="card-body">
                                <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_TOP_POSTS_NOTE'); ?></p>
                                <div class="table-responsive">
                                    <table class="table table-sm smanlaytics-numbers" id="topPosts">
                                        <thead>
                                            <tr>
                                                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_POST'); ?></th>
                                                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'); ?></th>
                                                <th scope="col" class="text-end"><?php echo $this->escape(Presentation::metricLabel($this->topPostsMetric)); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($this->topPosts as $post) : ?>
                                                <tr>
                                                    <th scope="row" class="fw-normal">
                                                        <?php $title = $post['title'] !== '' ? $post['title'] : Text::_('COM_SMANLAYTICS_UNTITLED'); ?>
                                                        <?php if ($post['permalink'] !== '') : ?>
                                                            <a href="<?php echo $this->escape($post['permalink']); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape($title); ?></a>
                                                        <?php else : ?>
                                                            <?php echo $this->escape($title); ?>
                                                        <?php endif; ?>
                                                        <div class="small text-body-secondary"><?php echo HTMLHelper::_('date', $post['published_at'], Text::_('DATE_FORMAT_LC4')); ?> · <?php echo $this->escape($post['account']); ?></div>
                                                    </th>
                                                    <td><?php echo $this->escape(Presentation::platformLabel($post['provider'])); ?></td>
                                                    <td class="text-end"><?php echo Presentation::number($post['value']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
