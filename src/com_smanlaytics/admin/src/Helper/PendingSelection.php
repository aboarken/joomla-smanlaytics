<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Helper;

use Joomla\Session\SessionInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Remembers which account selections (pending connections) the current session may confirm: only
 * the session that completed the sign-in. Another administrator cannot view, confirm or discard it.
 *
 * @since  0.10.0
 */
final class PendingSelection
{
    private const KEY = 'com_smanlaytics.pending_selection';

    public static function allow(SessionInterface $session, int $connectionId): void
    {
        $ids   = self::ids($session);
        $ids[] = $connectionId;
        $session->set(self::KEY, \array_slice(array_values(array_unique($ids)), -5));
    }

    public static function isAllowed(SessionInterface $session, int $connectionId): bool
    {
        return $connectionId > 0 && \in_array($connectionId, self::ids($session), true);
    }

    public static function forget(SessionInterface $session, int $connectionId): void
    {
        $session->set(self::KEY, array_values(array_diff(self::ids($session), [$connectionId])));
    }

    /**
     * @return  list<int>
     */
    private static function ids(SessionInterface $session): array
    {
        $ids = $session->get(self::KEY, []);

        return \is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }
}
