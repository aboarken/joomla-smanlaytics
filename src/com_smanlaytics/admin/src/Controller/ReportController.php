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
 * Creates and edits saved reports (permission "Manage Reports").
 *
 * @since  0.10.0
 */
class ReportController extends FormController
{
    use NoDisplayTrait;

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_REPORT';

    /**
     * @param   array<string, mixed>  $data
     */
    protected function allowAdd($data = [])
    {
        return $this->app->getIdentity()->authorise('smanlaytics.report.manage', 'com_smanlaytics');
    }

    /**
     * @param   array<string, mixed>  $data
     * @param   string                $key
     */
    protected function allowEdit($data = [], $key = 'id')
    {
        return $this->app->getIdentity()->authorise('smanlaytics.report.manage', 'com_smanlaytics');
    }
}
