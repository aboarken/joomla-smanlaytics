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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Diagnostics\HtmlView $this */

$badge = [
    'ok'      => ['bg-success', 'COM_SMANLAYTICS_DIAG_STATUS_OK'],
    'warning' => ['bg-warning text-dark', 'COM_SMANLAYTICS_DIAG_STATUS_WARNING'],
    'error'   => ['bg-danger', 'COM_SMANLAYTICS_DIAG_STATUS_ERROR'],
];
?>
<?php if ($this->outdatedSecrets > 0) : ?>
    <form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post" class="alert alert-warning" id="reencrypt-form">
        <p><?php echo Text::_('COM_SMANLAYTICS_REENCRYPT_DESC'); ?></p>
        <button type="submit" class="btn btn-primary"><span class="icon-key" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_REENCRYPT'); ?></button>
        <input type="hidden" name="task" value="diagnostics.reencrypt">
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
<?php endif; ?>
<div class="table-responsive">
    <table class="table" id="diagnosticsList">
        <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_DIAG_TABLE_CAPTION'); ?></caption>
        <thead>
            <tr>
                <th scope="col" class="w-25"><?php echo Text::_('COM_SMANLAYTICS_HEADING_CHECK'); ?></th>
                <th scope="col" class="w-10"><?php echo Text::_('COM_SMANLAYTICS_HEADING_STATUS'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_DETAIL'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->checks as $check) : ?>
                <tr>
                    <th scope="row"><?php echo $this->escape($check['label']); ?></th>
                    <td><span class="badge <?php echo $badge[$check['status']][0]; ?>"><?php echo Text::_($badge[$check['status']][1]); ?></span></td>
                    <td><?php echo $this->escape($check['detail']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
