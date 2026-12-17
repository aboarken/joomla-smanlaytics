<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Contract every platform integration implements (authentication and accounts).
 *
 * Providers are registered by plugins in the "smanlaytics" group through the
 * onSmanlayticsRegisterProviders event. Implementations must use the platform's official API
 * only, and must throw Service\Http\ApiException for API failures.
 *
 * @since  0.3.0
 */
interface ProviderInterface
{
    /**
     * Unique key: lower-case letters, digits and underscores, e.g. "youtube".
     */
    public function getKey(): string;

    /**
     * Human-readable platform name.
     */
    public function getName(): string;

    public function getCapabilities(): Capabilities;

    /**
     * Exact host names of the API endpoints this provider calls (HTTPS only).
     *
     * @return  list<string>
     */
    public function getAllowedHosts(): array;

    /**
     * URL of the platform's consent screen.
     */
    public function getAuthorizationUrl(AppCredentials $app, string $state, string $codeChallenge): string;

    /**
     * Exchanges an authorization code for tokens.
     */
    public function exchangeCode(AppCredentials $app, string $code, string $codeVerifier): TokenSet;

    /**
     * Obtains a new access token. Throws an ApiException with category AUTH when the platform
     * no longer accepts the refresh token (the account must then be reauthorized).
     */
    public function refreshToken(AppCredentials $app, TokenSet $token): TokenSet;

    /**
     * Revokes the authorization at the platform, where supported. Must not throw for unsupported platforms.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void;

    /**
     * The platform user who granted the authorization.
     */
    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity;

    /**
     * Accounts the authorization gives access to.
     *
     * @return  list<AccountDescriptor>
     */
    public function discoverAccounts(AppCredentials $app, TokenSet $token): array;

    /**
     * Makes a lightweight authenticated call to confirm access still works.
     */
    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus;
}
