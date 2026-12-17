<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Controller;

use Joomla\CMS\MVC\Controller\FormController;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Edits the settings of a connected account. Accounts are created only through the OAuth flow.
 *
 * @since  0.3.0
 */
class AccountController extends FormController
{
    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_ACCOUNT';

    /**
     * @param   array<string, mixed>  $data
     */
    protected function allowAdd($data = [])
    {
        return false;
    }
}
