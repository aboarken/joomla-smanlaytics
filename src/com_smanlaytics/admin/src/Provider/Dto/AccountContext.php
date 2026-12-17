<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * What a provider needs to act on one connected account.
 *
 * @since  0.3.0
 */
final class AccountContext
{
    /**
     * @param   array<string, mixed>  $params    Per-account settings.
     * @param   string                $timezone  IANA time zone the platform reports the account in.
     */
    public function __construct(
        public readonly int $accountId,
        public readonly string $externalId,
        public readonly string $accountType,
        public readonly TokenSet $token,
        public readonly array $params = [],
        public readonly string $timezone = 'UTC'
    ) {
    }
}
