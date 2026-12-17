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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Account\HtmlView $this */

$this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate');
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&layout=edit&id=' . (int) $this->item->id); ?>" method="post" name="adminForm" id="account-form" class="form-validate">
    <div class="main-card p-4">
        <div class="row">
            <div class="col-lg-8">
                <?php echo $this->form->renderFieldset('details'); ?>
            </div>
            <div class="col-lg-4">
                <dl class="small">
                    <dt><?php echo Text::_('COM_SMANLAYTICS_HEADING_PROVIDER'); ?></dt>
                    <dd><?php echo $this->escape(PlatformCatalog::label($this->item->provider)); ?></dd>
                    <dt><?php echo Text::_('COM_SMANLAYTICS_HEADING_TYPE'); ?></dt>
                    <dd><?php echo $this->escape($this->item->account_type); ?></dd>
                    <dt><?php echo Text::_('COM_SMANLAYTICS_HEADING_EXTERNAL_ID'); ?></dt>
                    <dd><code><?php echo $this->escape($this->item->external_id); ?></code></dd>
                    <dt><?php echo Text::_('COM_SMANLAYTICS_HEADING_STATUS'); ?></dt>
                    <dd><?php echo Text::_('COM_SMANLAYTICS_STATUS_' . strtoupper($this->escape($this->item->status))); ?></dd>
                    <dt><?php echo Text::_('COM_SMANLAYTICS_HEADING_LAST_SYNC'); ?></dt>
                    <dd><?php echo $this->item->last_success_at ? HTMLHelper::_('date', $this->item->last_success_at, Text::_('DATE_FORMAT_LC5')) : Text::_('COM_SMANLAYTICS_NEVER'); ?></dd>
                    <?php if ($this->item->last_error_message !== '') : ?>
                        <dt><?php echo Text::_('COM_SMANLAYTICS_HEADING_LAST_ERROR'); ?></dt>
                        <dd><?php echo $this->escape($this->item->last_error_message); ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
    <?php echo $this->form->renderControlFields(); ?>
</form>
