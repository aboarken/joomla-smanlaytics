<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Controller;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Joomla gives every controller a "display" task. Screens are shown only by DisplayController,
 * which checks each screen's permission, so the task is refused on all other controllers.
 *
 * @since  1.1.7
 */
trait NoDisplayTrait
{
    /**
     * @param   boolean               $cachable
     * @param   array<string, mixed>  $urlparams
     *
     * @return  static
     */
    public function display($cachable = false, $urlparams = [])
    {
        throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
    }
}
