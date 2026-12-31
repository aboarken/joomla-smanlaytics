<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Account;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\DiscoveryDiagnosticsInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderNoticesInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderRegistry;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Crypto\CryptoException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\ActivityLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\AuditLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\InvalidStateException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\OAuthStateManager;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\OAuth\PendingAuthorization;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\AccountLock;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Connecting, reauthorizing, testing and disconnecting social accounts.
 *
 * Callers (controllers) are responsible for CSRF and ACL checks; this service is responsible
 * for OAuth state validation, token storage and keeping the account records consistent.
 *
 * @since  0.3.0
 */
final class AccountService
{
    public const STATUS_ACTIVE          = 'active';
    public const STATUS_PENDING         = 'pending';
    public const STATUS_REAUTH_REQUIRED = 'reauth_required';
    public const STATUS_ERROR           = 'error';

    /**
     * Unconfirmed account selections are discarded after this many seconds.
     */
    private const PENDING_TTL = 3600;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly ProviderRegistry $registry,
        private readonly PlatformRepository $platforms,
        private readonly TokenStore $tokens,
        /**
         * Returns the OAuth state manager. It is created on first use because it needs a web session,
         * which scheduled tasks run from the CLI do not have.
         *
         * @var  \Closure(): OAuthStateManager
         */
        private readonly \Closure $stateManager,
        private readonly ActivityLogger $logger,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Starts connecting a new authorization. Returns the platform consent URL.
     *
     * @throws  AccountException
     */
    public function startAuthorization(string $providerKey, int $userId): string
    {
        $this->purgeStalePending();

        return $this->begin($providerKey, $userId, PendingAuthorization::PURPOSE_CONNECT, 0);
    }

    /**
     * Starts reauthorizing the connection an account belongs to. Returns the platform consent URL.
     *
     * @throws  AccountException
     */
    public function startReauthorization(int $accountId, int $userId): string
    {
        $account = $this->loadAccount($accountId);

        if ($account->status === self::STATUS_PENDING) {
            throw new AccountException('COM_SMANLAYTICS_ERROR_ACCOUNT_PENDING');
        }

        return $this->begin($account->provider, $userId, PendingAuthorization::PURPOSE_REAUTHORIZE, (int) $account->connection_id);
    }

