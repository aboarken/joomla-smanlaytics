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
 * Runs the live validation of an account's integration (Diagnostics → Validate Integration).
 *
 * It calls the platform's API, so it needs both "View Logs" and "Run Synchronization".
 *
 * @since  1.0.0
 */
class ValidateController extends BaseController
{
    use ComponentTrait;
    use NoDisplayTrait;

    public const STATE_KEY = 'com_smanlaytics.validate.report';

    public function run(): void
    {
        $this->checkToken();

        $user = $this->app->getIdentity();

        if (!$user->authorise('smanlaytics.logs.view', 'com_smanlaytics') || !$user->authorise('smanlaytics.sync.run', 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $accountId = $this->input->post->getInt('account_id', 0);
        $steps     = $accountId > 0 && $this->smanlaytics()->getAccountService()->isConfirmed($accountId)
            ? $this->smanlaytics()->getAccountValidator()->run($accountId)
            : [];

        $this->smanlaytics()->getActivityLogger()->info('Account validation run.', ['steps' => \count($steps)], $accountId);

        if ($this->app instanceof \Joomla\CMS\Application\CMSApplication) {
            $this->app->setUserState(self::STATE_KEY, ['account_id' => $accountId, 'ran_at' => gmdate('Y-m-d H:i:s'), 'steps' => $steps]);
        }

        $this->setRedirect(Route::_('index.php?option=com_smanlaytics&view=validate', false));
    }
}
