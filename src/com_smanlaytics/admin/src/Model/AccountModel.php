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
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Settings of one connected account. Deletion goes through AccountService::disconnect().
 *
 * @since  0.3.0
 */
class AccountModel extends AdminModel
{
    /**
     * An account that was offered after a sign-in but not chosen yet cannot be opened.
     *
     * @param   integer|null  $pk
     *
     * @return  \stdClass|false
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if (\is_object($item) && ($item->status ?? '') === AccountService::STATUS_PENDING) {
            throw new \RuntimeException(Text::_('COM_SMANLAYTICS_ERROR_ACCOUNT_PENDING'), 404);
        }

        return $item;
    }

    /**
     * @param   array<string, mixed>  $data
     *
     * @return  boolean
     */
    public function save($data)
    {
        $this->assertChosen([(int) ($data['id'] ?? 0)]);

        return parent::save($data);
    }

    /**
     * @param   array<mixed>  $pks
     * @param   integer       $value
     *
     * @return  boolean
     */
    public function publish(&$pks, $value = 1)
    {
        $this->assertChosen($pks);

        return parent::publish($pks, $value);
    }

    /**
     * Accounts offered after a sign-in belong to the administrator who signed in until they are chosen.
     *
     * @param   array<mixed>  $ids
     */
    private function assertChosen(array $ids): void
    {
        $ids = array_filter(array_map('intval', $ids));

        if (!$ids) {
            return;
        }

        $db      = $this->getDatabase();
        $pending = AccountService::STATUS_PENDING;
        $query   = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__smanlaytics_accounts'))
            ->whereIn($db->quoteName('id'), $ids)
            ->where($db->quoteName('status') . ' = :pending')
            ->bind(':pending', $pending);

        if ((int) $db->setQuery($query)->loadResult() > 0) {
            throw new \RuntimeException(Text::_('COM_SMANLAYTICS_ERROR_ACCOUNT_PENDING'), 404);
        }
    }

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_ACCOUNT';

    /**
     * @param   array<string, mixed>  $data
     * @param   boolean               $loadData
     *
     * @return  \Joomla\CMS\Form\Form|false
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_smanlaytics.account', 'account', ['control' => 'jform', 'load_data' => $loadData]);

        // As in core components: without "Edit State" the published field can be seen but not changed.
        if ($form && !$this->canEditState((object) [])) {
            $form->setFieldAttribute('state', 'disabled', 'true');
            $form->setFieldAttribute('state', 'filter', 'unset');
        }

        return $form;
    }

    /**
     * @return  mixed
     */
    protected function loadFormData()
    {
        $app  = Factory::getApplication();
        $data = $app instanceof CMSWebApplicationInterface ? $app->getUserState('com_smanlaytics.edit.account.data', []) : [];

        if (empty($data)) {
            $data = $this->getItem();
        }

        $this->preprocessData('com_smanlaytics.account', $data);

        return $data;
    }

    /**
     * Accounts are removed with "Disconnect", which also deletes their data and tokens.
     *
     * @param   object  $record
     */
    protected function canDelete($record)
    {
        return false;
    }

    /**
     * @param   object  $record
     */
    protected function canEditState($record)
    {
        return $this->getCurrentUser()->authorise('core.edit.state', 'com_smanlaytics');
    }
}
