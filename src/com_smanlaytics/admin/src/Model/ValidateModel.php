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
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Data of the Validate Integration screen.
 *
 * @since  1.1.11
 */
class ValidateModel extends BaseDatabaseModel
{
    /**
     * Accounts that can be validated.
     *
     * @return  list<object>
     */
    public function getAccounts(): array
    {
        $db      = $this->getDatabase();
        $pending = AccountService::STATUS_PENDING;
        $query   = $db->createQuery()
            ->select($db->quoteName(['id', 'provider', 'name', 'status']))
            ->from($db->quoteName('#__smanlaytics_accounts'))
            ->where($db->quoteName('status') . ' <> :pending')
            ->bind(':pending', $pending)
            ->order($db->quoteName(['provider', 'name']));

        return $db->setQuery($query)->loadObjectList();
    }

    public function getPackageVersion(): string
    {
        $db      = $this->getDatabase();
        $element = 'pkg_smanlaytics';
        $query   = $db->createQuery()
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':element', $element);
        $manifest = json_decode((string) $db->setQuery($query)->loadResult(), true);

        return (string) ($manifest['version'] ?? '?');
    }
}
