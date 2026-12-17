<?php

/**
 * TEST FIXTURE ONLY - not part of the distributed package.
 *
 * A provider for the local stub OAuth server (tests/fixtures/oauth-stub). It exercises the
 * component's real OAuth, token and account code paths without a real platform.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Stubprovider\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;

\defined('_JEXEC') or die;

final class StubOAuthProvider extends AbstractOAuth2Provider
{
    private const BASE = 'https://oauthstub.test';

    public function getKey(): string
    {
        return 'stubprovider';
    }

    public function getName(): string
    {
        return 'Stub Platform (test)';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(Capabilities::ORIGIN_ORGANIC, ['stats.read', 'profile.read'], true, true, self::BASE . '/');
    }

    public function getAllowedHosts(): array
    {
        return ['oauthstub.test'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return self::BASE . '/authorize.php';
    }

    protected function getTokenEndpoint(): string
    {
        return self::BASE . '/token.php';
    }

    protected function getRevokeEndpoint(): string
    {
        return self::BASE . '/revoke.php';
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        $me = $this->api()->get(self::BASE . '/api.php', ['op' => 'me'], $this->bearer($token))->json();

        return new ProviderIdentity((string) ($me['id'] ?? ''), (string) ($me['name'] ?? ''));
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $data     = $this->api()->get(self::BASE . '/api.php', ['op' => 'accounts'], $this->bearer($token))->json();
        $accounts = [];

        foreach ($data['accounts'] ?? [] as $item) {
            $accounts[] = new AccountDescriptor(
                (string) $item['id'],
                (string) $item['type'],
                (string) $item['name'],
                (string) ($item['handle'] ?? ''),
                '',
                isset($item['account_token']) ? new TokenSet((string) $item['account_token']) : null
            );
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        $data = $this->api()->get(self::BASE . '/api.php', ['op' => 'account', 'id' => $account->externalId], $this->bearer($account->token))->json();

        return new ConnectionStatus(($data['id'] ?? '') === $account->externalId, (string) ($data['name'] ?? ''));
    }
}
