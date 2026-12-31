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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Platform\HtmlView $this */

$this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate')->useScript('com_smanlaytics.admin');
$capabilities = $this->provider?->getCapabilities();
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&layout=edit&id=' . (int) $this->item->id); ?>" method="post" name="adminForm" id="platform-form" class="form-validate">
    <div class="main-card p-4">

        <?php if (!$this->provider) : ?>
            <div class="alert alert-warning"><span class="icon-exclamation-triangle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('WARNING'); ?></span> <?php echo Text::_('COM_SMANLAYTICS_ERROR_PLUGIN_REQUIRED'); ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-7">
                <fieldset class="options-form">
                    <legend>
                        <?php echo PlatformCatalog::icon((string) $this->item->provider); ?>
                        <?php echo $this->escape($this->provider ? $this->provider->getName() : $this->item->provider); ?>
                    </legend>
                    <?php echo $this->form->renderFieldset('credentials'); ?>
                    <?php if ($this->item->has_secret) : ?>
                        <p class="small text-body-secondary"><span class="icon-lock" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_SECRET_STORED'); ?></p>
                    <?php endif; ?>
                    <?php echo $this->form->renderFieldset('settings'); ?>
                </fieldset>
            </div>
            <div class="col-lg-5">
                <fieldset class="options-form">
                    <legend><?php echo Text::_('COM_SMANLAYTICS_REDIRECT_URI'); ?></legend>
                    <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_REDIRECT_URI_DESC'); ?></p>
                    <textarea class="form-control text-break" readonly rows="3" aria-label="<?php echo Text::_('COM_SMANLAYTICS_REDIRECT_URI'); ?>" id="smanlaytics-redirect-uri"><?php echo $this->escape($this->redirectUri); ?></textarea>
                    <button type="button" class="btn btn-secondary btn-sm mt-2" data-smanlaytics-copy="smanlaytics-redirect-uri" data-copied="<?php echo $this->escape(Text::_('COM_SMANLAYTICS_COPIED')); ?>">
                        <span class="icon-copy" aria-hidden="true"></span>
                        <span data-smanlaytics-copy-label><?php echo Text::_('COM_SMANLAYTICS_COPY'); ?></span>
                    </button>
                </fieldset>
                <?php if ($capabilities && $capabilities->scopes && !$this->setupSteps) : ?>
                    <fieldset class="options-form">
                        <legend><?php echo Text::_('COM_SMANLAYTICS_CONNECT_SCOPES'); ?></legend>
                        <ul class="small mb-0">
                            <?php foreach ($capabilities->scopes as $scope) : ?>
                                <li><code><?php echo $this->escape($scope); ?></code></li>
                            <?php endforeach; ?>
                        </ul>
                    </fieldset>
                <?php endif; ?>
                <?php if ($capabilities && str_starts_with($capabilities->documentationUrl, 'https://')) : ?>
                    <a href="<?php echo $this->escape($capabilities->documentationUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_SMANLAYTICS_PLATFORM_DOCS'); ?><?php echo Presentation::newWindowHint(); ?></a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($this->setupSteps) : ?>
            <fieldset class="options-form" id="smanlaytics-setup">
                <legend><span class="icon-list" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_SETUP_GUIDE_TITLE'); ?></legend>
                <p class="text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_SETUP_GUIDE_INTRO'); ?></p>
                <div class="alert alert-info"><span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span> <?php echo Text::_('COM_SMANLAYTICS_SETUP_READ_ONLY'); ?></div>
                <ol class="list-group list-group-numbered smanlaytics-steps">
                    <?php foreach ($this->setupSteps as $step) : ?>
                        <?php if ($step->atSignIn) : ?>
                            <?php continue; ?>
                        <?php endif; ?>
                        <li class="list-group-item d-flex align-items-start">
                            <div class="ms-2 me-auto w-100">
                            <?php echo $this->escape(Text::_($step->text)); ?>
                            <?php if ($step->permissions) : ?>
                                <div class="table-responsive">
                                    <table class="table table-sm small my-2 smanlaytics-permissions">
                                        <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_SETUP_PERMISSION'); ?></caption>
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
                                </div>
                            <?php endif; ?>
                            <?php if ($step->note !== '') : ?>
                                <p class="mb-2"><?php echo $this->escape(Text::_($step->note)); ?></p>
                            <?php endif; ?>
                            <?php if ($step->links) : ?>
                                <ul class="list-inline small mb-0">
                                    <?php foreach ($step->links as $label => $url) : ?>
                                        <?php if (str_starts_with($url, 'https://')) : ?>
                                            <li class="list-inline-item"><a href="<?php echo $this->escape($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape($label); ?><?php echo Presentation::newWindowHint(); ?></a></li>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <li class="list-group-item d-flex align-items-start"><div class="ms-2 me-auto"><?php echo Text::_('COM_SMANLAYTICS_SETUP_SAVE'); ?></div></li>
                    <li class="list-group-item d-flex align-items-start">
                        <div class="ms-2 me-auto">
                            <?php echo Text::_('COM_SMANLAYTICS_SETUP_CONNECT'); ?>
                            <div class="small"><a href="<?php echo Route::_('index.php?option=com_smanlaytics&view=connect'); ?>"><?php echo Text::_('COM_SMANLAYTICS_SETUP_CONNECT_LINK'); ?></a></div>
                        </div>
                    </li>
                    <?php foreach ($this->setupSteps as $step) : ?>
                        <?php if ($step->atSignIn) : ?>
                            <li class="list-group-item d-flex align-items-start"><div class="ms-2 me-auto"><?php echo $this->escape(Text::_($step->text)); ?></div></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <li class="list-group-item d-flex align-items-start">
                        <div class="ms-2 me-auto">
                            <?php echo Text::_('COM_SMANLAYTICS_SETUP_VALIDATE'); ?>
                            <div class="small"><a href="<?php echo Route::_('index.php?option=com_smanlaytics&view=validate'); ?>"><?php echo Text::_('COM_SMANLAYTICS_SETUP_VALIDATE_LINK'); ?></a></div>
                        </div>
                    </li>
                </ol>
                <h2 class="h5 mt-4"><span class="icon-question-circle" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_TITLE'); ?></h2>
                <ul class="mb-0">
                    <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_REDIRECT'); ?></li>
                    <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_PERMISSION'); ?></li>
                    <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_ACCOUNT'); ?></li>
                    <li><?php echo Text::_('COM_SMANLAYTICS_SETUP_HELP_ACCESS'); ?></li>
                </ul>
            </fieldset>
        <?php endif; ?>
    </div>
    <?php echo $this->form->renderControlFields(); ?>
</form>
