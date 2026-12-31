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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Connect\HtmlView $this */
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post" name="adminForm" id="adminForm">
    <?php if (!$this->pending) : ?>
        <div class="alert alert-info">
            <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
            <?php echo Text::_('COM_SMANLAYTICS_SELECT_NOTHING_PENDING'); ?>
        </div>
    <?php else : ?>
        <p class="lead">
            <?php echo Text::sprintf('COM_SMANLAYTICS_SELECT_INTRO', $this->escape($this->connectionName)); ?>
        </p>
        <div class="table-responsive">
            <table class="table" id="pendingList">
                <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_SELECT_TABLE_CAPTION'); ?></caption>
                <thead>
                    <tr>
                        <td class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></td>
                        <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_NAME'); ?></th>
                        <th scope="col" class="w-15"><?php echo Text::_('COM_SMANLAYTICS_HEADING_TYPE'); ?></th>
                        <th scope="col" class="w-20 d-none d-md-table-cell"><?php echo Text::_('COM_SMANLAYTICS_HEADING_EXTERNAL_ID'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->pending as $i => $account) : ?>
                        <tr>
                            <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, $account->id, false, 'cid', 'cb', $account->name); ?></td>
                            <th scope="row">
                                <?php echo $this->escape($account->name); ?>
                                <?php if ($account->handle !== '') : ?>
                                    <div class="small text-body-secondary"><?php echo $this->escape($account->handle); ?></div>
                                <?php endif; ?>
                            </th>
                            <td><?php echo $this->escape($account->account_type); ?></td>
                            <td class="small d-none d-md-table-cell"><code><?php echo $this->escape($account->external_id); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"<?php echo $this->pending ? '' : ' disabled'; ?>><?php echo Text::_('COM_SMANLAYTICS_SELECT_CONFIRM'); ?></button>
        <button type="submit" class="btn btn-secondary" form="smanlaytics-cancel-form"><?php echo Text::_('COM_SMANLAYTICS_SELECT_CANCEL'); ?></button>
    </div>

    <input type="hidden" name="task" value="oauth.confirm">
    <input type="hidden" name="connection" value="<?php echo (int) $this->connectionId; ?>">
    <input type="hidden" name="boxchecked" value="0">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post" id="smanlaytics-cancel-form">
    <input type="hidden" name="task" value="oauth.confirm">
    <input type="hidden" name="connection" value="<?php echo (int) $this->connectionId; ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
