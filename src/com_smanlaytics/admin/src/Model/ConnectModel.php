<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Model;

use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Data for the "Connect an account" screens.
 *
 * @since  0.3.0
 */
class ConnectModel extends BaseDatabaseModel
{
    use ComponentTrait;

    /**
     * Registered providers and whether their app credentials are configured and enabled.
     *
     * @return  list<object{key: string, name: string, origin: string, scopes: list<string>, configured: bool}>
     */
    public function getProviders(): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('provider'))
            ->from($db->quoteName('#__smanlaytics_platforms'))
            ->where($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('client_id') . ' <> ' . $db->quote(''));
        $enabled = $db->setQuery($query)->loadColumn();

        $items = [];

        foreach ($this->smanlaytics()->getProviderRegistry()->all() as $key => $provider) {
            $capabilities = $provider->getCapabilities();
            $items[]      = (object) [
                'key'        => $key,
                'name'       => $provider->getName(),
                'origin'     => $capabilities->dataOrigin,
                'scopes'     => $capabilities->scopes,
                'configured' => \in_array($key, $enabled, true),
                'experimental' => $capabilities->experimental,
            ];
        }

        return $items;
    }

    /**
     * @return  list<object>
     */
    public function getPendingAccounts(int $connectionId): array
    {
        return $this->smanlaytics()->getAccountService()->getPendingAccounts($connectionId);
    }

    public function getConnectionName(int $connectionId): string
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['name', 'provider']))
            ->from($db->quoteName('#__smanlaytics_connections'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $connectionId, ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadObject();

        return $row ? (string) $row->name : '';
    }
}
