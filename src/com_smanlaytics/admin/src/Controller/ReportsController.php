<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Controller;

use Joomla\CMS\MVC\Controller\AdminController;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Deletes saved reports. The model checks the "Manage Reports" permission.
 *
 * @since  0.10.0
 */
class ReportsController extends AdminController
{
    use NoDisplayTrait;

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_REPORTS';

    /**
     * @param   string                $name
     * @param   string                $prefix
     * @param   array<string, mixed>  $config
     *
     * @return  \Joomla\CMS\MVC\Model\BaseDatabaseModel
     */
    public function getModel($name = 'Report', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }
}