    /**
     * Handles the platform's redirect back to the site.
     *
     * @throws  AccountException
     */
    public function completeAuthorization(string $state, string $code, string $error, int $userId): AuthorizationResult
    {
        try {
            $pending = $this->states()->consume($state, $userId);
        } catch (InvalidStateException $e) {
            $this->logger->warning('Rejected an OAuth callback: ' . $e->getMessage());

            throw new AccountException('COM_SMANLAYTICS_ERROR_OAUTH_STATE', [], $e);
        }

        $provider = $this->provider($pending->provider);

        if ($error !== '') {
            $this->logger->warning('The platform returned an authorization error.', ['error' => $error], 0, $provider->getKey());

            throw new AccountException('COM_SMANLAYTICS_ERROR_OAUTH_DENIED', [$provider->getName()]);
        }

        if ($code === '') {
            throw new AccountException('COM_SMANLAYTICS_ERROR_OAUTH_NO_CODE');
        }

        $app = $this->credentials($provider);

        try {
            $token     = $provider->exchangeCode($app, $code, $pending->codeVerifier);
            $identity  = $provider->getIdentity($app, $token);
            $discovered = $provider->discoverAccounts($app, $token);
        } catch (ApiException $e) {
            $this->logger->error('Authorization failed: ' . $e->getMessage(), ['category' => $e->category], 0, $provider->getKey());

            throw new AccountException('COM_SMANLAYTICS_ERROR_OAUTH_EXCHANGE', [$provider->getName()], $e);
        }

        if ($identity->externalUserId === '') {
            throw new AccountException('COM_SMANLAYTICS_ERROR_OAUTH_EXCHANGE', [$provider->getName()]);
        }

        foreach ($provider instanceof ProviderNoticesInterface ? $provider->takeNotices() : [] as $notice) {
            $this->logger->warning($notice, [], 0, $provider->getKey());
        }

        $reauthorize = $pending->purpose === PendingAuthorization::PURPOSE_REAUTHORIZE;

        if ($reauthorize) {
            $connection = $this->loadConnection($pending->connectionId);

            // The platform user must be the same as before; otherwise accounts could silently move to another login.
            if ($connection->provider !== $provider->getKey() || !hash_equals((string) $connection->external_user_id, $identity->externalUserId)) {
                $this->logger->warning('Reauthorization was completed with a different platform user and was rejected.', [], 0, $provider->getKey());

                throw new AccountException('COM_SMANLAYTICS_ERROR_REAUTH_IDENTITY_MISMATCH', [$provider->getName()]);
            }
        }

        $this->db->transactionStart();

        try {
            $connectionId = $this->upsertConnection($provider->getKey(), $identity, $token, $userId);
            $this->tokens->save($connectionId, 0, TokenStore::connectionContext($provider->getKey(), $identity->externalUserId), $token);

            $pendingCount   = 0;
            $updated        = 0;
            $oldConnections = [];

            foreach ($discovered as $descriptor) {
                $isNew = $this->upsertAccount($provider->getKey(), $connectionId, $descriptor, $userId, $oldConnections);

                // null: the account stays with another working authorization and is not touched.
                if ($isNew !== null) {
                    $isNew ? $pendingCount++ : $updated++;
                }
            }

            $this->db->transactionCommit();
        } catch (\Throwable $e) {
            $this->db->transactionRollback();

            throw $e;
        }

        // Accounts that moved from another authorization may have left it unused.
        foreach (array_keys($oldConnections) as $oldConnectionId) {
            if ($oldConnectionId !== $connectionId) {
                $this->removeConnectionIfUnused($oldConnectionId);
            }
        }

        $this->logger->info(
            $reauthorize ? 'Authorization renewed.' : 'Authorization completed.',
            ['accounts_found' => \count($discovered), 'new' => $pendingCount, 'updated' => $updated],
            0,
            $provider->getKey()
        );
        $this->audit->log(
            $reauthorize ? 'connection_reauthorized' : 'connection_authorized',
            'connection',
            $connectionId,
            $identity->name ?: $identity->externalUserId,
            ['platform' => $provider->getName()]
        );

        if (!$this->connectionHasAccounts($connectionId)) {
            // Nothing to analyse: do not keep the sign-in. The reason is read first, while the token works.
            $problem = $this->noAccounts($provider, $app, $token);
            $this->removeConnectionIfUnused($connectionId);

            throw $problem;
        }

        return new AuthorizationResult($connectionId, $provider->getKey(), $pendingCount, $updated, $reauthorize);
    }

    /**
     * Says why the sign-in offered no account, if the platform can tell.
     */
    private function noAccounts(ProviderInterface $provider, AppCredentials $app, TokenSet $token): AccountException
    {
        $problem = null;

        if ($provider instanceof DiscoveryDiagnosticsInterface) {
            try {
                $problem = $provider->explainNoAccounts($app, $token);
            } catch (ApiException) {
                // The general message is shown.
            }
        }

        if (!$problem || !$problem->details) {
            return new AccountException('COM_SMANLAYTICS_ERROR_NO_ACCOUNTS_FOUND', [$provider->getName()]);
        }

        $details = implode(', ', \array_slice($problem->details, 0, 10));
        $this->logger->warning('No account offered.', ['reason' => $problem->reason, 'details' => $details], 0, $provider->getKey());

        return new AccountException('COM_SMANLAYTICS_ERROR_NO_ACCOUNTS_' . $problem->reason, [$provider->getName(), $details]);
    }

