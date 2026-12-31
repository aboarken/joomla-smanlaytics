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
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ChartBuilder;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsService;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Analytics\HtmlView $this */

$layouts = JPATH_ADMINISTRATOR . '/components/com_smanlaytics/layouts';
?>
<?php if (!$this->hasData) : ?>
    <div class="px-4 py-5 my-5 text-center">
        <span class="fa-8x mb-4 icon-chart" aria-hidden="true"></span>
        <h2 class="display-5 fw-bold"><?php echo Text::_('COM_SMANLAYTICS_ANALYTICS_EMPTYSTATE_TITLE'); ?></h2>
        <div class="col-lg-6 mx-auto">
            <p class="lead mb-4"><?php echo Text::_('COM_SMANLAYTICS_ANALYTICS_EMPTYSTATE_CONTENT'); ?></p>
            <a class="btn btn-primary btn-lg px-4" href="<?php echo Route::_('index.php?option=com_smanlaytics&view=accounts'); ?>"><?php echo Text::_('COM_SMANLAYTICS_GO_TO_ACCOUNTS'); ?></a>
        </div>
    </div>
<?php else : ?>
    <?php
    $metricOptions = [];

    foreach ($this->metrics as $m) {
        $platform = Presentation::metricPlatform($m['key']);
        $label    = ($platform !== '' ? $platform . ': ' : '') . Presentation::metricLabel($m['key']);

        if ($m['origin'] === 'paid') {
            $label .= ' (' . Text::_('COM_SMANLAYTICS_ORIGIN_PAID') . ')';
        }

        $metricOptions[$m['key']] = $label;
    }

    $kind = $this->series['kind'] ?? 'counter';
    echo LayoutHelper::render('filters', [
        'view'     => 'analytics',
        'filter'   => $this->filter,
        'accounts' => $this->accounts,
        'extra'    => [
            'metric' => ['label' => Text::_('COM_SMANLAYTICS_FILTER_METRIC'), 'value' => $this->metric, 'options' => $metricOptions],
            'group'  => ['label' => Text::_('COM_SMANLAYTICS_FILTER_GROUP'), 'value' => $this->group, 'options' => [
                'platform' => Text::_('COM_SMANLAYTICS_GROUP_PLATFORM'),
                'account'  => Text::_('COM_SMANLAYTICS_GROUP_ACCOUNT'),
                'total'    => Text::_('COM_SMANLAYTICS_GROUP_TOTAL'),
            ]],
        ],
    ], $layouts);
    ?>
    <?php if ($this->metric === '' || empty($this->series['series'])) : ?>
        <div class="alert alert-info"><span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span> <?php echo Text::_('COM_SMANLAYTICS_NO_DATA_IN_RANGE'); ?></div>
    <?php else : ?>
        <?php
        $title = $metricOptions[$this->metric] ?? Presentation::metricLabel($this->metric);
        $note  = Text::_('COM_SMANLAYTICS_KIND_NOTE_' . strtoupper($kind));

        if ($kind === 'ratio' && $this->group !== 'account') {
            $note .= ' ' . Text::_('COM_SMANLAYTICS_RATIO_PER_ACCOUNT');
        }

        echo LayoutHelper::render('chart', ChartBuilder::line('analytics', $title, $this->series, $note, $this->metric, AnalyticsService::isMoney($this->metric) ? $this->accounts : []), $layouts);
        ?>
        <section class="card" aria-labelledby="by-account-title">
            <div class="card-header">
                <h2 class="h5 card-title mb-0" id="by-account-title"><span class="icon-address-book" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_BY_ACCOUNT'); ?></h2>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm smanlaytics-numbers" id="analyticsByAccount" aria-labelledby="by-account-title">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'); ?></th>
                                <th scope="col" class="text-end"><?php echo $this->escape(Presentation::aggregateLabel($kind)); ?></th>
                                <th scope="col" class="text-end"><?php echo Text::_('COM_SMANLAYTICS_HEADING_DAYS_REPORTED'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->accounts as $id => $account) : ?>
                                <?php if (!isset($this->perAccount[$id][$this->metric])) {
                                    continue;
                                } ?>
                                <?php $m = $this->perAccount[$id][$this->metric]; ?>
                                <tr>
                                    <th scope="row" class="fw-normal"><?php echo $this->escape($account['name']); ?></th>
                                    <td><?php echo $this->escape(Presentation::platformLabel($account['provider'])); ?></td>
                                    <td class="text-end"><?php echo AnalyticsService::isMoney($this->metric) ? $this->escape(Presentation::money($m['value'], $account['currency'])) : Presentation::number($m['value'], $m['kind'], $this->metric); ?></td>
                                    <td class="text-end"><?php echo (int) $m['points']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="small text-body-secondary mb-0"><?php echo Text::_('COM_SMANLAYTICS_BY_ACCOUNT_NOTE'); ?></p>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>
