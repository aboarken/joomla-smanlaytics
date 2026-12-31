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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Connect\HtmlView $this */

$canConfigure = $this->getCurrentUser()->authorise('smanlaytics.credentials.manage', 'com_smanlaytics');
?>
<div class="smanlaytics-connect">
    <p class="text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_CONNECT_INTRO'); ?></p>

    <?php if (array_filter(array_column($this->providers, 'experimental'))) : ?>
        <p class="small text-body-secondary"><strong><?php echo Text::_('COM_SMANLAYTICS_EXPERIMENTAL'); ?>:</strong> <?php echo Text::_('COM_SMANLAYTICS_EXPERIMENTAL_DESC'); ?></p>
    <?php endif; ?>

    <?php if (!$this->providers) : ?>
        <div class="alert alert-warning">
            <span class="icon-exclamation-triangle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('WARNING'); ?></span>
            <?php echo Text::_('COM_SMANLAYTICS_CONNECT_NO_PROVIDERS'); ?>
        </div>
    <?php else : ?>
        <?php
        $groups = ['organic' => [], 'paid' => []];

        foreach ($this->providers as $provider) {
            $groups[$provider->origin === 'paid' ? 'paid' : 'organic'][] = $provider;
        }

        $groupTitle = ['organic' => 'COM_SMANLAYTICS_CONNECT_GROUP_ORGANIC', 'paid' => 'COM_SMANLAYTICS_CONNECT_GROUP_PAID'];
        $groupIcon  = ['organic' => 'icon-users', 'paid' => 'icon-bullhorn'];
        ?>
        <?php foreach ($groups as $group => $providers) : ?>
            <?php if (!$providers) : ?>
                <?php continue; ?>
            <?php endif; ?>
            <h2 class="h4 mt-4 mb-3">
                <span class="<?php echo $groupIcon[$group]; ?>" aria-hidden="true"></span>
                <?php echo Text::_($groupTitle[$group]); ?>
            </h2>
            <div class="row g-3">
                <?php foreach ($providers as $provider) : ?>
                    <div class="col-12 col-md-6 col-xxl-4">
                        <div class="card h-100">
                            <div class="card-header">
                                <h3 class="h5 card-title mb-0">
                                    <?php echo PlatformCatalog::icon($provider->key); ?>
                                    <?php echo $this->escape($provider->name); ?>
                                    <?php if ($provider->experimental) : ?>
                                        <span class="badge bg-warning text-dark" title="<?php echo $this->escape(Text::_('COM_SMANLAYTICS_EXPERIMENTAL_DESC')); ?>"><?php echo Text::_('COM_SMANLAYTICS_EXPERIMENTAL'); ?></span>
                                    <?php endif; ?>
                                </h3>
                            </div>
                            <div class="card-body">
                                <?php if ($provider->configured) : ?>
                                    <p class="mb-2">
                                        <span class="badge bg-success"><?php echo Text::_('COM_SMANLAYTICS_CONFIGURED'); ?></span>
                                    </p>
                                <?php else : ?>
                                    <p class="mb-2">
                                        <span class="badge bg-secondary"><?php echo Text::_('COM_SMANLAYTICS_NOT_CONFIGURED'); ?></span>
                                    </p>
                                    <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_CONNECT_NOT_CONFIGURED'); ?></p>
                                <?php endif; ?>
                                <?php if ($provider->scopes) : ?>
                                    <details class="small">
                                        <summary><?php echo Text::plural('COM_SMANLAYTICS_CONNECT_SCOPES_N', \count($provider->scopes)); ?></summary>
                                        <ul class="mt-2 mb-0">
                                            <?php foreach ($provider->scopes as $scope) : ?>
                                                <li><code><?php echo $this->escape($scope); ?></code></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                            </div>
                            <div class="card-footer d-flex flex-wrap gap-2">
                                <?php if ($provider->configured) : ?>
                                    <form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post">
                                        <input type="hidden" name="task" value="oauth.connect">
                                        <input type="hidden" name="provider" value="<?php echo $this->escape($provider->key); ?>">
                                        <?php echo HTMLHelper::_('form.token'); ?>
                                        <button type="submit" class="btn btn-success">
                                            <span class="icon-link" aria-hidden="true"></span>
                                            <?php echo Text::sprintf('COM_SMANLAYTICS_CONNECT_BUTTON', $this->escape($provider->name)); ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canConfigure) : ?>
                                    <form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post">
                                        <input type="hidden" name="task" value="platform.configure">
                                        <input type="hidden" name="provider" value="<?php echo $this->escape($provider->key); ?>">
                                        <?php echo HTMLHelper::_('form.token'); ?>
                                        <button type="submit" class="btn <?php echo $provider->configured ? 'btn-secondary' : 'btn-primary'; ?>">
                                            <span class="icon-options" aria-hidden="true"></span>
                                            <?php echo Text::_($provider->configured ? 'COM_SMANLAYTICS_CONNECT_SETUP' : 'COM_SMANLAYTICS_CONFIGURE'); ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
