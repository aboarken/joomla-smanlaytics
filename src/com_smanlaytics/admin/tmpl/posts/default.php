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
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;
use Smanlaytics\Component\Smanlaytics\Administrator\Model\PostsModel;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Posts\HtmlView $this */

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$dateFmt   = Text::_('DATE_FORMAT_LC5');

// Metric columns: those any listed post has, in a fixed order. Values are the latest stored (lifetime) totals.
$present = [];

foreach ($this->items as $item) {
    $present += $item->metrics ?? [];
}

$metricColumns = array_values(array_filter(PostsModel::RANK_METRICS, static fn (string $k): bool => isset($present[$k])));
?>
<form action="<?php echo Route::_('index.php?option=com_smanlaytics&view=posts'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table" id="postsList">
                            <caption class="visually-hidden"><?php echo Text::_('COM_SMANLAYTICS_POSTS_TABLE_CAPTION'); ?></caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="smanlaytics-col-title">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_TITLE', 'p.title', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col" class="d-none d-xxl-table-cell">
                                        <?php echo Text::_('COM_SMANLAYTICS_HEADING_TYPE'); ?>
                                    </th>
                                    <th scope="col">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_ACCOUNT', 'a.name', $listDirn, $listOrder); ?>
                                    </th>
                                    <th scope="col">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'COM_SMANLAYTICS_HEADING_PUBLISHED', 'p.published_at', $listDirn, $listOrder); ?>
                                    </th>
                                    <?php foreach ($metricColumns as $key) : ?>
                                        <th scope="col" class="text-end"><?php echo $this->escape(Presentation::metricLabel($key)); ?></th>
                                    <?php endforeach; ?>
                                    <th scope="col" class="w-5 d-none d-xxl-table-cell">
                                        <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'p.id', $listDirn, $listOrder); ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($this->items as $i => $item) : ?>
                                    <tr class="row<?php echo $i % 2; ?>">
                                        <th scope="row">
                                            <?php if ($item->permalink !== '' && str_starts_with($item->permalink, 'https://')) : ?>
                                                <a href="<?php echo $this->escape($item->permalink); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape($item->title !== '' ? $item->title : $item->external_id); ?><?php echo Presentation::newWindowHint(); ?></a>
                                            <?php else : ?>
                                                <?php echo $this->escape($item->title !== '' ? $item->title : $item->external_id); ?>
                                            <?php endif; ?>
                                        </th>
                                        <td class="d-none d-xxl-table-cell">
                                            <?php echo $this->escape(Presentation::postType((string) $item->post_type)); ?>
                                        </td>
                                        <td>
                                            <?php echo $this->escape($item->account_name); ?><div class="small text-body-secondary"><?php echo $this->escape(PlatformCatalog::label($item->provider)); ?></div>
                                        </td>
                                        <td>
                                            <?php echo $item->published_at ? HTMLHelper::_('date', $item->published_at, $dateFmt) : '&mdash;'; ?>
                                        </td>
                                        <?php foreach ($metricColumns as $key) : ?>
                                            <td class="text-end smanlaytics-numbers"><?php echo Presentation::number($item->metrics[$key] ?? null); ?></td>
                                        <?php endforeach; ?>
                                        <td class="d-none d-xxl-table-cell">
                                            <?php echo (int) $item->id; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>
                <?php echo $this->filterForm->renderControlFields(); ?>
            </div>
        </div>
    </div>
</form>
