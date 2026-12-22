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
 * An account (page, channel, organization, profile, ad account …) the authorization gives access to.
 *
 * @since  0.3.0
 */
final class AccountDescriptor
{
    /**
     * @param   ?TokenSet  $token  An account-specific token (e.g. a Facebook Page token); null to use the authorization's token.
     * @param   string     $currency  ISO 4217 code of an ad account's money values; empty for organic accounts.
     * @param   string     $network   Social platform the figures belong to ("facebook", "youtube" …), so that ad
     *                                accounts are shown with their platform; empty for the provider's own key.
     * @param   array<string, scalar>  $params  Values the provider needs again for later calls (never secrets);
     *                                passed back in AccountContext::$params.
     */
    public function __construct(
        public readonly string $externalId,
        public readonly string $accountType,
        public readonly string $name,
        public readonly string $handle = '',
        public readonly string $avatarUrl = '',
        public readonly ?TokenSet $token = null,
        public readonly string $timezone = 'UTC',
        public readonly string $currency = '',
        public readonly string $network = '',
        public readonly array $params = []
    ) {
    }
}
