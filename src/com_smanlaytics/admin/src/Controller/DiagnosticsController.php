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
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Maintenance actions of the Diagnostics screen.
 *
 * @since  1.1.12
 */
class DiagnosticsController extends BaseController
{
    use ComponentTrait;
    use NoDisplayTrait;

    /**
     * Encrypts stored secrets and tokens with the current key, after the key was changed.
     */
    public function reencrypt(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('smanlaytics.credentials.manage', 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $result = $this->smanlaytics()->getKeyRotation()->run();
        $this->smanlaytics()->getActivityLogger()->info('Stored secrets encrypted with the current key.', $result);

        if ($result['changed'] > 0) {
            $this->app->enqueueMessage(Text::plural('COM_SMANLAYTICS_N_VALUES_REENCRYPTED', $result['changed']), 'message');
        }

        if ($result['failed'] > 0) {
            $this->app->enqueueMessage(Text::plural('COM_SMANLAYTICS_N_VALUES_NOT_REENCRYPTED', $result['failed']), 'warning');
        }

        $this->setRedirect(Route::_('index.php?option=com_smanlaytics&view=diagnostics', false));
    }
}
