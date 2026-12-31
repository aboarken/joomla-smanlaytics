<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Model;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Edits a saved report definition.
 *
 * @since  0.10.0
 */
class ReportModel extends AdminModel
{
    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_REPORT';

    /**
     * The stored record as it is, or null.
     */
    public function find(int $id): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__smanlaytics_reports'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * @param   array<string, mixed>  $data
     * @param   boolean               $loadData
     *
     * @return  \Joomla\CMS\Form\Form|false
     */
    public function getForm($data = [], $loadData = true)
    {
        return $this->loadForm('com_smanlaytics.report', 'report', ['control' => 'jform', 'load_data' => $loadData]);
    }

    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item && \is_string($item->config ?? null)) {
            $config       = json_decode($item->config, true);
            $item->config = \is_array($config) ? $config : [];
        }

        return $item;
    }

    /**
     * @return  mixed
     */
    protected function loadFormData()
    {
        $app  = Factory::getApplication();
        $data = $app instanceof CMSWebApplicationInterface ? $app->getUserState('com_smanlaytics.edit.report.data', []) : [];

        if (empty($data)) {
            $data = $this->getItem();
        }

        $this->preprocessData('com_smanlaytics.report', $data);

        return $data;
    }

    protected function canDelete($record)
    {
        return $this->getCurrentUser()->authorise('smanlaytics.report.manage', 'com_smanlaytics');
    }

    protected function canEditState($record)
    {
        return $this->getCurrentUser()->authorise('smanlaytics.report.manage', 'com_smanlaytics');
    }
}
