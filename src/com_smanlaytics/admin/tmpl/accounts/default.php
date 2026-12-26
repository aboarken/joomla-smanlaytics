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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Accounts\HtmlView $this */

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$dateFmt   = Text::_('DATE_FORMAT_LC5');
$user      = $this->getCurrentUser();
$canEdit   = $user->authorise('core.edit', 'com_smanlaytics');
$canChange = $user->authorise('core.edit.state', 'com_smanlaytics');

$statusClass = [
    'active'          => 'bg-success',
    'reauth_required' => 'bg-warning text-dark',
    'error'           => 'bg-danger',
    'disabled'        => 'bg-secondary',
];
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&view=accounts'); ?>" method="post" name="adminForm" id="adminForm">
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
                        <table class="table" id="accountsList">
                            <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_ACCOUNTS_TABLE_CAPTION'); ?></caption>
                            <thead>
                                <tr>
                                    <td class="w-1 text-center">
                                        <?php echo HTMLHelper::_('grid.checkall'); ?>
                                    </td>
                                    <th scope="col" class="w-1 text-center">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_NAME', 'a.name', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-15">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_PROVIDER', 'a.provider', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-10">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_CONNECTION', 'a.status', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-15 d-none d-md-table-cell">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_LAST_SYNC', 'a.last_success_at', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="w-15 d-none d-md-table-cell">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_TOKEN_EXPIRES', 'token_expires', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="d-none d-lg-table-cell">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_LAST_ERROR'); ?>
                                    </th>
                                    <th scope="col" class="w-5 d-none d-md-table-cell">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($this->items as $i => $item) : ?>
                                    <tr class="row<?php echo $i % 2; ?>">
                                        <td class="text-center">
                                            <?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->name); ?>
                                        </td>
                                        <td class="text-center">
                                            <?php echo HTMLHelper::_('jgrid.published', $item->state, $i, 'accounts.', $canChange); ?>
                                        </td>
                                        <th scope="row">
                                            <div>
                                                <?php if ($item->checked_out) : ?>
                                                    <?php $canCheckin = $user->authorise('core.manage', 'com_checkin') || (int) $item->checked_out === (int) $user->id; ?>
                                                    <?php echo HTMLHelper::_('jgrid.checkedout', $i, $item->editor, $item->checked_out_time, 'accounts.', $canCheckin); ?>
                                                <?php endif; ?>
                                                <?php if ($canEdit) : ?>
                                                    <a href="<?php echo Route::_('index.php?option=com_smanlaytics&task=account.edit&id=' . (int) $item->id); ?>"><?php echo $this->escape($item->name); ?></a>
                                                <?php else : ?>
                                                    <?php echo $this->escape($item->name); ?>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($item->handle !== '') : ?>
                                                <div class="small text-body-secondary"><?php echo $this->escape($item->handle); ?></div>
                                            <?php endif; ?>
                                        </th>
                                        <td>
                                            <?php echo PlatformCatalog::icon($item->provider); ?>
                                            <?php echo $this->escape(PlatformCatalog::label($item->provider)); ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $statusClass[$item->status] ?? 'bg-secondary'; ?>"><?php echo Text::_('COM_SMANLAYTICS_STATUS_' . strtoupper($this->escape($item->status))); ?></span>
                                        </td>
                                        <td class="d-none d-md-table-cell">
                                            <?php echo $item->last_success_at ? HTMLHelper::_('date', $item->last_success_at, $dateFmt) : '&mdash;'; ?>
                                        </td>
                                        <td class="d-none d-md-table-cell">
                                            <?php echo $item->token_expires ? HTMLHelper::_('date', $item->token_expires, $dateFmt) : '&mdash;'; ?>
                                        </td>
                                        <td class="small d-none d-lg-table-cell">
                                            <?php echo $this->escape($item->last_error_message); ?>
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
