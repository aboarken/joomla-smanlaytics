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

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Default controller: renders the requested view after an ACL check.
 *
 * @since  0.2.0
 */
class DisplayController extends BaseController
{
    /**
     * @var string
     */
    protected $default_view = 'dashboard';

    /**
     * Views that require a permission beyond core.manage.
     *
     * @var array<string, string>
     */
    private const VIEW_PERMISSIONS = [
        'logs'        => 'smanlaytics.logs.view',
        'diagnostics' => 'smanlaytics.logs.view',
        'validate'    => 'smanlaytics.logs.view',
    ];

    /**
     * @param   boolean               $cachable   If true, the view output will be cached.
     * @param   array<string, mixed>  $urlparams  Safe URL parameters and their variable types.
     *
     * @return  static
     */
    public function display($cachable = false, $urlparams = [])
    {
        $view = strtolower($this->input->get('view', $this->default_view, 'cmd'));
        $user = $this->app->getIdentity();

        if (isset(self::VIEW_PERMISSIONS[$view]) && !$user->authorise(self::VIEW_PERMISSIONS[$view], 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        // Edit forms may only be opened through their controller's edit task (as in core components).
        // Normalise as the view does ("_:edit" renders edit.php), so the check cannot be sidestepped.
        $layout = (string) $this->input->get('layout', 'default', 'string');
        // Joomla drops other characters from the name before it loads the file ("ed!it" also renders edit.php).
        $layout = str_contains($layout, ':') ? (explode(':', $layout)[1] ?? '') : $layout;
        $layout = strtolower((string) preg_replace('/[^A-Z0-9_\.-]/i', '', $layout));
        $id     = $this->input->getInt('id', 0);

        $editForm = \in_array($view, ['account', 'platform', 'report'], true) && $layout === 'edit';

        if ($editForm && !$this->checkEditId('com_smanlaytics.edit.' . $view, $id)) {
            if (!\count($this->app->getMessageQueue())) {
                $this->setMessage(Text::sprintf('JLIB_APPLICATION_ERROR_UNHELD_ID', $id), 'error');
            }

            $this->setRedirect(Route::_('index.php?option=com_smanlaytics&view=' . $view . 's', false));

            return $this;
        }

        return parent::display($cachable, $urlparams);
    }
}
