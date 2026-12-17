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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Platform\HtmlView $this */

$this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate');
$capabilities = $this->provider?->getCapabilities();
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&layout=edit&id=' . (int) $this->item->id); ?>" method="post" name="adminForm" id="platform-form" class="form-validate">
    <div class="main-card p-4">
        <h2 class="h4"><?php echo $this->escape($this->provider ? $this->provider->getName() : $this->item->provider); ?></h2>

        <?php if (!$this->provider) : ?>
            <div class="alert alert-warning"><?php echo Text::_('COM_SMANLAYTICS_ERROR_PLUGIN_REQUIRED'); ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-7">
                <?php echo $this->form->renderFieldset('credentials'); ?>
                <?php if ($this->item->has_secret) : ?>
                    <p class="small text-body-secondary"><span class="icon-lock" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_SECRET_STORED'); ?></p>
                <?php endif; ?>
                <?php echo $this->form->renderFieldset('settings'); ?>
            </div>
            <div class="col-lg-5">
                <div class="card mb-3">
                    <div class="card-body">
                        <h3 class="h6"><?php echo Text::_('COM_SMANLAYTICS_REDIRECT_URI'); ?></h3>
                        <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_REDIRECT_URI_DESC'); ?></p>
                        <input type="text" class="form-control" readonly value="<?php echo $this->escape($this->redirectUri); ?>" aria-label="<?php echo Text::_('COM_SMANLAYTICS_REDIRECT_URI'); ?>" id="smanlaytics-redirect-uri">
                    </div>
                </div>
                <?php if ($capabilities && $capabilities->scopes) : ?>
                    <div class="card mb-3">
                        <div class="card-body">
                            <h3 class="h6"><?php echo Text::_('COM_SMANLAYTICS_CONNECT_SCOPES'); ?></h3>
                            <ul class="small mb-0">
                                <?php foreach ($capabilities->scopes as $scope) : ?>
                                    <li><code><?php echo $this->escape($scope); ?></code></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($capabilities && str_starts_with($capabilities->documentationUrl, 'https://')) : ?>
                    <a href="<?php echo $this->escape($capabilities->documentationUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_SMANLAYTICS_PLATFORM_DOCS'); ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php echo $this->form->renderControlFields(); ?>
</form>
