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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Logs\HtmlView $this */

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$dateFmt   = Text::_('DATE_FORMAT_LC5');
$levelClass = [
    'debug'   => 'bg-secondary',
    'info'    => 'bg-info',
    'warning' => 'bg-warning text-dark',
    'error'   => 'bg-danger',
];
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&view=logs'); ?>" method="post" name="adminForm" id="adminForm">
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
                        <table class="table" id="logsList">
                            <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_LOGS_TABLE_CAPTION'); ?></caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="w-15">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_CREATED', 'l.created', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-10">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_LEVEL', 'l.level', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_MESSAGE'); ?>
                                    </th>
                                    <th scope="col" class="w-10 d-none d-md-table-cell">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_PROVIDER'); ?>
                                    </th>
                                    <th scope="col" class="w-15 d-none d-md-table-cell">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'); ?>
                                    </th>
                                    <th scope="col" class="w-5 d-none d-md-table-cell">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'l.id', $listDirn, $listOrder); ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($this->items as $i => $item) : ?>
                                    <tr class="row<?php echo $i % 2; ?>">
                                        <td>
                                            <?php echo HTMLHelper::_('date', $item->created, Text::_('DATE_FORMAT_LC6')); ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $levelClass[$item->level] ?? 'bg-secondary'; ?>"><?php echo Text::_('COM_SMANLAYTICS_LEVEL_' . strtoupper($this->escape($item->level))); ?></span>
                                        </td>
                                        <th scope="row">
                                            <?php echo $this->escape($item->message); ?>
                                        </th>
                                        <td class="d-none d-md-table-cell">
                                            <?php echo $item->provider !== '' ? $this->escape(PlatformCatalog::label($item->provider)) : '&mdash;'; ?>
                                        </td>
                                        <td class="d-none d-md-table-cell">
                                            <?php echo $item->account_name !== null ? $this->escape($item->account_name) : '&mdash;'; ?>
                                        </td>
                                        <td class="d-none d-md-table-cell">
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
