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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Reports\HtmlView $this */

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$dateFmt   = Text::_('DATE_FORMAT_LC5');
$user      = $this->getCurrentUser();
$canManage = $this->getCurrentUser()->authorise('smanlaytics.report.manage', 'com_smanlaytics');
$canExport = $this->getCurrentUser()->authorise('smanlaytics.report.export', 'com_smanlaytics');
$token     = \Joomla\CMS\Session\Session::getFormToken();
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&view=reports'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table" id="reportsList">
                            <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_REPORTS_TABLE_CAPTION'); ?></caption>
                            <thead>
                                <tr>
                                    <td class="w-1 text-center">
                                        <?php echo HTMLHelper::_('grid.checkall'); ?>
                                    </td>
                                    <th scope="col">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_TITLE', 'r.title', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-15">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_REPORT_TYPE', 'r.report_type', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-15">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_PERIOD'); ?>
                                    </th>
                                    <th scope="col" class="w-15">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_MODIFIED', 'r.modified', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-20"><?php echo Text::_('COM_SMANLAYTICS_HEADING_ACTIONS'); ?></th>
                                    <th scope="col" class="w-5">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'r.id', $listDirn, $listOrder); ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($this->items as $i => $item) : ?>
                                    <tr class="row<?php echo $i % 2; ?>">
                                        <td class="text-center">
                                            <?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->title); ?>
                                        </td>
                                        <th scope="row">
                                            <?php if ($item->checked_out) : ?>
                                                <?php $canCheckin = $user->authorise('core.manage', 'com_checkin') || (int) $item->checked_out === (int) $user->id; ?>
                                                <?php echo HTMLHelper::_('jgrid.checkedout', $i, $item->editor, $item->checked_out_time, 'reports.', $canCheckin); ?>
                                            <?php endif; ?>
                                            <?php if ($canManage) : ?>
                                                <a href="<?php echo Route::_('index.php?option=com_smanlaytics&task=report.edit&id=' . (int) $item->id); ?>"><?php echo $this->escape($item->title); ?></a>
                                            <?php else : ?>
                                                <?php echo $this->escape($item->title); ?>
                                            <?php endif; ?>
                                        </th>
                                        <td>
                                            <?php echo Text::_('COM_SMANLAYTICS_REPORT_TYPE_' . strtoupper($this->escape($item->report_type))); ?>
                                        </td>
                                        <td>
                                            <?php echo Text::_('COM_SMANLAYTICS_PERIOD_' . strtoupper($this->escape($item->period))); ?>
                                        </td>
                                        <td>
                                            <?php echo $item->modified ? HTMLHelper::_('date', $item->modified, $dateFmt) : '&mdash;'; ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <?php if ($canExport) : ?>
                                                <a class="btn btn-sm btn-primary" href="<?php echo Route::_('index.php?option=com_smanlaytics&view=report&layout=print&id=' . (int) $item->id); ?>"><span class="icon-eye" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_REPORT_VIEW'); ?></a>
                                                <a class="btn btn-sm btn-secondary" href="<?php echo Route::_('index.php?option=com_smanlaytics&task=export.report&type=csv&id=' . (int) $item->id . '&' . $token . '=1'); ?>"><span class="icon-download" aria-hidden="true"></span> CSV</a>
                                                <a class="btn btn-sm btn-secondary" href="<?php echo Route::_('index.php?option=com_smanlaytics&task=export.report&type=xlsx&id=' . (int) $item->id . '&' . $token . '=1'); ?>"><span class="icon-download" aria-hidden="true"></span> Excel</a>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo (int) $item->id; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>
                <?php echo $this->filterForm->renderControlFields(); ?>
            </div>
        </div>
    </div>
</form>
