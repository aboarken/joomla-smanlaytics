<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ChartBuilder;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Audience\HtmlView $this */

$layouts = JPATH_ADMINISTRATOR . '/components/com_smanlaytics/layouts';
?>
<?php if (!$this->hasData) : ?>
    <div class="px-4 py-5 my-5 text-center">
        <span class="fa-8x mb-4 icon-users" aria-hidden="true"></span>
        <h1 class="display-5 fw-bold"><?php echo Text::_('COM_SMANLAYTICS_AUDIENCE_EMPTYSTATE_TITLE'); ?></h1>
        <div class="col-lg-6 mx-auto">
            <p class="lead mb-4"><?php echo Text::_('COM_SMANLAYTICS_AUDIENCE_EMPTYSTATE_CONTENT'); ?></p>
            <a class="btn btn-primary btn-lg px-4" href="<?php echo Route::_('index.php?option=com_smanlaytics&view=accounts'); ?>"><?php echo Text::_('COM_SMANLAYTICS_GO_TO_ACCOUNTS'); ?></a>
        </div>
    </div>
<?php else : ?>
    <?php echo LayoutHelper::render('filters', ['view' => 'audience', 'filter' => $this->filter, 'accounts' => $this->accounts], $layouts); ?>
    <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_AUDIENCE_NOTE'); ?></p>
    <?php if (!$this->audience) : ?>
        <div class="alert alert-info"><span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span> <?php echo Text::_('COM_SMANLAYTICS_AUDIENCE_NONE_IN_RANGE'); ?></div>
    <?php endif; ?>
    <?php foreach ($this->audience as $accountId => $data) : ?>
        <?php
        $account = $this->accounts[$accountId] ?? null;

        if ($account === null) {
            continue;
        }

        $groups = [];

        foreach ($data['rows'] as $row) {
            $groups[$row['dimension'] . '|' . $row['metric']][$row['value']] = $row['amount'];
        }
        ?>
        <h2 class="h4 mt-3"><?php echo $this->escape(Presentation::platformLabel($account['provider']) . ': ' . $account['name']); ?></h2>
        <p class="small text-body-secondary"><?php echo Text::sprintf('COM_SMANLAYTICS_AUDIENCE_CAPTURED', HTMLHelper::_('date', $data['captured'], Text::_('DATE_FORMAT_LC4'), false)); ?></p>
        <div class="row g-3">
            <?php foreach ($groups as $group => $values) : ?>
                <?php [$dimension, $metric] = explode('|', $group, 2); ?>
                <div class="col-xl-6">
                    <?php echo LayoutHelper::render('chart', ChartBuilder::breakdown(
                        'audience-' . $accountId . '-' . md5($group),
                        Presentation::dimensionLabel($dimension),
                        $values,
                        Presentation::platformSlot($account['provider']),
                        Presentation::metricLabel($metric)
                    ), $layouts); ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
