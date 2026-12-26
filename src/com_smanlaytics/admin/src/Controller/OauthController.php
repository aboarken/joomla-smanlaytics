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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PendingSelection;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * OAuth flow: start (connect / reauthorize), platform callback, and account selection.
 *
 * Starting a flow and confirming a selection are POST requests protected by the CSRF token.
 * The callback is a GET request from the platform; it is protected by the single-use "state"
 * value that is bound to the administrator who started the flow.
 *
 * @since  0.3.0
 */
class OauthController extends BaseController
{
    use ComponentTrait;
    use NoDisplayTrait;

    private const ACTION = 'smanlaytics.account.connect';

    /**
     * Starts connecting a platform account.
     */
    public function connect(): void
    {
        $this->checkToken();
        $this->authorise();

        $provider = $this->input->post->getCmd('provider', '');

        try {
            $url = $this->smanlaytics()->getAccountService()->startAuthorization($provider, (int) $this->app->getIdentity()->id);
        } catch (AccountException $e) {
            $this->fail($e, 'index.php?option=com_smanlaytics&view=connect');

            return;
        }

        $this->setRedirect($url);
    }

    /**
     * Starts reauthorizing the connection of an account.
     */
    public function reauthorize(): void
    {
        $this->checkToken();
        $this->authorise();

        $cid       = array_map('intval', (array) $this->input->post->get('cid', [], 'array'));
        $accountId = $cid[0] ?? $this->input->post->getInt('id', 0);

        try {
            $url = $this->smanlaytics()->getAccountService()->startReauthorization($accountId, (int) $this->app->getIdentity()->id);
        } catch (AccountException $e) {
            $this->fail($e, 'index.php?option=com_smanlaytics&view=accounts');

            return;
        }

        $this->setRedirect($url);
    }

    /**
     * Redirect target registered with every platform.
     */
    public function callback(): void
    {
        $this->authorise();

        $query = $this->input->get;
        $state = substr($query->getAlnum('state', ''), 0, 128);
        // TikTok for Business sends its code as "auth_code".
        $code  = substr($query->getString('auth_code', '') ?: $query->getString('code', ''), 0, 4096);
        $error = substr($query->getCmd('error', ''), 0, 100);

        try {
            $result = $this->smanlaytics()->getAccountService()->completeAuthorization($state, $code, $error, (int) $this->app->getIdentity()->id);
            // Names, currencies and the list of accounts may have changed.
            $this->smanlaytics()->getAnalyticsService()->flush();
        } catch (AccountException $e) {
            $this->fail($e, 'index.php?option=com_smanlaytics&view=accounts');

            return;
        }

        if ($result->pendingAccounts > 0) {
            // Only this session may choose among the accounts found by this sign-in.
            PendingSelection::allow($this->session(), $result->connectionId);
            $this->setRedirect(Route::_('index.php?option=com_smanlaytics&view=connect&layout=select&connection=' . $result->connectionId, false));

            return;
        }

        $this->setRedirect(
            Route::_('index.php?option=com_smanlaytics&view=accounts', false),
            Text::plural(
                $result->reauthorized ? 'COM_SMANLAYTICS_N_ACCOUNTS_REAUTHORIZED' : 'COM_SMANLAYTICS_N_ACCOUNTS_UPDATED',
                $result->updatedAccounts
            )
        );
    }

    /**
     * Activates the accounts chosen on the selection screen and discards the rest.
     */
    public function confirm(): void
    {
        $this->checkToken();
        $this->authorise();

        $connectionId = $this->input->post->getInt('connection', 0);
        $session      = $this->session();

        if (!PendingSelection::isAllowed($session, $connectionId)) {
            $this->setRedirect(
                Route::_('index.php?option=com_smanlaytics&view=accounts', false),
                Text::_('COM_SMANLAYTICS_ERROR_SELECTION_NOT_YOURS'),
                'error'
            );

            return;
        }

        $selected = array_values(array_filter(array_map('intval', (array) $this->input->post->get('cid', [], 'array'))));
        $count    = $this->smanlaytics()->getAccountService()->confirmPending($connectionId, $selected);
        $this->smanlaytics()->getAnalyticsService()->flush();
        PendingSelection::forget($session, $connectionId);

        $this->setRedirect(
            Route::_('index.php?option=com_smanlaytics&view=accounts', false),
            $count > 0 ? Text::plural('COM_SMANLAYTICS_N_ACCOUNTS_CONNECTED', $count) : Text::_('COM_SMANLAYTICS_NO_ACCOUNTS_CONNECTED'),
            $count > 0 ? 'message' : 'warning'
        );
    }

    private function authorise(): void
    {
        if (!$this->app->getIdentity()->authorise(self::ACTION, 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    private function fail(AccountException $e, string $url): void
    {
        // System messages are rendered as HTML; arguments may contain names returned by a platform.
        $args = array_map(static fn ($arg): string => htmlspecialchars((string) $arg, ENT_QUOTES, 'UTF-8'), $e->args);

        $this->setRedirect(Route::_($url, false), Text::sprintf($e->getMessage(), ...$args), 'error');
    }

    private function session(): \Joomla\Session\SessionInterface
    {
        if (!$this->app instanceof \Joomla\CMS\Application\CMSWebApplicationInterface) {
            throw new \RuntimeException('Connecting accounts needs a web session.');
        }

        return $this->app->getSession();
    }
}
