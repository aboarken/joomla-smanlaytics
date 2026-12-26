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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\Presentation;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\DateRangePresets;

/**
 * Filter bar shared by the analytics screens. One row above the charts; submits with GET so the
 * filtered page can be bookmarked.
 *
 * @var  array{
 *     view: string,
 *     filter: \Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter,
 *     accounts: array<int, array{id: int, provider: string, name: string}>,
 *     paidFixed?: bool,
 *     extra?: array<string, array{label: string, value: string, options: array<string, string>}>
 * }  $displayData
 */
$filter   = $displayData['filter'];
$accounts = $displayData['accounts'];
$extra    = $displayData['extra'] ?? [];
$provider = $filter->providers[0] ?? '';
$account  = $filter->accountIds[0] ?? 0;
$esc      = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

$providers = [];

foreach ($accounts as $a) {
    $providers[$a['provider']] = Presentation::platformLabel($a['provider']);
}

asort($providers);
?>
<form action="<?php echo Route::_('index.php'); ?>" method="get" class="smanlaytics-filters card card-body mb-3" data-smanlaytics-filters>
    <input type="hidden" name="option" value="com_smanlaytics">
    <input type="hidden" name="view" value="<?php echo $esc($displayData['view']); ?>">
    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-lg-2">
            <label class="form-label" for="smanlaytics-preset"><?php echo Text::_('COM_SMANLAYTICS_FILTER_PERIOD'); ?></label>
            <select class="form-select" id="smanlaytics-preset" name="preset">
                <?php foreach (DateRangePresets::PRESETS as $p) : ?>
                    <option value="<?php echo $p; ?>"<?php echo $filter->preset === $p ? ' selected' : ''; ?>><?php echo Text::_('COM_SMANLAYTICS_RANGE_' . strtoupper($p)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label" for="smanlaytics-from"><?php echo Text::_('COM_SMANLAYTICS_FILTER_FROM'); ?></label>
            <input class="form-control" type="date" id="smanlaytics-from" name="from" value="<?php echo $filter->startDate(); ?>">
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label" for="smanlaytics-to"><?php echo Text::_('COM_SMANLAYTICS_FILTER_TO'); ?></label>
            <input class="form-control" type="date" id="smanlaytics-to" name="to" value="<?php echo $filter->endDate(); ?>">
        </div>
        <div class="col-sm-6 col-lg-2">
            <label class="form-label" for="smanlaytics-provider"><?php echo Text::_('COM_SMANLAYTICS_FILTER_PLATFORM'); ?></label>
            <select class="form-select" id="smanlaytics-provider" name="provider">
                <option value=""><?php echo Text::_('COM_SMANLAYTICS_FILTER_ALL_PLATFORMS'); ?></option>
                <?php foreach ($providers as $key => $label) : ?>
                    <option value="<?php echo $esc($key); ?>"<?php echo $provider === $key ? ' selected' : ''; ?>><?php echo $esc($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label class="form-label" for="smanlaytics-account"><?php echo Text::_('COM_SMANLAYTICS_FILTER_ACCOUNT'); ?></label>
            <select class="form-select" id="smanlaytics-account" name="account">
                <option value="0"><?php echo Text::_('COM_SMANLAYTICS_FILTER_ALL_ACCOUNTS'); ?></option>
                <?php foreach ($accounts as $a) : ?>
                    <option value="<?php echo (int) $a['id']; ?>"<?php echo $account === $a['id'] ? ' selected' : ''; ?>><?php echo $esc(Presentation::platformLabel($a['provider']) . ': ' . $a['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php foreach ($extra as $name => $field) : ?>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="smanlaytics-<?php echo $esc($name); ?>"><?php echo $esc($field['label']); ?></label>
                <select class="form-select" id="smanlaytics-<?php echo $esc($name); ?>" name="<?php echo $esc($name); ?>">
                    <?php foreach ($field['options'] as $value => $label) : ?>
                        <option value="<?php echo $esc((string) $value); ?>"<?php echo (string) $value === $field['value'] ? ' selected' : ''; ?>><?php echo $esc($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endforeach; ?>
        <div class="col-sm-6 col-lg-2">
            <?php if (empty($displayData['paidFixed'])) : ?>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" id="smanlaytics-paid" name="paid" value="1"<?php echo $filter->includePaid ? ' checked' : ''; ?>>
                <input type="hidden" name="paid_sent" value="1">
                <label class="form-check-label" for="smanlaytics-paid"><?php echo Text::_('COM_SMANLAYTICS_FILTER_INCLUDE_PAID'); ?></label>
            </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary w-100"><?php echo Text::_('COM_SMANLAYTICS_FILTER_APPLY'); ?></button>
        </div>
    </div>
    <p class="small text-body-secondary mb-0 mt-2">
        <?php echo Text::sprintf(
            'COM_SMANLAYTICS_FILTER_SHOWING',
            HTMLHelper::_('date', $filter->startDate(), Text::_('DATE_FORMAT_LC4'), false),
            HTMLHelper::_('date', $filter->endDate(), Text::_('DATE_FORMAT_LC4'), false),
            $filter->days()
        ); ?>
        <?php // On the Organic and Paid screen the two are shown side by side; elsewhere ticking the box adds them up. ?>
        <?php $paidNote = empty($displayData['paidFixed']) ? 'COM_SMANLAYTICS_FILTER_PAID_ADDED' : 'COM_SMANLAYTICS_FILTER_PAID_INCLUDED'; ?>
        <?php echo Text::_($filter->includePaid ? $paidNote : 'COM_SMANLAYTICS_FILTER_ORGANIC_ONLY'); ?>
    </p>
</form>
