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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Validate\HtmlView $this */

$badge = ['ok' => 'bg-success', 'warning' => 'bg-warning text-dark', 'failed' => 'bg-danger', 'skipped' => 'bg-secondary'];
?>
<div class="card mb-3">
    <div class="card-body">
        <p><?php echo Text::_('COM_SMANLAYTICS_VALIDATE_INTRO'); ?></p>
        <?php if (!$this->accounts) : ?>
            <div class="alert alert-info mb-0"><span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span> <?php echo Text::_('COM_SMANLAYTICS_VALIDATE_NO_ACCOUNTS'); ?></div>
        <?php elseif (!$this->canRun) : ?>
            <div class="alert alert-warning mb-0"><span class="icon-exclamation-triangle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('WARNING'); ?></span> <?php echo Text::_('COM_SMANLAYTICS_VALIDATE_NEEDS_SYNC_PERMISSION'); ?></div>
        <?php else : ?>
            <form action="<?php echo Route::_('index.php?option=com_smanlaytics'); ?>" method="post" class="row g-2 align-items-end" id="validate-form" data-smanlaytics-busy>
                <div class="col-md-6">
                    <label class="form-label" for="validate-account"><?php echo Text::_('COM_SMANLAYTICS_FILTER_ACCOUNT'); ?></label>
                    <select class="form-select" id="validate-account" name="account_id">
                        <?php foreach ($this->accounts as $a) : ?>
                            <option value="<?php echo (int) $a->id; ?>"<?php echo $this->report && (int) $this->report['account_id'] === (int) $a->id ? ' selected' : ''; ?>>
                                <?php echo $this->escape(PlatformCatalog::label($a->provider) . ': ' . $a->name . ' (' . Text::_('COM_SMANLAYTICS_STATUS_' . strtoupper((string) $a->status)) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100"><?php echo Text::_('COM_SMANLAYTICS_VALIDATE_RUN'); ?></button>
                </div>
                <input type="hidden" name="task" value="validate.run">
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($this->report) : ?>
    <section class="card mb-3" aria-labelledby="validate-result">
        <div class="card-header">
            <h2 class="h5 card-title mb-0" id="validate-result"><span class="icon-check-circle" aria-hidden="true"></span> <?php echo Text::_('COM_SMANLAYTICS_VALIDATE_RESULT'); ?></h2>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm" id="validateSteps" aria-labelledby="validate-result">
                    <thead>
                        <tr>
                            <th scope="col" class="w-15"><?php echo Text::_('COM_SMANLAYTICS_VALIDATE_STEP'); ?></th>
                            <th scope="col" class="w-10"><?php echo Text::_('COM_SMANLAYTICS_HEADING_STATUS'); ?></th>
                            <th scope="col"><?php echo Text::_('COM_SMANLAYTICS_VALIDATE_DETAILS'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->report['steps'] as $step) : ?>
                            <tr>
                                <th scope="row"><?php echo $this->escape($step['step']); ?></th>
                                <td>
                                    <span class="badge <?php echo $badge[$step['status']] ?? 'bg-secondary'; ?>"><?php echo Text::_('COM_SMANLAYTICS_VALIDATE_STATUS_' . strtoupper($this->escape($step['status']))); ?></span>
                                    <?php if ($step['ms'] > 0) : ?>
                                        <div class="small text-body-secondary"><?php echo Text::sprintf('COM_SMANLAYTICS_UNIT_MILLISECONDS', (int) $step['ms']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?php foreach ($step['lines'] as $line) : ?>
                                        <div><?php echo $this->escape($line); ?></div>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <label class="form-label" for="validate-text"><?php echo Text::_('COM_SMANLAYTICS_VALIDATE_COPY'); ?></label>
            <textarea class="form-control font-monospace small" id="validate-text" rows="14" readonly><?php echo $this->escape($this->reportText); ?></textarea>
        </div>
    </section>
<?php endif; ?>
