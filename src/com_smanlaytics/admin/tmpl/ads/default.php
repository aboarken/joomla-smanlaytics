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
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ChartBuilder;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AdvertisingService;

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Ads\HtmlView $this */

$layouts = JPATH_ADMINISTRATOR . '/components/com_smanlaytics/layouts';

if ($this->filter === null) {
    return;
}

$adHead = [
    'COM_SMANLAYTICS_METRIC_ADS_SPEND', 'COM_SMANLAYTICS_METRIC_CORE_IMPRESSIONS', 'COM_SMANLAYTICS_METRIC_CORE_CLICKS',
    'COM_SMANLAYTICS_ADS_CTR', 'COM_SMANLAYTICS_ADS_CPC', 'COM_SMANLAYTICS_ADS_CPM', 'COM_SMANLAYTICS_METRIC_ADS_CONVERSIONS',
];

// The seven figures of one row, in the order of $adHead.
$adCells = static fn (array $row, string $currency): array => [
    Presentation::money($row['metrics']['ads.spend'] ?? null, $currency),
    Presentation::number($row['metrics']['core.impressions'] ?? null),
    Presentation::number($row['metrics']['core.clicks'] ?? null),
    $row['ctr'] === null ? '—' : Presentation::percent($row['ctr']),
    Presentation::money($row['cpc'], $currency),
    Presentation::money($row['cpm'], $currency),
    Presentation::number($row['metrics']['ads.conversions'] ?? null),
];

echo LayoutHelper::render('filters', ['view' => 'ads', 'filter' => $this->filter, 'accounts' => $this->accounts, 'paidFixed' => true], $layouts);
?>
<section class="card mb-3" aria-labelledby="ads-compare-title">
    <div class="card-header">
        <h2 class="h5 card-title mb-0" id="ads-compare-title"><span class="icon-chart" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_ADS_SECTION_COMPARE'); ?></h2>
    </div>
    <div class="card-body">
        <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_ADS_SECTION_COMPARE_NOTE'); ?></p>
        <?php if (!$this->platforms) : ?>
            <p class="mb-0"><?php echo Text::_('COM_SMANLAYTICS_NO_DATA_IN_RANGE'); ?></p>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-sm smanlaytics-numbers" id="adsCompare" aria-labelledby="ads-compare-title">
                    <thead>
                        <tr>
                            <th scope="col" rowspan="2"><?php echo Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'); ?></th>
                            <?php foreach (AdvertisingService::COMPARED as $key) : ?>
                                <th scope="colgroup" colspan="2" class="text-center"><?php echo $this->escape(Presentation::metricLabel($key)); ?></th>
                            <?php endforeach; ?>
                        </tr>
                        <tr>
                            <?php foreach (AdvertisingService::COMPARED as $key) : ?>
                                <th scope="col" class="text-end"><?php echo Text::_('COM_SMANLAYTICS_ORIGIN_ORGANIC'); ?></th>
                                <th scope="col" class="text-end"><?php echo Text::_('COM_SMANLAYTICS_ORIGIN_PAID'); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->platforms as $provider => $sides) : ?>
                            <tr data-platform="<?php echo $this->escape($provider); ?>">
                                <th scope="row" class="fw-normal"><?php echo $this->escape(Presentation::platformLabel($provider)); ?></th>
                                <?php foreach (AdvertisingService::COMPARED as $key) : ?>
                                    <td class="text-end"><?php echo Presentation::number($sides['organic'][$key] ?? null); ?></td>
                                    <td class="text-end"><?php echo Presentation::number($sides['paid'][$key] ?? null); ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if (!$this->adAccounts) : ?>
    <div class="alert alert-info">
        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
        <?php echo Text::_('COM_SMANLAYTICS_ADS_NO_ACCOUNTS'); ?>
        <a class="alert-link" href="<?php echo Route::_('index.php?option=com_smanlaytics&view=accounts'); ?>"><?php echo Text::_('COM_SMANLAYTICS_ADS_CONNECT'); ?></a>
    </div>
