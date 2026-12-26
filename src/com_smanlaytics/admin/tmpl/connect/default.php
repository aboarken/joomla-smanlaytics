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
use Joomla\CMS\Session\Session;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Connect\HtmlView $this */

$canConfigure = $this->getCurrentUser()->authorise('smanlaytics.credentials.manage', 'com_smanlaytics');
?>
<div class="smanlaytics-connect">
    <p class="lead"><?php echo Text::_('COM_SMANLAYTICS_CONNECT_INTRO'); ?></p>

    <?php if (!$this->providers) : ?>
        <div class="alert alert-warning">
            <span class="icon-exclamation-triangle" aria-hidden="true"></span>
            <?php echo Text::_('COM_SMANLAYTICS_CONNECT_NO_PROVIDERS'); ?>
        </div>
    <?php else : ?>
        <div class="row g-3">
            <?php foreach ($this->providers as $provider) : ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card h-100">
                        <div class="card-header">
                            <h2 class="h5 card-title mb-0">
                                <?php echo $this->escape($provider->name); ?>
                                <?php if ($provider->experimental) : ?>
                                    <span class="badge bg-warning text-dark"><?php echo Text::_('COM_SMANLAYTICS_EXPERIMENTAL'); ?></span>
                                <?php endif; ?>
                                <?php if ($provider->origin === 'paid') : ?>
                                    <span class="badge bg-warning text-dark"><?php echo Text::_('COM_SMANLAYTICS_ORIGIN_PAID'); ?></span>
                                <?php endif; ?>
                            </h2>
                        </div>
                        <div class="card-body d-flex flex-column align-items-start">
                            <?php if ($provider->scopes) : ?>
                                <p class="small text-body-secondary mb-2"><?php echo Text::_('COM_SMANLAYTICS_CONNECT_SCOPES'); ?></p>
                                <ul class="small mb-3">
                                    <?php foreach ($provider->scopes as $scope) : ?>
                                        <li><code><?php echo $this->escape($scope); ?></code></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if ($provider->configured) : ?>
                                <form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post" class="mt-auto">
                                    <input type="hidden" name="task" value="oauth.connect">
                                    <input type="hidden" name="provider" value="<?php echo $this->escape($provider->key); ?>">
                                    <?php echo HTMLHelper::_('form.token'); ?>
                                    <button type="submit" class="btn btn-primary">
                                        <span class="icon-link" aria-hidden="true"></span>
                                        <?php echo Text::sprintf('COM_SMANLAYTICS_CONNECT_BUTTON', $this->escape($provider->name)); ?>
                                    </button>
                                </form>
                            <?php else : ?>
                                <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_CONNECT_NOT_CONFIGURED'); ?></p>
                                <?php if ($canConfigure) : ?>
                                    <a class="btn btn-secondary mt-auto" href="<?php echo Route::_('index.php?option=com_smanlaytics&task=platform.configure&provider=' . $provider->key . '&' . Session::getFormToken() . '=1'); ?>">
                                        <span class="icon-options" aria-hidden="true"></span>
                                        <?php echo Text::_('COM_SMANLAYTICS_CONFIGURE'); ?>
                                    </a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
