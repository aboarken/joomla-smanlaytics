<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * One chart: a titled card with the canvas and, below it, the same data as a table (for screen
 * readers, for colour-blind readers and for copying figures). The chart definition goes to
 * media/js/charts.js through script options; no data is generated in the browser.
 *
 * @var  array{
 *     id: string,
 *     title: string,
 *     note?: string,
 *     spec: array<string, mixed>,
 *     table: array{head: list<string>, rows: list<list<string>>}
 * }  $displayData
 */
$esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$id  = preg_replace('/[^a-z0-9_-]/i', '', $displayData['id']);

$app = Factory::getApplication();

if ($app instanceof CMSApplication) {
    $app->getDocument()->addScriptOptions('com_smanlaytics.charts', [$id => $displayData['spec']]);
}
?>
<section class="card mb-3 smanlaytics-chart-card" aria-labelledby="chart-<?php echo $id; ?>-title">
    <div class="card-header">
        <h2 class="h5 card-title mb-0" id="chart-<?php echo $id; ?>-title">
            <span class="icon-chart" aria-hidden="true"></span>
            <?php echo $esc($displayData['title']); ?>
        </h2>
    </div>
    <div class="card-body">
        <?php if (!empty($displayData['note'])) : ?>
            <p class="small text-body-secondary"><?php echo $esc($displayData['note']); ?></p>
        <?php endif; ?>
        <div class="smanlaytics-chart">
            <canvas data-smanlaytics-chart="<?php echo $id; ?>" role="img" aria-label="<?php echo $esc($displayData['title']); ?>"></canvas>
        </div>
        <details class="mt-2">
            <summary class="small"><?php echo Text::_('COM_SMANLAYTICS_CHART_SHOW_TABLE'); ?></summary>
            <div class="table-responsive mt-2">
                <table class="table table-sm smanlaytics-numbers">
                    <caption class="visually-hidden"><?php echo $esc($displayData['title']); ?></caption>
                    <thead>
                        <tr>
                            <?php foreach ($displayData['table']['head'] as $i => $head) : ?>
                                <th scope="col"<?php echo $i > 0 ? ' class="text-end"' : ''; ?>><?php echo $esc($head); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($displayData['table']['rows'] as $row) : ?>
                            <tr>
                                <?php foreach ($row as $i => $cell) : ?>
                                    <?php if ($i === 0) : ?>
                                        <th scope="row"><?php echo $esc($cell); ?></th>
                                    <?php else : ?>
                                        <td class="text-end"><?php echo $esc($cell); ?></td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</section>