<?php else : ?>
    <?php if ($this->currencies) : ?>
        <section class="card mb-3" aria-labelledby="ads-currency-title">
            <div class="card-header">
                <h2 class="h5 card-title mb-0" id="ads-currency-title"><span class="icon-tags" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_ADS_SECTION_CURRENCY'); ?></h2>
            </div>
            <div class="card-body">
                <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_ADS_SECTION_CURRENCY_NOTE'); ?></p>
                <div class="table-responsive">
                    <table class="table table-sm smanlaytics-numbers" id="adsCurrency" aria-labelledby="ads-currency-title">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_CURRENCY'); ?></th>
                                <th scope="col" class="text-end"><?php echo Text::_('COM_SMANLAYTICS_HEADING_ACCOUNTS'); ?></th>
                                <?php foreach ($adHead as $head) : ?>
                                    <th scope="col" class="text-end"><?php echo Text::_($head); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->currencies as $code => $row) : ?>
                                <?php $known = !str_starts_with((string) $code, '#'); ?>
                                <tr>
                                    <th scope="row" class="fw-normal"><?php echo $known ? $this->escape($code) : Text::_('COM_SMANLAYTICS_ADS_CURRENCY_UNKNOWN'); ?></th>
                                    <td class="text-end"><?php echo (int) $row['accounts']; ?></td>
                                    <?php foreach ($adCells($row, $known ? (string) $code : '') as $cell) : ?>
                                        <td class="text-end"><?php echo $this->escape($cell); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php echo LayoutHelper::render('chart', ChartBuilder::line('ads-spend', Text::_('COM_SMANLAYTICS_ADS_CHART_SPEND'), $this->spend, \count($this->currencies) === 1 ? ltrim((string) array_key_first($this->currencies), '#0123456789') : '', 'ads.spend', $this->accounts), $layouts); ?>
    <?php endif; ?>

    <section class="card mb-3" aria-labelledby="ads-accounts-title">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="ads-accounts-title"><span class="icon-address-book" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_ADS_SECTION_ACCOUNTS'); ?></h2>
        </div>
        <div class="card-body">
            <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_ADS_CONVERSIONS_NOTE'); ?></p>
            <div class="table-responsive">
                <table class="table table-sm smanlaytics-numbers" id="adsAccounts" aria-labelledby="ads-accounts-title">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'); ?></th>
                            <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'); ?></th>
                            <?php foreach ($adHead as $head) : ?>
                                <th scope="col" class="text-end"><?php echo Text::_($head); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->adAccounts as $row) : ?>
                            <tr>
                                <th scope="row" class="fw-normal"><?php echo $this->escape($row['name']); ?></th>
                                <td><?php echo $this->escape(Presentation::platformLabel($row['provider'])); ?></td>
                                <?php foreach ($adCells($row, $row['currency']) as $cell) : ?>
                                    <td class="text-end"><?php echo $this->escape($cell); ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($this->campaigns) : ?>
    <section class="card mb-3" aria-labelledby="ads-campaigns-title">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="ads-campaigns-title"><span class="icon-bullhorn" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_ADS_SECTION_CAMPAIGNS'); ?></h2>
        </div>
        <div class="card-body">
            <p class="small text-body-secondary"><?php echo Text::_('COM_SMANLAYTICS_ADS_SECTION_CAMPAIGNS_NOTE'); ?></p>
            <div class="table-responsive">
                <table class="table table-sm smanlaytics-numbers" id="adsCampaigns" aria-labelledby="ads-campaigns-title">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_ADS_CAMPAIGN'); ?></th>
                            <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_HEADING_ACCOUNT'); ?></th>
                            <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_ADS_STARTED'); ?></th>
                            <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_ADS_TOTALS_FOR'); ?></th>
                            <?php foreach ($adHead as $head) : ?>
                                <th scope="col" class="text-end"><?php echo Text::_($head); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->campaigns as $row) : ?>
                            <tr>
                                <th scope="row" class="fw-normal"><?php echo $this->escape($row['name'] !== '' ? $row['name'] : Text::_('COM_SMANLAYTICS_UNTITLED')); ?></th>
                                <td><?php echo $this->escape($row['account']); ?><div class="small text-body-secondary"><?php echo $this->escape(Presentation::platformLabel($row['provider'])); ?></div></td>
                                <td><?php echo $row['started'] !== '' ? $this->escape($row['started']) : '—'; ?></td>
                                <td><?php echo $row['days'] > 0 ? Text::sprintf('COM_SMANLAYTICS_ADS_LAST_DAYS', $row['days']) : Text::_('COM_SMANLAYTICS_ADS_SINCE_START'); ?></td>
                                <?php foreach ($adCells($row + AdvertisingService::rates($row['metrics']), $row['currency']) as $cell) : ?>
                                    <td class="text-end"><?php echo $this->escape($cell); ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
<?php endif; ?>
