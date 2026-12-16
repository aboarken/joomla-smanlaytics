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
use Joomla\CMS\Router\Route;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Dashboard\HtmlView $this */

$s = $this->summary;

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
            <div class="card-body">
                <h2 class="card-title h4"><?php echo Text::_('COM_SMANLAYTICS_SETUP_TITLE'); ?></h2>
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

    <div class="card">
        <div class="card-body">
            <h2 class="card-title h4"><?php echo Text::_('COM_SMANLAYTICS_DASHBOARD_PERFORMANCE'); ?></h2>
            <?php if ($s->metric_rows === 0) : ?>
                <div class="alert alert-info mb-0">
                    <span class="icon-info-circle" aria-hidden="true"></span>
                    <?php echo Text::_('COM_SMANLAYTICS_NO_DATA_YET'); ?>
                </div>
            <?php else : ?>
                <p class="mb-0"><?php echo Text::sprintf('COM_SMANLAYTICS_DASHBOARD_DATA_POINTS', (int) $s->metric_rows); ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>
