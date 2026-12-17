<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use Joomla\Http\Http;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Tests\Support\FakeTransport;

final class OAuth2ProviderTest extends TestCase
{
    private FakeTransport $transport;

    private function provider(string $authMethod = 'client_secret_post'): AbstractOAuth2Provider
    {
        $provider = new class ($authMethod) extends AbstractOAuth2Provider {
            public function __construct(private readonly string $authMethod)
            {
            }

            public function getKey(): string
            {
                return 'example';
            }

            public function getName(): string
            {
                return 'Example';
            }

            public function getCapabilities(): Capabilities
            {
                return new Capabilities(Capabilities::ORIGIN_ORGANIC, ['read:stats', 'read:profile']);
            }

            public function getAllowedHosts(): array
            {
                return ['auth.example.test'];
            }

            protected function getAuthorizeEndpoint(): string
            {
                return 'https://auth.example.test/authorize?prompt=consent';
            }

            protected function getTokenEndpoint(): string
            {
                return 'https://auth.example.test/token';
            }

            protected function getTokenEndpointAuthMethod(): string
            {
                return $this->authMethod;
            }

            public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
            {
                return new ProviderIdentity('u1');
            }

            public function discoverAccounts(AppCredentials $app, TokenSet $token): array
            {
                return [];
            }

            public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
            {
                return new ConnectionStatus(true);
            }
        };

        $this->transport = new FakeTransport();
        $provider->setApiClient(new ApiClient(new Http([], $this->transport), $provider->getAllowedHosts(), new LogSanitizer()));

        return $provider;
    }

    private function app(): AppCredentials
    {
        return new AppCredentials('client-1', 'secret-1', 'https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback');
    }

    public function testAuthorizationUrl(): void
    {
        $url = $this->provider()->getAuthorizationUrl($this->app(), 'STATE', 'CHALLENGE');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://auth.example.test/authorize?prompt=consent&', $url);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('client-1', $query['client_id']);
        $this->assertSame('https://site.test/administrator/index.php?option=com_smanlaytics&task=oauth.callback', $query['redirect_uri']);
        $this->assertSame('STATE', $query['state']);
        $this->assertSame('read:stats read:profile', $query['scope']);
        $this->assertSame('CHALLENGE', $query['code_challenge']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertArrayNotHasKey('client_secret', $query);
    }

    public function testCodeExchangeWithClientSecretPost(): void
    {
        $provider = $this->provider();
        $this->transport->queue(200, '{"access_token":"AT","refresh_token":"RT","expires_in":3600,"scope":"read:stats read:profile","token_type":"Bearer"}');

        $before = time();
        $token  = $provider->exchangeCode($this->app(), 'CODE', 'VERIFIER');

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('authorization_code', $form['grant_type']);
        $this->assertSame('CODE', $form['code']);
        $this->assertSame('VERIFIER', $form['code_verifier']);
        $this->assertSame('client-1', $form['client_id']);
        $this->assertSame('secret-1', $form['client_secret']);

        $this->assertSame('AT', $token->accessToken);
        $this->assertSame('RT', $token->refreshToken);
        $this->assertSame(['read:stats', 'read:profile'], $token->scopes);
        $this->assertSame('bearer', $token->tokenType);
        $this->assertGreaterThanOrEqual($before + 3600, $token->expiresAt);
    }

    public function testClientSecretBasic(): void
    {
        $provider = $this->provider('client_secret_basic');
        $this->transport->queue(200, '{"access_token":"AT"}');
        $provider->exchangeCode($this->app(), 'CODE', 'VERIFIER');

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertArrayNotHasKey('client_secret', $form);
        $this->assertSame('Basic ' . base64_encode('client-1:secret-1'), $this->transport->requests[0]['headers']['Authorization']);
    }

    public function testRefreshKeepsRefreshTokenWhenNoneIsReturned(): void
    {
        $provider = $this->provider();
        $this->transport->queue(200, '{"access_token":"AT2","expires_in":60}');

        $token = $provider->refreshToken($this->app(), new TokenSet('AT1', 'RT1', time() - 10, ['read:stats']));

        parse_str((string) $this->transport->requests[0]['data'], $form);
        $this->assertSame('refresh_token', $form['grant_type']);
        $this->assertSame('RT1', $form['refresh_token']);
        $this->assertSame('AT2', $token->accessToken);
        $this->assertSame('RT1', $token->refreshToken);
        $this->assertSame(['read:stats'], $token->scopes);
    }

    public function testRefreshWithoutRefreshTokenRequiresReauthorization(): void
    {
        try {
            $this->provider()->refreshToken($this->app(), new TokenSet('AT1'));
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::AUTH, $e->category);
        }

        $this->assertSame([], $this->transport->requests);
    }

    public function testMissingAccessTokenIsAnError(): void
    {
        $provider = $this->provider();
        $this->transport->queue(200, '{"error":"nope"}');

        $this->expectException(ApiException::class);
        $provider->exchangeCode($this->app(), 'CODE', 'VERIFIER');
    }

    public function testTokenSetExpiry(): void
    {
        $now = 1_800_000_000;
        $this->assertFalse((new TokenSet('a'))->isExpired($now));
        $this->assertTrue((new TokenSet('a', null, $now + 60))->isExpired($now));
        $this->assertFalse((new TokenSet('a', null, $now + 600))->isExpired($now));
        $this->assertFalse((new TokenSet('a', 'r', $now, [], 'bearer', $now - 1))->canRefresh($now));
        $this->assertTrue((new TokenSet('a', 'r', $now))->canRefresh($now));
    }

    public function testTokensAreHiddenFromDebugOutput(): void
    {
        $dump = print_r(new TokenSet('AT-SECRET', 'RT-SECRET'), true) . print_r($this->app(), true);

        $this->assertStringNotContainsString('AT-SECRET', $dump);
        $this->assertStringNotContainsString('RT-SECRET', $dump);
        $this->assertStringNotContainsString('secret-1', $dump);
    }
}
