<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Holds an account's row until the end of the current transaction.
 *
 * @since  1.1.11
 */
final class AccountLock
{
    /**
     * @return  bool  False when the account does not exist.
     */
    public static function acquire(DatabaseInterface $db, int $accountId): bool
    {
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__smanlaytics_accounts'))
            ->where($db->quoteName('id') . ' = ' . $accountId);

        // SQLite (unit tests) has no row locks; its transactions lock the database.
        $sql = (string) $query . ($db->getServerType() === 'sqlite' ? '' : ' FOR UPDATE');

        return (int) $db->setQuery($sql)->loadResult() === $accountId;
    }
}
