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
                        <textarea class="form-control text-break" readonly rows="3" aria-label="<?php echo Text::_('COM_SMANLAYTICS_REDIRECT_URI'); ?>" id="smanlaytics-redirect-uri"><?php echo $this->escape($this->redirectUri); ?></textarea>
                    </div>
                </div>
                <?php if ($capabilities && $capabilities->scopes && !$this->setupSteps) : ?>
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

        <?php if ($this->setupSteps) : ?>
            <section class="card mt-3" id="smanlaytics-setup" aria-labelledby="smanlaytics-setup-title">
                <div class="card-body">
                    <h3 class="h5" id="smanlaytics-setup-title"><?php echo Text::_('COM_SMANLAYTICS_SETUP_GUIDE_TITLE'); ?></h3>
                    <p class="text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_SETUP_GUIDE_INTRO'); ?></p>
                    <div class="alert alert-info"><?php echo Text::_('COM_SMANLAYTICS_SETUP_READ_ONLY'); ?></div>
                    <ol class="mb-0">
                        <?php foreach ($this->setupSteps as $step) : ?>
                            <?php if ($step->atSignIn) : ?>
                                <?php continue; ?>
                            <?php endif; ?>
                            <li class="mb-3">
                                <?php echo $this->escape(Text::_($step->text)); ?>
                                <?php if ($step->permissions) : ?>
                                    <table class="table table-sm small my-2 smanlaytics-permissions">
                                        <thead>
                                            <tr>
                                                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_SETUP_PERMISSION'); ?></th>
                                                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_SETUP_PERMISSION_WHY'); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($step->permissions as $permission => $why) : ?>
                                                <tr>
                                                    <th scope="row"><code class="text-break"><?php echo $this->escape($permission); ?></code></th>
                                                    <td><?php echo $this->escape(Text::_($why)); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                                <?php if ($step->note !== '') : ?>
                                    <p class="mb-2"><?php echo $this->escape(Text::_($step->note)); ?></p>
                                <?php endif; ?>
                                <?php if ($step->links) : ?>
                                    <ul class="list-inline small mb-0">
                                        <?php foreach ($step->links as $label => $url) : ?>
                                            <?php if (str_starts_with($url, 'https://')) : ?>
                                                <li class="list-inline-item"><a href="<?php echo $this->escape($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape($label); ?></a></li>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                        <li class="mb-3"><?php echo Text::_('COM_SMANLAYTICS_SETUP_SAVE'); ?></li>
                        <li class="mb-3">
                            <?php echo Text::_('COM_SMANLAYTICS_SETUP_CONNECT'); ?>
                            <div class="small"><a href="<?php echo Route::_('index.php?option=com_smanlaytics&view=connect'); ?>"><?php echo Text::_('COM_SMANLAYTICS_SETUP_CONNECT_LINK'); ?></a></div>
                        </li>
                        <?php foreach ($this->setupSteps as $step) : ?>
                            <?php if ($step->atSignIn) : ?>
                                <li class="mb-3"><?php echo $this->escape(Text::_($step->text)); ?></li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <li>
                            <?php echo Text::_('COM_SMANLAYTICS_SETUP_VALIDATE'); ?>
                            <div class="small"><a href="<?php echo Route::_('index.php?option=com_smanlaytics&view=validate'); ?>"><?php echo Text::_('COM_SMANLAYTICS_SETUP_VALIDATE_LINK'); ?></a></div>
                        </li>
                    </ol>
                    <h4 class="h6 mt-4"><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_TITLE'); ?></h4>
                    <ul class="mb-0">
                        <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_REDIRECT'); ?></li>
                        <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_PERMISSION'); ?></li>
                        <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_ACCOUNT'); ?></li>
                        <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_ACCESS'); ?></li>
                    </ul>
                </div>
            </section>
        <?php endif; ?>
    </div>
    <?php echo $this->form->renderControlFields(); ?>
</form>
