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
use Joomla\Uri\Uri;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Platforms\HtmlView $this */

$canConfigure = $this->getCurrentUser()->authorise('smanlaytics.credentials.manage', 'com_smanlaytics');
?>
<section class="card mb-3" aria-labelledby="smanlaytics-howto-title">
    <div class="card-header">
        <h2 class="h5 card-title mb-0" id="smanlaytics-howto-title">
            <span class="icon-question-circle" aria-hidden="true"></span>
            <?php echo Text::_('COM_SMANLAYTICS_HOWTO_TITLE'); ?>
        </h2>
    </div>
    <div class="card-body">
        <ol class="list-group list-group-numbered list-group-horizontal-xl smanlaytics-steps mb-3">
            <?php foreach (['APP', 'CONFIGURE', 'CONNECT', 'SYNC'] as $howto) : ?>
                <li class="list-group-item d-flex align-items-start flex-fill">
                    <div class="ms-2 me-auto">
                        <div class="fw-bold"><?php echo Text::_('COM_SMANLAYTICS_HOWTO_' . $howto); ?></div>
                        <div class="small"><?php echo Text::_('COM_SMANLAYTICS_HOWTO_' . $howto . '_DESC'); ?></div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
        <p class="small text-body-secondary mb-0"><?php echo Text::_('COM_SMANLAYTICS_PLATFORMS_INTRO'); ?></p>
    </div>
</section>
<?php if (array_filter(array_column($this->items, 'experimental'))) : ?>
    <p class="small text-body-secondary"><strong><?php echo Text::_('COM_SMANLAYTICS_EXPERIMENTAL'); ?>:</strong> <?php echo Text::_('COM_SMANLAYTICS_EXPERIMENTAL_DESC'); ?></p>
<?php endif; ?>
<div class="table-responsive">
    <table class="table" id="platformsList">
        <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_PLATFORMS_TABLE_CAPTION'); ?></caption>
        <thead>
            <tr>
                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'); ?></th>
                <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_SMANLAYTICS_HEADING_API'); ?></th>
                <th scope="col" class="w-10"><?php echo Text::_('COM_SMANLAYTICS_HEADING_DATA_ORIGIN'); ?></th>
                <th scope="col" class="w-10"><?php echo Text::_('COM_SMANLAYTICS_HEADING_PLUGIN'); ?></th>
                <th scope="col" class="w-10"><?php echo Text::_('COM_SMANLAYTICS_HEADING_CREDENTIALS'); ?></th>
                <th scope="col" class="w-10 text-center"><?php echo Text::_('COM_SMANLAYTICS_HEADING_ACCOUNTS'); ?></th>
                <th scope="col" class="w-10"><span class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_HEADING_ACTIONS'); ?></span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->items as $item) : ?>
                <tr>
                    <th scope="row">
                        <?php echo PlatformCatalog::icon($item->key); ?>
                        <?php echo $this->escape($item->label); ?>
                        <?php if ($item->experimental) : ?>
                            <span class="badge bg-warning text-dark" title="<?php echo $this->escape(Text::_('COM_SMANLAYTICS_EXPERIMENTAL_DESC')); ?>"><?php echo Text::_('COM_SMANLAYTICS_EXPERIMENTAL'); ?></span>
                        <?php endif; ?>
                    </th>
                    <td class="d-none d-md-table-cell">
                        <?php echo $this->escape($item->api); ?>
                        <?php if (str_starts_with((string) $item->docs, 'https://')) : ?>
                            <div class="small"><a href="<?php echo $this->escape($item->docs); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape((new Uri($item->docs))->getHost()); ?><?php echo Presentation::newWindowHint(); ?></a></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($item->origin === 'paid') : ?>
                            <span class="badge bg-warning text-dark"><?php echo Text::_('COM_SMANLAYTICS_ORIGIN_PAID'); ?></span>
                        <?php else : ?>
                            <span class="badge bg-info"><?php echo Text::_('COM_SMANLAYTICS_ORIGIN_ORGANIC'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($item->plugin) : ?>
                            <span class="badge bg-success"><?php echo Text::_('JENABLED'); ?></span>
                        <?php else : ?>
                            <span class="badge bg-secondary"><?php echo Text::_('COM_SMANLAYTICS_NOT_INSTALLED'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($item->configured && $item->enabled) : ?>
                            <span class="badge bg-success"><?php echo Text::_('COM_SMANLAYTICS_CONFIGURED'); ?></span>
                        <?php elseif ($item->configured) : ?>
                            <span class="badge bg-secondary"><?php echo Text::_('JDISABLED'); ?></span>
                        <?php else : ?>
                            <span class="badge bg-secondary"><?php echo Text::_('COM_SMANLAYTICS_NOT_CONFIGURED'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if ($item->accounts > 0) : ?>
                            <a href="<?php echo Route::_('index.php?option=com_smanlaytics&view=accounts&filter[provider]=' . ($item->network === 'meta' ? '' : $item->network)); ?>"><?php echo (int) $item->accounts; ?></a>
                        <?php else : ?>
                            0
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($canConfigure && $item->plugin) : ?>
                            <form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post">
                                <input type="hidden" name="task" value="platform.configure">
                                <input type="hidden" name="provider" value="<?php echo $this->escape($item->key); ?>">
                                <?php echo HTMLHelper::_('form.token'); ?>
                                <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                                    <span class="icon-options" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_CONFIGURE'); ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
