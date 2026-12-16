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
                    <table class="table" id="reportsList">
                        <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_REPORTS_TABLE_CAPTION'); ?></caption>
                        <thead>
                            <tr>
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
                                <th scope="col" class="w-5">
                                    <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'r.id', $listDirn, $listOrder); ?>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->items as $i => $item) : ?>
                                <tr class="row<?php echo $i % 2; ?>">
                                    <th scope="row">
                                        <?php echo $this->escape($item->title); ?>
                                    </th>
                                    <td>
                                        <?php echo Text::_('COM_SMANLAYTICS_REPORT_TYPE_' . strtoupper($this->escape($item->report_type))); ?>
                                    </td>
                                    <td>
                                        <?php echo $this->escape($item->period); ?>
                                    </td>
                                    <td>
                                        <?php echo $item->modified ? HTMLHelper::_('date', $item->modified, $dateFmt) : '&mdash;'; ?>
                                    </td>
                                    <td>
                                        <?php echo (int) $item->id; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>
                <?php echo $this->filterForm->renderControlFields(); ?>
            </div>
        </div>
    </div>
</form>
