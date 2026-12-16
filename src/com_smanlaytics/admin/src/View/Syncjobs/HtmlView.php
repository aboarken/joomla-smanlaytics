<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\View\Syncjobs;

use Smanlaytics\Component\Smanlaytics\Administrator\View\AbstractListView;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Syncjobs list view.
 *
 * @since  0.2.0
 */
class HtmlView extends AbstractListView
{
    protected function getTitleKey(): string
    {
        return 'COM_SMANLAYTICS_TITLE_SYNC';
    }

    protected function getTitleIcon(): string
    {
        return 'refresh';
    }
}
