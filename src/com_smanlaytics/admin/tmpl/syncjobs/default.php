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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Syncjobs\HtmlView $this */

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$dateFmt   = Text::_('DATE_FORMAT_LC5');
$statusClass = [
    'queued'   => 'bg-info',
    'running'  => 'bg-primary',
    'done'     => 'bg-success',
    'failed'   => 'bg-danger',
    'partial'  => 'bg-warning text-dark',
];
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&view=syncjobs'); ?>" method="post" name="adminForm" id="adminForm">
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
                        <table class="table" id="syncjobsList">
                            <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_SYNC_TABLE_CAPTION'); ?></caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="w-5">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'j.id', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'); ?>
                                    </th>
                                    <th scope="col" class="w-15">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_JOB_TYPE'); ?>
                                    </th>
                                    <th scope="col" class="w-10">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_STATUS', 'j.status', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-5 d-none d-md-table-cell">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_ATTEMPTS'); ?>
                                    </th>
                                    <th scope="col" class="w-15 d-none d-md-table-cell">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_CREATED', 'j.created', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-15 d-none d-md-table-cell">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_FINISHED'); ?>
                                    </th>
                                    <th scope="col" class="d-none d-lg-table-cell">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_LAST_ERROR'); ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($this->items as $i => $item) : ?>
                                    <tr class="row<?php echo $i % 2; ?>">
                                        <td>
                                            <?php echo (int) $item->id; ?>
                                        </td>
                                        <th scope="row">
                                            <?php if ($item->account_name !== null) : ?>
                                                <?php echo $this->escape($item->account_name); ?> <span class="small text-body-secondary">(<?php echo $this->escape(PlatformCatalog::label((string) $item->provider)); ?>)</span>
                                            <?php else : ?>
                                                <?php echo Text::sprintf('COM_SMANLAYTICS_ACCOUNT_DELETED', (int) $item->account_id); ?>
                                            <?php endif; ?>
                                        </th>
                                        <td>
                                            <?php echo Text::_('COM_SMANLAYTICS_JOB_TYPE_' . strtoupper($this->escape($item->job_type))); ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $statusClass[$item->status] ?? 'bg-secondary'; ?>"><?php echo Text::_('COM_SMANLAYTICS_STATUS_' . strtoupper($this->escape($item->status))); ?></span>
                                        </td>
                                        <td class="d-none d-md-table-cell">
                                            <?php echo (int) $item->attempts; ?>
                                        </td>
                                        <td class="d-none d-md-table-cell">
                                            <?php echo $item->created ? HTMLHelper::_('date', $item->created, $dateFmt) : '&mdash;'; ?>
                                        </td>
                                        <td class="d-none d-md-table-cell">
                                            <?php echo $item->finished_at ? HTMLHelper::_('date', $item->finished_at, $dateFmt) : '&mdash;'; ?>
                                        </td>
                                        <td class="small d-none d-lg-table-cell">
                                            <?php echo $this->escape($item->error_message); ?>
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
