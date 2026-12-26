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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;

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
    use ComponentTrait;
    use NoDisplayTrait;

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

    /**
     * A changed name, time zone or state changes what the analytics screens show.
     *
     * @param   \Joomla\CMS\MVC\Model\BaseDatabaseModel  $model
     * @param   array<string, mixed>                      $validData
     *
     * @return  void
     */
    protected function postSaveHook(\Joomla\CMS\MVC\Model\BaseDatabaseModel $model, $validData = [])
    {
        $this->smanlaytics()->getAnalyticsService()->flush();
    }
}
