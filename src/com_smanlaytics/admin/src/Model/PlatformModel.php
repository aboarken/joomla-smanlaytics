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
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SettingsFormInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\PlatformRepository;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * App credentials of one platform. The client secret is write-only: it is encrypted on save and
 * never loaded into the form.
 *
 * @since  0.3.0
 */
class PlatformModel extends AdminModel
{
    use ComponentTrait;

    private int $formRecordId = 0;

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_PLATFORM';

    /**
     * @param   array<string, mixed>  $data
     * @param   boolean               $loadData
     *
     * @return  \Joomla\CMS\Form\Form|false
     */
    public function getForm($data = [], $loadData = true)
    {
        // When saving, the record ID is only in the submitted data, not in the model state.
        $this->formRecordId = (int) ($data['id'] ?? 0);

        return $this->loadForm('com_smanlaytics.platform', 'platform', ['control' => 'jform', 'load_data' => $loadData]);
    }

    /**
     * Adds the settings a provider needs besides the client ID and secret.
     *
     * @param   \Joomla\CMS\Form\Form  $form
     * @param   mixed                  $data
     * @param   string                 $group
     */
    protected function preprocessForm(\Joomla\CMS\Form\Form $form, $data, $group = 'content')
    {
        $id    = (int) (((array) $data)['id'] ?? 0) ?: $this->formRecordId ?: (int) $this->getState('platform.id');
        $table = $this->getTable();

        if ($id > 0 && $table->load($id)) {
            $registry = $this->smanlaytics()->getProviderRegistry();
            $provider = $registry->has((string) $table->provider) ? $registry->get((string) $table->provider) : null;

            if ($provider instanceof SettingsFormInterface) {
                $form->load($provider->getSettingsForm());
            }
        }

        parent::preprocessForm($form, $data, $group);
    }

    /**
     * @param   ?int  $pk
     *
     * @return  object|false
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item) {
            $item->has_secret = !empty($item->client_secret_enc);
            unset($item->client_secret_enc);

            $settings       = json_decode((string) ($item->settings ?? ''), true);
            $item->settings = \is_array($settings) ? $settings : [];
        }

        return $item;
    }

    /**
     * @return  mixed
     */
    protected function loadFormData()
    {
        $app  = Factory::getApplication();
        $data = $app instanceof CMSWebApplicationInterface ? $app->getUserState('com_smanlaytics.edit.platform.data', []) : [];

        if (empty($data)) {
            $data = $this->getItem();
        }

        // Never send a secret back to the browser, not even from a failed submission.
        if (\is_array($data)) {
            unset($data['client_secret']);
        } elseif (\is_object($data)) {
            unset($data->client_secret);
        }

        $this->preprocessData('com_smanlaytics.platform', $data);

        return $data;
    }

    /**
     * The ID of a platform's record; creates a disabled one on first use.
     */
    public function findOrCreate(string $provider): int
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__smanlaytics_platforms'))
            ->where($db->quoteName('provider') . ' = :provider')
            ->bind(':provider', $provider);
        $id = (int) $db->setQuery($query)->loadResult();

        if ($id > 0) {
            return $id;
        }

        $now = Factory::getDate()->toSql();
        $row = (object) [
            'provider'    => $provider,
            'enabled'     => 0,
            'client_id'   => '',
            'created'     => $now,
            'created_by'  => (int) $this->getCurrentUser()->id,
            'modified'    => $now,
            'modified_by' => (int) $this->getCurrentUser()->id,
        ];
        $db->insertObject('#__smanlaytics_platforms', $row, 'id');

        return (int) $row->id;
    }

    /**
     * @param   array<string, mixed>  $data
     *
     * @return  boolean
     */
    public function save($data)
    {
        $id       = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->getTable() : null;

        if ($existing === null || !$existing->load($id)) {
            $this->setError(Text::_('COM_SMANLAYTICS_ERROR_PLATFORM_NOT_FOUND'));

            return false;
        }

        $provider = (string) $existing->provider;
        $secret   = trim((string) ($data['client_secret'] ?? ''));
        unset($data['client_secret']);

        if ($secret !== '') {
            $data['client_secret_enc'] = $this->smanlaytics()->getTokenVault()->encrypt($secret, PlatformRepository::secretContext($provider));
        }

        $hasSecret = $secret !== '' || !empty($existing->client_secret_enc);

        if (!empty($data['enabled']) && (trim((string) ($data['client_id'] ?? '')) === '' || !$hasSecret)) {
            $this->setError(Text::_('COM_SMANLAYTICS_ERROR_PLATFORM_INCOMPLETE'));

            return false;
        }

        $data['settings']    = json_encode(\is_array($data['settings'] ?? null) ? $data['settings'] : new \stdClass());
        $data['modified']    = Factory::getDate()->toSql();
        $data['modified_by'] = (int) $this->getCurrentUser()->id;

        if (!parent::save($data)) {
            return false;
        }

        $registry = $this->smanlaytics()->getProviderRegistry();
        $this->smanlaytics()->getAuditLogger()->log(
            $secret !== '' ? 'credentials_secret_updated' : 'credentials_updated',
            'platform',
            $id,
            $registry->has($provider) ? $registry->get($provider)->getName() : $provider
        );

        return true;
    }

    /**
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
        return $this->getCurrentUser()->authorise('smanlaytics.credentials.manage', 'com_smanlaytics');
    }
}
