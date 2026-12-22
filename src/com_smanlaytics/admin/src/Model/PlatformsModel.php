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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Platform integrations overview: plugin status, app credential status and connected account count.
 * Client secrets are never selected.
 *
 * @since  0.2.0
 */
class PlatformsModel extends BaseDatabaseModel
{
    use ComponentTrait;

    /**
     * @return  list<object>
     */
    public function getItems(): array
    {
        $db = $this->getDatabase();

        $query = $db->createQuery()
            ->select(
                [
                    $db->quoteName('provider'),
                    $db->quoteName('enabled'),
                    'CASE WHEN ' . $db->quoteName('client_id') . ' <> ' . $db->quote('') . ' THEN 1 ELSE 0 END AS ' . $db->quoteName('has_client_id'),
                    $db->quoteName('api_version'),
                    $db->quoteName('modified'),
                ]
            )
            ->from($db->quoteName('#__smanlaytics_platforms'));
        $rows = $db->setQuery($query)->loadObjectList('provider');

        $query = $db->createQuery()
            ->select([$db->quoteName('provider'), 'COUNT(*) AS ' . $db->quoteName('accounts')])
            ->from($db->quoteName('#__smanlaytics_accounts'))
            ->where($db->quoteName('status') . ' <> ' . $db->quote('pending'))
            ->group($db->quoteName('provider'));
        $counts = $db->setQuery($query)->loadAssocList('provider', 'accounts');

        $items     = [];
        $providers = $this->smanlaytics()->getProviderRegistry()->all();
        $catalog   = PlatformCatalog::all();

        // Third-party providers that are not in the built-in catalog are listed as well.
        foreach ($providers as $key => $provider) {
            if (!isset($catalog[$key])) {
                $capabilities  = $provider->getCapabilities();
                $catalog[$key] = [
                    'label'  => $provider->getName(),
                    'api'    => '',
                    'origin' => $capabilities->dataOrigin,
                    'docs'   => $capabilities->documentationUrl,
                ];
            }
        }

        foreach ($catalog as $key => $platform) {
            $row     = $rows[$key] ?? null;
            $items[] = (object) [
                'key'           => $key,
                'network'       => $platform['ads'] ?? $key,
                'label'         => isset($providers[$key]) ? $providers[$key]->getName() : $platform['label'],
                'api'           => $platform['api'],
                'origin'        => $platform['origin'],
                'docs'          => $platform['docs'],
                'plugin'        => isset($providers[$key]),
                'experimental'  => isset($providers[$key]) && $providers[$key]->getCapabilities()->experimental,
                'configured'    => $row !== null && (int) $row->has_client_id === 1,
                'enabled'       => $row !== null && (int) $row->enabled === 1,
                'api_version'   => $row->api_version ?? '',
                'accounts'      => (int) ($counts[$key] ?? 0),
            ];
        }

        return $items;
    }

    public function getRedirectUri(): string
    {
        return $this->smanlaytics()->getPlatformRepository()->getRedirectUri();
    }
}
