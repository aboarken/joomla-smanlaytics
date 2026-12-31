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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Report\HtmlView $this */

$layouts = JPATH_ADMINISTRATOR . '/components/com_smanlaytics/layouts';
$filter  = $this->filter;
$base    = 'index.php?option=com_smanlaytics&task=export.report&id=' . (int) $this->item->id . '&' . $this->exportToken . '=1&type=';

$cell = static function (mixed $value, string $kind = 'counter'): string {
    if ($value === null) {
        return '—';
    }

    return \is_float($value) || \is_int($value) ? Presentation::number((float) $value, $kind) : (string) $value;
};
?>
<div class="smanlaytics-report">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-3">
        <div>
            <h2 class="h3 mb-1"><?php echo $this->escape($this->item->title); ?></h2>
            <p class="text-body-secondary mb-0">
                <?php echo Text::_('COM_SMANLAYTICS_REPORT_TYPE_' . strtoupper($this->escape($this->item->report_type))); ?> ·
                <?php echo HTMLHelper::_('date', $filter->startDate(), Text::_('DATE_FORMAT_LC4'), false); ?> –
                <?php echo HTMLHelper::_('date', $filter->endDate(), Text::_('DATE_FORMAT_LC4'), false); ?> ·
                <?php echo Text::_($filter->includePaid ? 'COM_SMANLAYTICS_FILTER_PAID_INCLUDED' : 'COM_SMANLAYTICS_FILTER_ORGANIC_ONLY'); ?>
            </p>
            <p class="small text-body-secondary mb-0"><?php echo Text::sprintf('COM_SMANLAYTICS_REPORT_GENERATED', HTMLHelper::_('date', 'now', Text::_('DATE_FORMAT_LC5'))); ?></p>
        </div>
        <div class="smanlaytics-noprint d-flex gap-2">
            <button type="button" class="btn btn-primary" data-smanlaytics-print><span class="icon-print" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_REPORT_PRINT'); ?></button>
            <a class="btn btn-secondary" href="<?php echo Route::_($base . 'csv'); ?>"><span class="icon-download" aria-hidden="true"></span> CSV</a>
            <a class="btn btn-secondary" href="<?php echo Route::_($base . 'xlsx'); ?>"><span class="icon-download" aria-hidden="true"></span> Excel</a>
        </div>
    </div>

    <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_DASHBOARD_TOTALS_NOTE'); ?></p>

    <?php foreach ($this->charts as $i => $chart) : ?>
        <?php echo LayoutHelper::render('chart', ChartBuilder::line('report-' . $i, Presentation::metricLabel($chart['key']), $chart['series']), $layouts); ?>
    <?php endforeach; ?>

    <?php foreach ($this->sections as $s => $section) : ?>
        <section class="card mb-3" aria-labelledby="section-<?php echo $s; ?>">
            <div class="card-header">
                <h2 class="h5 card-title mb-0" id="section-<?php echo $s; ?>"><?php echo $this->escape($section['title']); ?></h2>
            </div>
            <div class="card-body">
                <?php if (!$section['rows']) : ?>
                    <p class="mb-0 text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_NO_DATA_IN_RANGE'); ?></p>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table table-sm smanlaytics-numbers" aria-labelledby="section-<?php echo $s; ?>">
                            <thead>
                                <tr>
                                    <?php foreach ($section['head'] as $h => $head) : ?>
                                        <th scope="col"<?php echo $h > 0 ? ' class="text-end"' : ''; ?>><?php echo $this->escape($head); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($section['rows'] as $r => $row) : ?>
                                    <tr>
                                        <?php foreach ($row as $c => $value) : ?>
                                            <?php $kind = $section['kinds'][$r] ?? 'counter'; ?>
                                            <?php if ($c === 0) : ?>
                                                <th scope="row" class="fw-normal"><?php echo $this->escape($cell($value)); ?></th>
                                            <?php elseif (\is_string($value) && str_starts_with($value, 'https://')) : ?>
                                                <td class="text-end"><a href="<?php echo $this->escape($value); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_SMANLAYTICS_OPEN'); ?><?php echo Presentation::newWindowHint(); ?></a></td>
                                            <?php else : ?>
                                                <td class="text-end"><?php echo $this->escape($cell($value, $kind)); ?></td>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
