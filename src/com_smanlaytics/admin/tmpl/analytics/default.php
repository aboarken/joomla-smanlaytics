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

/** @var \Smanlaytics\Component\Smanlaytics\Administrator\View\Analytics\HtmlView $this */
?>
<?php if (!$this->hasData) : ?>
    <div class="px-4 py-5 my-5 text-center">
        <span class="fa-8x mb-4 icon-chart" aria-hidden="true"></span>
        <h1 class="display-5 fw-bold"><?php echo Text::_('COM_SMANLAYTICS_ANALYTICS_EMPTYSTATE_TITLE'); ?></h1>
        <div class="col-lg-6 mx-auto">
            <p class="lead mb-4"><?php echo Text::_('COM_SMANLAYTICS_ANALYTICS_EMPTYSTATE_CONTENT'); ?></p>
            <a class="btn btn-primary btn-lg px-4" href="<?php echo Route::_('index.php?option=com_smanlaytics&view=accounts'); ?>"><?php echo Text::_('COM_SMANLAYTICS_GO_TO_ACCOUNTS'); ?></a>
        </div>
    </div>
<?php else : ?>
    <div class="alert alert-info">
        <span class="icon-info-circle" aria-hidden="true"></span>
        <?php echo Text::_('COM_SMANLAYTICS_ANALYTICS_DATA_AVAILABLE'); ?>
    </div>
<?php endif; ?>
