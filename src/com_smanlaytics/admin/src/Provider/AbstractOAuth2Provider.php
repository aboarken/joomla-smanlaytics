<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Standard OAuth 2.0 authorization-code flow (RFC 6749) with PKCE (RFC 7636) and token
 * revocation (RFC 7009). Platforms that deviate override the relevant methods.
 *
 * @since  0.3.0
 */
abstract class AbstractOAuth2Provider implements ProviderInterface, HttpClientAwareInterface
{
    protected const AUTH_CLIENT_SECRET_POST  = 'client_secret_post';
    protected const AUTH_CLIENT_SECRET_BASIC = 'client_secret_basic';

    private ?ApiClient $apiClient = null;

    abstract protected function getAuthorizeEndpoint(): string;

    abstract protected function getTokenEndpoint(): string;

    /**
     * Endpoint for RFC 7009 token revocation, or '' if the platform has none.
     */
    protected function getRevokeEndpoint(): string
    {
        return '';
    }

    /**
     * How the client authenticates at the token endpoint.
     */
    protected function getTokenEndpointAuthMethod(): string
    {
        return self::AUTH_CLIENT_SECRET_POST;
    }

    protected function usesPkce(): bool
    {
        return true;
    }

    /**
     * Separator between scopes in the authorization URL.
     */
    protected function getScopeSeparator(): string
    {
        return ' ';
    }

    /**
     * Extra query parameters for the authorization URL (e.g. access_type=offline).
     *
     * @return  array<string, string>
     */
    protected function getExtraAuthorizationParams(AppCredentials $app): array
    {
        return [];
    }

    public function setApiClient(ApiClient $client): void
    {
        $this->apiClient = $client;
    }

    protected function api(): ApiClient
    {
        if ($this->apiClient === null) {
            throw new \LogicException('The provider "' . $this->getKey() . '" has no API client; it must be obtained through the provider registry.');
        }

        return $this->apiClient;
    }

    public function getAuthorizationUrl(AppCredentials $app, string $state, string $codeChallenge): string
    {
        $params = [
            'response_type' => 'code',
            'client_id'     => $app->clientId,
            'redirect_uri'  => $app->redirectUri,
            'state'         => $state,
        ];

        $scopes = $this->getCapabilities()->scopes;

        if ($scopes) {
            $params['scope'] = implode($this->getScopeSeparator(), $scopes);
        }

        if ($this->usesPkce()) {
            $params['code_challenge']        = $codeChallenge;
            $params['code_challenge_method'] = 'S256';
        }

        $params += $this->getExtraAuthorizationParams($app);

        $url = $this->getAuthorizeEndpoint();

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(AppCredentials $app, string $code, string $codeVerifier): TokenSet
    {
        $form = [
            'grant_type'   => 'authorization_code',
            'code'         => $code,
            'redirect_uri' => $app->redirectUri,
        ];

        if ($this->usesPkce()) {
            $form['code_verifier'] = $codeVerifier;
        }

        return $this->requestToken($app, $form);
    }

    public function refreshToken(AppCredentials $app, TokenSet $token): TokenSet
    {
        if ($token->refreshToken === null || $token->refreshToken === '') {
            throw new ApiException('The platform did not issue a refresh token; the account must be reauthorized.', ApiException::AUTH);
        }

        $fresh = $this->requestToken($app, ['grant_type' => 'refresh_token', 'refresh_token' => $token->refreshToken]);

        return $token->withRefreshed($fresh);
    }

    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        $endpoint = $this->getRevokeEndpoint();

        if ($endpoint === '') {
            return;
        }

        [$form, $headers] = $this->clientAuthentication($app, ['token' => $token->refreshToken ?: $token->accessToken]);
        $this->api()->postForm($endpoint, $form, $headers);
    }

    /**
     * @param   array<string, string>  $form
     */
    protected function requestToken(AppCredentials $app, array $form): TokenSet
    {
        [$form, $headers] = $this->clientAuthentication($app, $form);

        return $this->parseTokenResponse($this->api()->postForm($this->getTokenEndpoint(), $form, $headers)->json());
    }

    /**
     * @param   array<string, string>  $form
     *
     * @return  array{0: array<string, string>, 1: array<string, string>}
     */
    protected function clientAuthentication(AppCredentials $app, array $form): array
    {
        if ($this->getTokenEndpointAuthMethod() === self::AUTH_CLIENT_SECRET_BASIC) {
            return [$form, ['Authorization' => 'Basic ' . base64_encode(rawurlencode($app->clientId) . ':' . rawurlencode($app->clientSecret))]];
        }

        return [$form + ['client_id' => $app->clientId, 'client_secret' => $app->clientSecret], []];
    }

    /**
     * @param   array<mixed>  $data
     */
    protected function parseTokenResponse(array $data, ?int $now = null): TokenSet
    {
        $now = $now ?? time();

        if (empty($data['access_token']) || !\is_string($data['access_token'])) {
            throw new ApiException('The platform did not return an access token.', ApiException::PERMANENT);
        }

        $scope = $data['scope'] ?? '';
        $scopes = \is_array($scope) ? array_values(array_map('strval', $scope)) : preg_split('/[\s,]+/', (string) $scope, -1, PREG_SPLIT_NO_EMPTY);

        return new TokenSet(
            $data['access_token'],
            isset($data['refresh_token']) && \is_string($data['refresh_token']) && $data['refresh_token'] !== '' ? $data['refresh_token'] : null,
            isset($data['expires_in']) && is_numeric($data['expires_in']) ? $now + (int) $data['expires_in'] : null,
            $scopes ?: [],
            strtolower((string) ($data['token_type'] ?? 'bearer')),
            isset($data['refresh_token_expires_in']) && is_numeric($data['refresh_token_expires_in']) ? $now + (int) $data['refresh_token_expires_in'] : null
        );
    }

    /**
     * Authorization header for API calls.
     *
     * @return  array<string, string>
     */
    protected function bearer(TokenSet $token): array
    {
        return ['Authorization' => 'Bearer ' . $token->accessToken];
    }
}
