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
use Joomla\CMS\Router\Route;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Report\HtmlView $this */

$this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate')->useScript('showon');
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&layout=edit&id=' . (int) ($this->item->id ?? 0)); ?>" method="post" name="adminForm" id="report-form" class="form-validate">
    <div class="main-card p-4">
        <div class="row">
            <div class="col-lg-8">
                <?php echo $this->form->renderFieldset('details'); ?>
            </div>
            <div class="col-lg-4">
                <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_REPORT_EDIT_HELP'); ?></p>
            </div>
        </div>
    </div>
    <?php echo $this->form->renderControlFields(); ?>
</form>