    /**
     * Pending (not yet confirmed) accounts of a connection.
     *
     * @return  list<object>
     */
    public function getPendingAccounts(int $connectionId): array
    {
        $status = self::STATUS_PENDING;
        $query  = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'provider', 'external_id', 'account_type', 'name', 'handle', 'avatar_url']))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('connection_id') . ' = :conn')
            ->where($this->db->quoteName('status') . ' = :status')
            ->order($this->db->quoteName('name'))
            ->bind(':conn', $connectionId, ParameterType::INTEGER)
            ->bind(':status', $status);

        return $this->db->setQuery($query)->loadObjectList();
    }

    /**
     * Activates the selected pending accounts of a connection and discards the others.
     *
     * @param   list<int>  $selectedIds
     *
     * @return  int  Number of accounts activated.
     */
    public function confirmPending(int $connectionId, array $selectedIds): int
    {
        $pending   = $this->getPendingAccounts($connectionId);
        $activated = 0;
        $discard   = [];

        foreach ($pending as $account) {
            if (\in_array((int) $account->id, $selectedIds, true)) {
                $this->setAccountStatus((int) $account->id, self::STATUS_ACTIVE, '', '');
                $platform = ['platform' => $this->providerName($account->provider)];
                $this->audit->log('account_connected', 'account', (int) $account->id, $account->name, $platform);
                $activated++;
            } else {
                $discard[] = (int) $account->id;
            }
        }

        if ($discard) {
            $this->deleteAccounts($discard, false);
        }

        $this->removeConnectionIfUnused($connectionId);

        return $activated;
    }

    /**
     * Disconnects accounts and deletes their collected data. Authorizations no longer used by any
     * account are revoked at the platform where supported, and deleted.
     *
     * @param   list<int>  $accountIds
     *
     * @return  int  Number of accounts removed.
     */
    public function disconnect(array $accountIds): int
    {
        // Accounts another administrator has not chosen yet belong to that sign-in.
        return $this->deleteAccounts(array_filter($accountIds, fn (int $id): bool => $this->isConfirmed($id)), true);
    }

    /**
     * Tests that an account's access still works and records the result on the account.
     */
    public function testConnection(int $accountId): ConnectionStatus
    {
        $account = $this->loadAccount($accountId);

        // Pending accounts are activated only by choosing them after signing in.
        if ($account->status === self::STATUS_PENDING) {
            return new ConnectionStatus(false, Text::_('COM_SMANLAYTICS_ERROR_ACCOUNT_PENDING'));
        }

        try {
            [$provider, $app, $context] = $this->getAccountContext($accountId);
            $status = $provider->validateConnection($app, $context);
        } catch (AccountException $e) {
            return new ConnectionStatus(false, Text::sprintf($e->getMessage(), ...$e->args));
        } catch (ApiException $e) {
            $this->recordApiFailure($account, $e);

            return new ConnectionStatus(false, $e->getMessage());
        }

        if ($status->ok) {
            $this->setAccountStatus($accountId, self::STATUS_ACTIVE, '', '');
            $this->logger->info('Connection test succeeded.', [], $accountId, $account->provider);
        } else {
            $this->setAccountStatus($accountId, self::STATUS_ERROR, 'connection_test', $status->message);
            $this->logger->warning('Connection test failed: ' . $status->message, [], $accountId, $account->provider);
        }

        return $status;
    }

    /**
     * Everything a provider needs to call the API for an account, with a valid (refreshed if needed) token.
     *
     * @return  array{0: ProviderInterface, 1: AppCredentials, 2: AccountContext}
     *
     * @throws  AccountException  When the account cannot be used without reauthorization.
     * @throws  ApiException      When a needed token refresh fails temporarily and the token has expired.
     */
    public function getAccountContext(int $accountId, bool $forceRefresh = false): array
    {
        $account = $this->loadAccount($accountId);

        // Not confirmed yet by the administrator who signed in: nobody may use it.
        if ($account->status === self::STATUS_PENDING) {
            throw new AccountException('COM_SMANLAYTICS_ERROR_ACCOUNT_PENDING');
        }

        $connection = $this->loadConnection((int) $account->connection_id);
        $provider   = $this->provider($account->provider);
        $app        = $this->credentials($provider);
        $now        = time();

        $accountCtx    = TokenStore::accountContext($account->provider, $account->external_id);
        $connectionCtx = TokenStore::connectionContext($account->provider, $connection->external_user_id);

        try {
            $token   = $this->tokens->load((int) $connection->id, $accountId, $accountCtx);
            $ownerId = $accountId;
            $ctx     = $accountCtx;

            if ($token === null) {
                $token   = $this->tokens->load((int) $connection->id, 0, $connectionCtx);
                $ownerId = 0;
                $ctx     = $connectionCtx;
            }
        } catch (CryptoException $e) {
            $message = $e->getCode() === CryptoException::KEY_MISMATCH
                ? 'COM_SMANLAYTICS_ERROR_KEY_CHANGED'
                : 'COM_SMANLAYTICS_ERROR_TOKEN_UNREADABLE';
            $this->setAccountStatus($accountId, self::STATUS_REAUTH_REQUIRED, 'token_unreadable', $e->getMessage());
            $this->logger->error('Stored token cannot be decrypted: ' . $e->getMessage(), [], $accountId, $account->provider);

            throw new AccountException($message, [], $e);
        }

        if ($token === null) {
            $this->setAccountStatus($accountId, self::STATUS_REAUTH_REQUIRED, 'no_token', 'No stored token');

            throw new AccountException('COM_SMANLAYTICS_ERROR_REAUTH_REQUIRED', [$account->name]);
        }

        $capabilities = $provider->getCapabilities();

        // $forceRefresh: used by account validation to prove that refreshing works.
        if ($token->isExpired($now, $capabilities->refreshLeadSeconds) || ($forceRefresh && $capabilities->supportsRefresh)) {
            $usable      = !$token->isExpired($now);
            $refreshable = $capabilities->supportsRefresh
                && ($token->canRefresh($now) || ($capabilities->refreshesWithAccessToken && !$token->isExpired($now, 0)));

            if (!$refreshable) {
                // Inside the refresh window but not refreshable: keep using it until it actually expires.
                if ($usable) {
                    return $this->context($provider, $app, $account, $token);
                }

                $this->markConnectionReauthRequired((int) $connection->id, 'Access token expired and cannot be refreshed');

                throw new AccountException('COM_SMANLAYTICS_ERROR_REAUTH_REQUIRED', [$account->name]);
            }

            try {
                $token = $provider->refreshToken($app, $token);
            } catch (ApiException $e) {
                if ($e->category === ApiException::AUTH) {
                    // Another request may have refreshed at the same moment and used up the refresh token.
                    $stored = $this->tokens->load((int) $connection->id, $ownerId, $ctx);

                    if ($stored !== null && $stored->accessToken !== $token->accessToken && !$stored->isExpired(time())) {
                        return $this->context($provider, $app, $account, $stored);
                    }

                    $this->markConnectionReauthRequired((int) $connection->id, $e->getMessage());
                    $this->logger->warning('Token refresh rejected: ' . $e->getMessage(), [], $accountId, $account->provider);

                    throw new AccountException('COM_SMANLAYTICS_ERROR_REAUTH_REQUIRED', [$account->name], $e);
                }

                // A temporary failure while the token still works does not stop the caller.
                if ($usable) {
                    $this->logger->warning('Token refresh failed and will be retried: ' . $e->getMessage(), [], $accountId, $account->provider);

                    return $this->context($provider, $app, $account, $token);
                }

                throw $e;
            }

            $this->tokens->save((int) $connection->id, $ownerId, $ctx, $token);
            $this->logger->info('Access token refreshed.', [], $accountId, $account->provider);
        }

        return $this->context($provider, $app, $account, $token);
    }

    /**
     * Records an API failure seen while using an account outside this service (synchronisation):
     * an authorization failure marks every account of the connection "Reauthorisation required".
     */
    public function reportApiFailure(int $accountId, ApiException $e): void
    {
        $this->recordApiFailure($this->loadAccount($accountId), $e);
    }

    private function states(): OAuthStateManager
    {
        return ($this->stateManager)();
    }

    /**
     * @return  array{0: ProviderInterface, 1: AppCredentials, 2: AccountContext}
     */
    private function context(ProviderInterface $provider, AppCredentials $app, object $account, TokenSet $token): array
    {
        $params = json_decode((string) $account->params, true);

        return [
            $provider,
            $app,
            new AccountContext(
                (int) $account->id,
                $account->external_id,
                $account->account_type,
                $token,
                \is_array($params) ? $params : [],
                (string) ($account->timezone ?? 'UTC') ?: 'UTC'
            ),
        ];
    }

    private function begin(string $providerKey, int $userId, string $purpose, int $connectionId): string
    {
        $provider = $this->provider($providerKey);
        $app      = $this->credentials($provider);
        $pending  = $this->states()->begin($provider->getKey(), $userId, $purpose, $connectionId);

        try {
            return $provider->getAuthorizationUrl($app, $pending->state, OAuthStateManager::codeChallenge($pending->codeVerifier));
        } catch (ApiException $e) {
            throw new AccountException('COM_SMANLAYTICS_ERROR_PLATFORM_SETTINGS', [$provider->getName()], $e);
        }
    }

    private function provider(string $key): ProviderInterface
    {
        try {
            return $this->registry->get($key);
        } catch (\OutOfBoundsException $e) {
            throw new AccountException('COM_SMANLAYTICS_ERROR_PROVIDER_UNAVAILABLE', [$key], $e);
        }
    }

    private function providerName(string $key): string
    {
        return $this->registry->has($key) ? $this->registry->get($key)->getName() : $key;
    }

    private function credentials(ProviderInterface $provider): AppCredentials
    {
        try {
            $app = $this->platforms->getCredentials($provider->getKey(), $provider->getCapabilities()->staticRedirectUri);
        } catch (CryptoException $e) {
            $this->logger->error('The client secret cannot be decrypted: ' . $e->getMessage(), [], 0, $provider->getKey());

            throw new AccountException('COM_SMANLAYTICS_ERROR_CREDENTIALS_UNREADABLE', [$provider->getName()], $e);
        }

        if ($app === null) {
            throw new AccountException('COM_SMANLAYTICS_ERROR_PLATFORM_NOT_CONFIGURED', [$provider->getName()]);
        }

        return $app;
    }

    /**
     * True for an account that exists and was chosen after the sign-in (not merely offered).
     */
    public function isConfirmed(int $accountId): bool
    {
        try {
            return $this->loadAccount($accountId)->status !== self::STATUS_PENDING;
        } catch (AccountException) {
            return false;
        }
    }

    private function loadAccount(int $accountId): object
    {
        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $accountId, ParameterType::INTEGER);
        $row = $this->db->setQuery($query)->loadObject();

        if (!$row) {
            throw new AccountException('COM_SMANLAYTICS_ERROR_ACCOUNT_NOT_FOUND');
        }

        return $row;
    }

    private function loadConnection(int $connectionId): object
    {
        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName('#__smanlaytics_connections'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $connectionId, ParameterType::INTEGER);
        $row = $this->db->setQuery($query)->loadObject();

        if (!$row) {
            throw new AccountException('COM_SMANLAYTICS_ERROR_CONNECTION_NOT_FOUND');
        }

        return $row;
    }

    private function upsertConnection(string $provider, ProviderIdentity $identity, TokenSet $token, int $userId): int
    {
        $now    = Factory::getDate()->toSql();
        $scopes = mb_substr(implode(' ', $token->scopes), 0, 2048);
        $name   = mb_substr($identity->name, 0, 255);
        $status = self::STATUS_ACTIVE;
        $extId  = $identity->externalUserId;

        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_connections'))
            ->where($this->db->quoteName('provider') . ' = :provider')
            ->where($this->db->quoteName('external_user_id') . ' = :ext')
            ->bind(':provider', $provider)
            ->bind(':ext', $extId);
        $id = (int) $this->db->setQuery($query)->loadResult();

        if ($id > 0) {
            $query = $this->db->createQuery()
                ->update($this->db->quoteName('#__smanlaytics_connections'))
                ->set($this->db->quoteName('name') . ' = :name')
                ->set($this->db->quoteName('scopes') . ' = :scopes')
                ->set($this->db->quoteName('status') . ' = :status')
                ->set($this->db->quoteName('modified') . ' = :modified')
                ->set($this->db->quoteName('modified_by') . ' = :user')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':name', $name)
                ->bind(':scopes', $scopes)
                ->bind(':status', $status)
                ->bind(':modified', $now)
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':id', $id, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();

            return $id;
        }

        $row = (object) [
            'provider'         => $provider,
            'external_user_id' => $extId,
            'name'             => $name,
            'scopes'           => $scopes,
            'status'           => $status,
            'created'          => $now,
            'created_by'       => $userId,
            'modified'         => $now,
            'modified_by'      => $userId,
        ];
        $this->db->insertObject('#__smanlaytics_connections', $row, 'id');

        return (int) $row->id;
    }

    /**
     * @param   array<int, true>  $oldConnections  Receives the previous connection id of moved accounts.
     *
     * @return  bool  True if a new (pending) account was created, false if an existing one was updated.
     */
    private function upsertAccount(string $provider, int $connectionId, AccountDescriptor $descriptor, int $userId, array &$oldConnections): ?bool
    {
        $now   = Factory::getDate()->toSql();
        $extId = $descriptor->externalId;

        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'status', 'connection_id', 'params']))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('provider') . ' = :provider')
            ->where($this->db->quoteName('external_id') . ' = :ext')
            ->bind(':provider', $provider)
            ->bind(':ext', $extId);
        $existing = $this->db->setQuery($query)->loadObject();

        $fields = [
            'connection_id' => $connectionId,
            'account_type'  => mb_substr($descriptor->accountType, 0, 50),
            'name'          => mb_substr($descriptor->name, 0, 255),
            'handle'        => mb_substr($descriptor->handle, 0, 255),
            'avatar_url'    => str_starts_with($descriptor->avatarUrl, 'https://') ? mb_substr($descriptor->avatarUrl, 0, 1024) : '',
            'currency'      => preg_match('/^[A-Z]{3}$/', $descriptor->currency) ? $descriptor->currency : '',
            'network'       => mb_substr($descriptor->network !== '' ? $descriptor->network : $provider, 0, 50),
            'modified'      => $now,
            'modified_by'   => $userId,
        ];

        // An account of another, working authorization stays there: connecting must not take over (and
        // possibly revoke) another administrator's authorization. A broken one (reauthorisation required)
        // is replaced, so an account can be recovered with a different login.
        if ($existing && (int) $existing->connection_id !== $connectionId && !$this->connectionIsBroken((int) $existing->connection_id)) {
            return null;
        }

        if ($descriptor->params || $existing) {
            $stored           = $existing ? json_decode((string) $existing->params, true) : [];
            $merged           = array_merge(\is_array($stored) ? $stored : [], $descriptor->params);
            $fields['params'] = json_encode($merged, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
        }

        if ($existing) {
            $oldConnections[(int) $existing->connection_id] = true;
            $row = (object) ($fields + ['id' => (int) $existing->id]);

            if ($existing->status !== self::STATUS_PENDING) {
                $row->status             = self::STATUS_ACTIVE;
                $row->last_error_code    = '';
                $row->last_error_message = '';
            }

            $this->db->updateObject('#__smanlaytics_accounts', $row, 'id');
            $accountId = (int) $existing->id;
            $isNew     = $existing->status === self::STATUS_PENDING;
        } else {
            $row = (object) ($fields + [
                'provider'   => $provider,
                'external_id' => $extId,
                'status'     => self::STATUS_PENDING,
                'state'      => 1,
                'timezone'   => $descriptor->timezone ?: 'UTC',
                'created'    => $now,
                'created_by' => $userId,
            ]);
            $this->db->insertObject('#__smanlaytics_accounts', $row, 'id');
            $accountId = (int) $row->id;
            $isNew     = true;
        }

        // Each connection change moves the account's tokens with it: drop tokens stored under any previous connection.
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__smanlaytics_tokens'))
            ->where($this->db->quoteName('account_id') . ' = :acct')
            ->bind(':acct', $accountId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();

        if ($descriptor->token !== null) {
            $this->tokens->save($connectionId, $accountId, TokenStore::accountContext($provider, $extId), $descriptor->token);
        }

        return $isNew;
    }

    private function connectionIsBroken(int $connectionId): bool
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('status'))
            ->from($this->db->quoteName('#__smanlaytics_connections'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $connectionId, ParameterType::INTEGER);
        $status = $this->db->setQuery($query)->loadResult();

        // A missing connection (deleted) counts as broken.
        return $status === null || $status === false || $status === self::STATUS_REAUTH_REQUIRED;
    }

    private function setAccountStatus(int $accountId, string $status, string $errorCode, string $errorMessage): void
    {
        $row = (object) [
            'id'                 => $accountId,
            'status'             => $status,
            'last_error_code'    => mb_substr($errorCode, 0, 50),
            'last_error_message' => (new LogSanitizer())->sanitizeText($errorMessage, 1024),
        ];
        $this->db->updateObject('#__smanlaytics_accounts', $row, 'id');
    }

    private function markConnectionReauthRequired(int $connectionId, string $reason): void
    {
        $status  = self::STATUS_REAUTH_REQUIRED;
        $code    = 'reauth_required';
        $message = (new LogSanitizer())->sanitizeText($reason, 1024);
        $pending = self::STATUS_PENDING;

        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__smanlaytics_accounts'))
            ->set($this->db->quoteName('status') . ' = :status')
            ->set($this->db->quoteName('last_error_code') . ' = :code')
            ->set($this->db->quoteName('last_error_message') . ' = :message')
            ->where($this->db->quoteName('connection_id') . ' = :conn')
            ->where($this->db->quoteName('status') . ' <> :pending')
            ->bind(':status', $status)
            ->bind(':code', $code)
            ->bind(':message', $message)
            ->bind(':conn', $connectionId, ParameterType::INTEGER)
            ->bind(':pending', $pending);
        $this->db->setQuery($query)->execute();

        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__smanlaytics_connections'))
            ->set($this->db->quoteName('status') . ' = :status')
            ->where($this->db->quoteName('id') . ' = :conn')
            ->bind(':status', $status)
            ->bind(':conn', $connectionId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    private function recordApiFailure(object $account, ApiException $e): void
    {
        if ($e->category === ApiException::AUTH) {
            $this->markConnectionReauthRequired((int) $account->connection_id, $e->getMessage());
        } else {
            $status = $e->category === ApiException::PERMISSION ? self::STATUS_ERROR : $account->status;
            $this->setAccountStatus((int) $account->id, $status, $e->category, $e->getMessage());
        }

        $this->logger->error(
            'API call failed: ' . $e->getMessage(),
            ['category' => $e->category, 'http_status' => $e->httpStatus],
            (int) $account->id,
            $account->provider
        );
    }

    /**
     * @param   list<int>  $accountIds
     */
    private function deleteAccounts(array $accountIds, bool $audit): int
    {
        $accountIds = array_values(array_unique(array_filter(array_map('intval', $accountIds))));

        if (!$accountIds) {
            return 0;
        }

        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'connection_id', 'provider', 'name']))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->whereIn($this->db->quoteName('id'), $accountIds);
        $accounts = $this->db->setQuery($query)->loadObjectList();

        $this->db->transactionStart();

        try {
            foreach ($accounts as $account) {
                // Waits for a synchronisation that is writing this account's figures and stops it afterwards.
                AccountLock::acquire($this->db, (int) $account->id);
                $this->deleteAccountData((int) $account->id);
            }

            $this->db->transactionCommit();
        } catch (\Throwable $e) {
            $this->db->transactionRollback();

            throw $e;
        }

        $connections = [];

        foreach ($accounts as $account) {
            $connections[(int) $account->connection_id] = true;

            if ($audit) {
                $platform = ['platform' => $this->providerName($account->provider)];
                $this->audit->log('account_disconnected', 'account', (int) $account->id, $account->name, $platform);
                $this->logger->info('Account disconnected and its data deleted.', [], 0, $account->provider);
            }
        }

        foreach (array_keys($connections) as $connectionId) {
            $this->removeConnectionIfUnused($connectionId);
        }

        return \count($accounts);
    }

    private function deleteAccountData(int $accountId): void
    {
        $db = $this->db;

        $query = $db->createQuery()
            ->delete($db->quoteName('#__smanlaytics_post_metrics'))
            ->where(
                $db->quoteName('post_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__smanlaytics_posts')
                . ' WHERE ' . $db->quoteName('account_id') . ' = :acct)'
            )
            ->bind(':acct', $accountId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        foreach (['posts', 'metrics_daily', 'audience', 'sync_jobs', 'tokens'] as $table) {
            $query = $db->createQuery()
                ->delete($db->quoteName('#__smanlaytics_' . $table))
                ->where($db->quoteName('account_id') . ' = :acct')
                ->bind(':acct', $accountId, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }

        $query = $db->createQuery()
            ->delete($db->quoteName('#__smanlaytics_accounts'))
            ->where($db->quoteName('id') . ' = :acct')
            ->bind(':acct', $accountId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * Revokes (where supported) and deletes an authorization that no account uses any more.
     */
    private function connectionHasAccounts(int $connectionId): bool
    {
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('connection_id') . ' = :conn')
            ->bind(':conn', $connectionId, ParameterType::INTEGER);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }

    private function removeConnectionIfUnused(int $connectionId): void
    {
        if ($this->connectionHasAccounts($connectionId)) {
            return;
        }

        try {
            $connection = $this->loadConnection($connectionId);
        } catch (AccountException) {
            $this->tokens->deleteConnection($connectionId);

            return;
        }

        try {
            if ($this->registry->has($connection->provider)) {
                $provider = $this->registry->get($connection->provider);
                $context  = TokenStore::connectionContext($connection->provider, $connection->external_user_id);
                $token    = $this->tokens->load($connectionId, 0, $context);

                if ($token !== null && $provider->getCapabilities()->supportsRevoke) {
                    $provider->revokeToken($this->credentials($provider), $token);
                    $this->logger->info('Authorization revoked at the platform.', [], 0, $connection->provider);
                }
            }
        } catch (\Throwable $e) {
            // Revocation is best effort: the local tokens are deleted regardless.
            $this->logger->warning('The authorization could not be revoked at the platform: ' . $e->getMessage(), [], 0, $connection->provider);
        }

        $this->tokens->deleteConnection($connectionId);

        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__smanlaytics_connections'))
            ->where($this->db->quoteName('id') . ' = :conn')
            ->bind(':conn', $connectionId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Removes account selections that were never confirmed.
     */
    public function purgeStalePending(): void
    {
        $status = self::STATUS_PENDING;
        $before = Factory::getDate('-' . self::PENDING_TTL . ' seconds')->toSql();

        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('status') . ' = :status')
            ->where($this->db->quoteName('created') . ' < :before')
            ->bind(':status', $status)
            ->bind(':before', $before);
        $ids = array_map('intval', $this->db->setQuery($query)->loadColumn());

        if ($ids) {
            $this->deleteAccounts($ids, false);
        }
    }
}
