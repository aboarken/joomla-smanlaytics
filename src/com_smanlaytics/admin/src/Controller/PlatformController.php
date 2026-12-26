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
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Edits a platform's app credentials. Requires the "Manage API Credentials" permission.
 *
 * @since  0.3.0
 */
class PlatformController extends FormController
{
    use ComponentTrait;
    use NoDisplayTrait;

    private const ACTION = 'smanlaytics.credentials.manage';

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SMANLAYTICS_PLATFORM';

    /**
     * @var string
     */
    protected $view_list = 'platforms';

    /**
     * Opens the credentials form of a platform, creating its (disabled) record on first use.
     */
    public function configure(): void
    {
        $this->checkToken('get');

        if (!$this->allowAdd()) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $provider = $this->input->getCmd('provider', '');

        if (!$this->smanlaytics()->getProviderRegistry()->has($provider)) {
            $this->setRedirect(
                Route::_('index.php?option=com_smanlaytics&view=platforms', false),
                Text::_('COM_SMANLAYTICS_ERROR_PLUGIN_REQUIRED'),
                'warning'
            );

            return;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__smanlaytics_platforms'))
            ->where($db->quoteName('provider') . ' = :provider')
            ->bind(':provider', $provider);
        $id = (int) $db->setQuery($query)->loadResult();

        if ($id === 0) {
            $now = Factory::getDate()->toSql();
            $row = (object) [
                'provider'    => $provider,
                'enabled'     => 0,
                'client_id'   => '',
                'created'     => $now,
                'created_by'  => (int) $this->app->getIdentity()->id,
                'modified'    => $now,
                'modified_by' => (int) $this->app->getIdentity()->id,
            ];
            $db->insertObject('#__smanlaytics_platforms', $row, 'id');
            $id = (int) $row->id;
        }

        $this->setRedirect(Route::_('index.php?option=com_smanlaytics&task=platform.edit&id=' . $id, false));
    }

    /**
     * Platform records are created by configure() for a registered provider only.
     *
     * @return  boolean
     */
    /**
     * After a failed save Joomla keeps the submitted form in the session, to fill it in again.
     * The client secret must not stay there in plain text.
     *
     * @param   string|null  $key
     * @param   string|null  $urlVar
     *
     * @return  boolean
     */
    public function save($key = null, $urlVar = null)
    {
        $saved   = parent::save($key, $urlVar);
        $context = $this->option . '.edit.' . $this->context . '.data';
        $data    = $this->app->getUserState($context);

        if (\is_array($data) && \array_key_exists('client_secret', $data)) {
            unset($data['client_secret']);
            $this->app->setUserState($context, $data);
        }

        return $saved;
    }

    public function add()
    {
        $this->setRedirect(Route::_('index.php?option=com_smanlaytics&view=platforms', false));

        return false;
    }

    /**
     * @param   array<string, mixed>  $data
     */
    protected function allowAdd($data = [])
    {
        return $this->app->getIdentity()->authorise(self::ACTION, 'com_smanlaytics');
    }

    /**
     * @param   array<string, mixed>  $data
     * @param   string                $key
     */
    protected function allowEdit($data = [], $key = 'id')
    {
        return $this->app->getIdentity()->authorise(self::ACTION, 'com_smanlaytics');
    }
}
