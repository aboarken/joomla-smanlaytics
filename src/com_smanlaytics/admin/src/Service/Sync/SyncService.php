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
use Joomla\Registry\Registry;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderRegistry;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\ActivityLogger;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Queues and runs synchronisation jobs.
 *
 * One job collects everything for one account: the current values (snapshot), daily metrics for the
 * days not yet stored plus a few trailing days that platforms still revise, new posts, lifetime
 * metrics of recent posts, and the audience breakdown. Each part is stored as soon as it is fetched,
 * so a failure later in the job keeps what was already collected.
 *
 * Failures: a rate limit pauses every job of that platform until the platform's reset time; a
 * temporary failure is retried with growing delays up to the configured number of attempts; an
 * authorization failure marks the account "Reauthorisation required"; a permanent failure of one part
 * (for example a metric the app lacks permission for) is logged and the other parts continue.
 *
 * @since  0.9.0
 */
final class SyncService
{
    public const STATUS_QUEUED  = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE    = 'done';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_FAILED  = 'failed';

    public const JOB_FULL = 'full';

    public const TRIGGER_SCHEDULED = 'scheduled';
    public const TRIGGER_MANUAL    = 'manual';

    /**
     * A job still marked running after this many seconds is treated as abandoned (PHP was stopped).
     */
    private const STALE_SECONDS = 1800;

    /**
     * Pause after a rate limit without a reset time.
     */
    private const DEFAULT_PAUSE_SECONDS = 900;

    /**
     * Pages of posts read per job; newer posts come first.
     */
    private const MAX_POST_PAGES = 5;

    /**
     * Recent posts whose metrics are refreshed per job, and posts per request.
     */
    private const MAX_METRIC_POSTS = 500;
    private const METRIC_CHUNK     = 100;

    /**
     * Days of audience data requested.
     */
    private const AUDIENCE_DAYS = 30;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly AccountService $accounts,
        private readonly MetricStore $store,
        private readonly RateLimitStore $limits,
        private readonly ActivityLogger $logger,
        private readonly ProviderRegistry $registry,
        private readonly Registry $params,
        private readonly ?\Closure $dataChanged = null
    ) {
    }

    /**
     * Queues a job for every active account whose synchronisation interval has passed.
     *
     * @return  int  Jobs queued
     */
    public function queueDue(?\DateTimeImmutable $now = null): int
    {
        $now      = $now ?? $this->now();
        $active   = AccountService::STATUS_ACTIVE;
        $error    = AccountService::STATUS_ERROR;
        $query    = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'sync_interval_minutes', 'last_sync_at']))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('state') . ' = 1')
            ->whereIn($this->db->quoteName('status'), [$active, $error], ParameterType::STRING);

        $due = [];

        foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
            $interval = max(15, (int) $row->sync_interval_minutes);

            if ($row->last_sync_at === null || $this->utc((string) $row->last_sync_at)->modify('+' . $interval . ' minutes') <= $now) {
                $due[] = (int) $row->id;
            }
        }

        return $this->queueAccounts($due, self::TRIGGER_SCHEDULED, 0, $now);
    }

    /**
     * Queues one job per account unless the account already has one waiting or running.
     *
     * @param   list<int>  $accountIds
     *
     * @return  int  Jobs queued
     */
    public function queueAccounts(array $accountIds, string $trigger, int $userId, ?\DateTimeImmutable $now = null): int
    {
        $now    = $now ?? $this->now();
        $queued = 0;

        foreach (array_values(array_unique(array_map('intval', $accountIds))) as $accountId) {
            if ($accountId <= 0 || $this->hasOpenJob($accountId)) {
                continue;
            }

            $row = (object) [
                'account_id'  => $accountId,
                'job_type'    => self::JOB_FULL,
                'status'      => self::STATUS_QUEUED,
                'trigger_src' => $trigger,
                'next_run_at' => $this->sql($now),
                'created_by'  => $userId,
                'created'     => $this->sql($now),
                'cursor_data' => '',
            ];
            $this->db->insertObject('#__smanlaytics_sync_jobs', $row, 'id');
            $queued++;
        }

        return $queued;
    }

    /**
     * Runs queued jobs that are due, until none are left or the time budget is used up. A job is
     * never interrupted: the budget is checked before each job starts.
     *
     * @param   list<int>|null  $accountIds  Only jobs of these accounts (manual synchronisation).
     *
     * @return  array{processed: int, failed: int, remaining: int}
     */
    public function runQueue(int $timeBudgetSeconds, ?array $accountIds = null): array
    {
        $started = microtime(true);
        $worker  = substr(bin2hex(random_bytes(8)) . '@' . (gethostname() ?: 'host'), 0, 64);
        $result  = ['processed' => 0, 'failed' => 0, 'remaining' => 0];

        $this->recoverStale();

        while (microtime(true) - $started < $timeBudgetSeconds) {
            $job = $this->claimNext($worker, $accountIds);

            if ($job === null) {
                break;
            }

            $status = $this->runJob($job);
            $result['processed']++;

            if ($status === self::STATUS_FAILED) {
                $result['failed']++;
            }
        }

        $result['remaining'] = $this->countDue($accountIds);

        if ($result['processed'] > 0 && $this->dataChanged !== null) {
            ($this->dataChanged)();
        }

        return $result;
    }

    /**
     * Refreshes tokens that are about to expire, once per authorization. Returns the number of
     * authorizations that could not be refreshed.
     */
    public function refreshExpiringTokens(): int
    {
        $active = AccountService::STATUS_ACTIVE;
        $error  = AccountService::STATUS_ERROR;
        $query  = $this->db->createQuery()
            ->select('MIN(' . $this->db->quoteName('id') . ') AS ' . $this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->whereIn($this->db->quoteName('status'), [$active, $error], ParameterType::STRING)
            ->group($this->db->quoteName('connection_id'));

        $failed = 0;

        foreach ($this->db->setQuery($query)->loadColumn() as $accountId) {
            try {
                // Loading the context refreshes the token when it is inside its refresh window.
                $this->accounts->getAccountContext((int) $accountId);
            } catch (AccountException | ApiException $e) {
                $failed++;
            }
        }

        return $failed;
    }

    /**
     * Deletes finished jobs, old log entries and old post captures, per the retention options.
     *
     * Figures older than a platform's terms allow (Capabilities::$maxStorageDays) are deleted as well.
     *
     * @return  array{jobs: int, logs: int, captures: int}
     */
    public function purge(?\DateTimeImmutable $now = null): array
    {
        $now       = $now ?? $this->now();
        $logDays   = max(1, (int) $this->params->get('log_retention_days', 90));
        $postDays  = max(30, (int) $this->params->get('post_snapshot_retention_days', 365));
        $before    = $this->sql($now->modify('-' . $logDays . ' days'));
        $open      = [self::STATUS_QUEUED, self::STATUS_RUNNING];

        $jobs = $this->db->createQuery()
            ->delete($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($this->db->quoteName('created') . ' < :before')
            ->whereNotIn($this->db->quoteName('status'), $open, ParameterType::STRING)
            ->bind(':before', $before);
        $this->db->setQuery($jobs)->execute();
        $jobCount = (int) $this->db->getAffectedRows();

        $logs = $this->db->createQuery()
            ->delete($this->db->quoteName('#__smanlaytics_logs'))
            ->where($this->db->quoteName('created') . ' < :before')
            ->bind(':before', $before);
        $this->db->setQuery($logs)->execute();
        $logCount = (int) $this->db->getAffectedRows();

        foreach ($this->registry->all() as $key => $provider) {
            $maxDays = $provider->getCapabilities()->maxStorageDays;

            if ($maxDays > 0) {
                $this->store->purgeProviderData((string) $key, $now->modify('-' . $maxDays . ' days'));
            }
        }

        return [
            'jobs'     => $jobCount,
            'logs'     => $logCount,
            'captures' => $this->store->purgePostCaptures($now->modify('-' . $postDays . ' days')),
        ];
    }

    /**
     * Runs one claimed job and returns its final status.
     */
    private function runJob(object $job): string
    {
        $jobId     = (int) $job->id;
        $accountId = (int) $job->account_id;
        $now       = $this->now();
        $account   = $this->loadAccount($accountId);

        $usable = $account !== null && (int) $account->state === 1
            && \in_array($account->status, [AccountService::STATUS_ACTIVE, AccountService::STATUS_ERROR], true);

        if (!$usable) {
            return $this->finish($jobId, self::STATUS_FAILED, 0, 'account_unavailable', 'The account is disabled, removed or needs reauthorisation.');
        }

        $paused = $this->limits->pausedUntil((string) $account->provider, $now);

        if ($paused !== null) {
            $this->requeue($jobId, $paused, false);

            return self::STATUS_QUEUED;
        }

        try {
            [$provider, $app, $context] = $this->accounts->getAccountContext($accountId);
        } catch (AccountException $e) {
            $this->markAccount($accountId, $now, false, 'reauth_required', $e->getMessage());

            return $this->finish($jobId, self::STATUS_FAILED, 0, 'reauth_required', $e->getMessage());
        } catch (ApiException $e) {
            return $this->handleApiFailure($job, $account, $e, 0, $now);
        }

        if (!$provider instanceof AnalyticsProviderInterface) {
            $this->markAccount($accountId, $now, true);

            return $this->finish($jobId, self::STATUS_DONE, 0, '', '');
        }

        $items    = 0;
        $warnings = [];
        $steps    = $this->steps($provider, $app, $context, $accountId, $now, (string) $job->created);

        foreach ($steps as $name => $step) {
            try {
                $items += $step();
            } catch (ApiException $e) {
                if (\in_array($e->category, [ApiException::PERMISSION, ApiException::PERMANENT], true)) {
                    $warnings[] = $name . ': ' . $e->getMessage();
                    $this->logger->log('warning', 'Synchronisation step "' . $name . '" failed: ' . $e->getMessage(), [
                        'category'    => $e->category,
                        'http_status' => $e->httpStatus,
                        'code'        => $e->providerErrorCode,
                    ], $accountId, (string) $account->provider, $jobId);

                    continue;
                }

                return $this->handleApiFailure($job, $account, $e, $items, $now);
            }
        }

        $status = $warnings ? self::STATUS_PARTIAL : self::STATUS_DONE;
        $this->markAccount($accountId, $now, true, $warnings ? 'partial' : '', $warnings ? implode('; ', $warnings) : '');
        $this->logger->log(
            $warnings ? 'warning' : 'info',
            $warnings ? 'Synchronisation finished with errors.' : 'Synchronisation finished.',
            ['items' => $items],
            $accountId,
            (string) $account->provider,
            $jobId
        );

        return $this->finish($jobId, $status, $items, $warnings ? 'partial' : '', implode('; ', $warnings));
    }

    /**
     * The parts of a job, in order. Each returns the number of values or rows stored.
     *
     * @return  array<string, callable(): int>
     */
    private function steps(
        AnalyticsProviderInterface $provider,
        AppCredentials $app,
        AccountContext $context,
        int $accountId,
        \DateTimeImmutable $now,
        string $jobCreated
    ): array {
        $timezone = $this->reportingTimezone($provider, $context);
        $today    = $now->setTimezone($timezone)->setTime(0, 0);
        $range    = $this->metricRange($provider, $accountId, $today);
        $stepDays = $provider instanceof ProviderInterface ? $provider->getCapabilities()->maxRangeDays : 0;

        $audienceRange = new DateRange($today->modify('-' . self::AUDIENCE_DAYS . ' days'), $today->modify('-1 day'));

        return [
            'snapshot'     => fn (): int => $this->store->saveDailyMetrics($accountId, $provider->fetchAccountSnapshot($app, $context), $now),
            'metrics'      => fn (): int => $range === null
                ? 0
                : $this->syncDailyMetrics($provider, $app, $context, $accountId, $range, $stepDays, $now, $jobCreated),
            'posts'        => fn (): int => $this->syncPosts($provider, $app, $context, $accountId),
            'post_metrics' => fn (): int => $this->syncPostMetrics(
                $provider,
                $app,
                $context,
                $accountId,
                $today,
                $stepDays > 0 ? $jobCreated : null
            ),
            'audience'     => fn (): int => $this->store->saveAudience(
                $accountId,
                $provider->fetchAudience($app, $context, $audienceRange),
                $today->format('Y-m-d')
            ),
        ];
    }

    /**
     * Days to request: from the day after the last stored day (minus the trailing days platforms
     * still revise) up to the last complete day the platform reports. The first run goes back the
     * configured number of days.
     */
    private function metricRange(AnalyticsProviderInterface $provider, int $accountId, \DateTimeImmutable $today): ?DateRange
    {
        $backfill = max(1, (int) $this->params->get('initial_backfill_days', 90));
        // Ad platforms revise conversions for weeks; their provider asks for a longer window.
        $revised  = $provider instanceof ProviderInterface ? $provider->getCapabilities()->refetchDays : 0;
        $trailing = max(0, (int) $this->params->get('sync_trailing_days', 3), $revised);
        $end      = $today->modify('-' . (1 + max(0, $provider->getDataLatencyDays())) . ' days');
        $earliest = $today->modify('-' . $backfill . ' days');
        $last     = $this->store->lastMetricDate($accountId);

        if ($last === null) {
            $start = $earliest;
        } else {
            $next  = new \DateTimeImmutable($last, $today->getTimezone());
            $start = min($next->modify('+1 day'), $end->modify('-' . max(0, $trailing - 1) . ' days'));
            $start = max($start, $earliest);
        }

        return $start <= $end ? new DateRange($start, $end) : null;
    }

    /**
     * Stores daily figures, in steps of $stepDays if the platform needs many requests. A job that was
     * interrupted (rate limit, crash) skips the days it has already stored.
     */
    private function syncDailyMetrics(
        AnalyticsProviderInterface $provider,
        AppCredentials $app,
        AccountContext $context,
        int $accountId,
        DateRange $range,
        int $stepDays,
        \DateTimeImmutable $now,
        string $jobCreated
    ): int {
        if ($stepDays < 1) {
            return $this->store->saveDailyMetrics($accountId, $provider->fetchAccountMetrics($app, $context, $range), $now);
        }

        $start = $range->start;
        $done  = $this->store->lastMetricDate($accountId, $jobCreated);
        $saved = 0;

        if ($done !== null) {
            $start = max($start, (new \DateTimeImmutable($done, $start->getTimezone()))->modify('+1 day'));
        }

        while ($start <= $range->end) {
            $end    = min($start->modify('+' . ($stepDays - 1) . ' days'), $range->end);
            $saved += $this->store->saveDailyMetrics($accountId, $provider->fetchAccountMetrics($app, $context, new DateRange($start, $end)), $now);
            $start  = $end->modify('+1 day');
        }

        return $saved;
    }

    private function syncPosts(AnalyticsProviderInterface $provider, AppCredentials $app, AccountContext $context, int $accountId): int
    {
        $cursor = null;
        $stored = 0;

        for ($page = 0; $page < self::MAX_POST_PAGES; $page++) {
            $result = $provider->fetchPosts($app, $context, $cursor);
            $saved  = $this->store->savePosts($accountId, $result->items);
            $stored += $saved['inserted'] + $saved['known'];

            // Newest posts come first: a page with nothing new means older pages are already stored.
            if ($result->nextCursor === null || ($saved['inserted'] === 0 && $page > 0)) {
                break;
            }

            $cursor = $result->nextCursor;
        }

        return $stored;
    }

    private function syncPostMetrics(
        AnalyticsProviderInterface $provider,
        AppCredentials $app,
        AccountContext $context,
        int $accountId,
        \DateTimeImmutable $today,
        ?string $notSince = null
    ): int {
        $days  = max(1, (int) $this->params->get('initial_backfill_days', 90));
        $posts = $this->store->postsPublishedSince($accountId, $today->modify('-' . $days . ' days'), self::MAX_METRIC_POSTS, $notSince);
        $saved = 0;

        foreach (array_chunk(array_keys($posts), self::METRIC_CHUNK) as $chunk) {
            $chunk  = array_map('strval', $chunk);
            $saved += $this->store->savePostMetrics($provider->fetchPostMetrics($app, $context, $chunk), $posts, $today->format('Y-m-d'));
        }

        return $saved;
    }

    private function handleApiFailure(object $job, object $account, ApiException $e, int $items, \DateTimeImmutable $now): string
    {
        $jobId     = (int) $job->id;
        $accountId = (int) $account->id;
        $provider  = (string) $account->provider;
        $context   = ['category' => $e->category, 'http_status' => $e->httpStatus, 'code' => $e->providerErrorCode];

        if ($e->category === ApiException::QUOTA) {
            $until = $now->modify('+' . max(60, $e->retryAfterSeconds ?? self::DEFAULT_PAUSE_SECONDS) . ' seconds');
            $this->limits->pause($provider, $until, $now);
            $this->requeue($jobId, $until, false, $items);
            $message = 'Rate limit reached; synchronisation paused until ' . $this->sql($until) . ' UTC.';
            $this->logger->log('warning', $message, $context, $accountId, $provider, $jobId);

            return self::STATUS_QUEUED;
        }

        if ($e->category === ApiException::TEMPORARY) {
            $attempts = (int) $job->attempts + 1;
            $max      = max(1, (int) $this->params->get('max_attempts', 5));

            if ($attempts < $max) {
                // 5, 15, 45, 135 … minutes
                $delay = 300 * (3 ** ($attempts - 1));
                $this->requeue($jobId, $now->modify('+' . min($delay, 86400) . ' seconds'), true, $items);
                $message = 'Temporary failure; retry ' . $attempts . ' of ' . ($max - 1) . ' scheduled: ' . $e->getMessage();
                $this->logger->log('warning', $message, $context, $accountId, $provider, $jobId);

                return self::STATUS_QUEUED;
            }
        }

        // Authorization failures mark the connection's accounts "Reauthorisation required".
        $this->accounts->reportApiFailure($accountId, $e);
        $this->markAccount($accountId, $now, false, $e->category, $e->getMessage());
        $this->logger->log('error', 'Synchronisation failed: ' . $e->getMessage(), $context, $accountId, $provider, $jobId);

        return $this->finish($jobId, self::STATUS_FAILED, $items, $e->category, $e->getMessage());
    }

    private function reportingTimezone(AnalyticsProviderInterface $provider, AccountContext $context): \DateTimeZone
    {
        $name = $provider->getReportingTimezone();

        // Platforms that report each account in its own time zone (ad accounts) say "UTC" here.
        if ($name === 'UTC' && $context->timezone !== 'UTC') {
            $name = $context->timezone;
        }

        try {
            return new \DateTimeZone($name);
        } catch (\Exception) {
            return new \DateTimeZone('UTC');
        }
    }

    /**
     * Atomically takes the next due job: the conditional update succeeds for one worker only.
     *
     * @param   list<int>|null  $accountIds
     */
    private function claimNext(string $worker, ?array $accountIds): ?object
    {
        for ($try = 0; $try < 5; $try++) {
            $query = $this->dueQuery($accountIds)
                ->select('*')
                ->order($this->db->quoteName('next_run_at') . ' ASC, ' . $this->db->quoteName('id') . ' ASC')
                ->setLimit(1);
            $job = $this->db->setQuery($query)->loadObject();

            if (!$job) {
                return null;
            }

            $id      = (int) $job->id;
            $running = self::STATUS_RUNNING;
            $queued  = self::STATUS_QUEUED;
            $now     = $this->sql($this->now());
            $update  = $this->db->createQuery()
                ->update($this->db->quoteName('#__smanlaytics_sync_jobs'))
                ->set($this->db->quoteName('status') . ' = :running')
                ->set($this->db->quoteName('claimed_by') . ' = :worker')
                ->set($this->db->quoteName('started_at') . ' = :now')
                ->where($this->db->quoteName('id') . ' = :id')
                ->where($this->db->quoteName('status') . ' = :queued')
                ->bind(':running', $running)
                ->bind(':worker', $worker)
                ->bind(':now', $now)
                ->bind(':id', $id, ParameterType::INTEGER)
                ->bind(':queued', $queued);
            $this->db->setQuery($update)->execute();

            if ((int) $this->db->getAffectedRows() === 1) {
                return $job;
            }
        }

        return null;
    }

    /**
     * @param   list<int>|null  $accountIds
     */
    private function dueQuery(?array $accountIds): \Joomla\Database\QueryInterface
    {
        $queued = self::STATUS_QUEUED;
        $now    = $this->sql($this->now());
        $query  = $this->db->createQuery()
            ->from($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($this->db->quoteName('status') . ' = :queued')
            ->where($this->db->quoteName('next_run_at') . ' <= :now')
            ->bind(':queued', $queued)
            ->bind(':now', $now);

        if ($accountIds !== null) {
            $query->whereIn($this->db->quoteName('account_id'), $accountIds ?: [0]);
        }

        return $query;
    }

    /**
     * @param   list<int>|null  $accountIds
     */
    private function countDue(?array $accountIds): int
    {
        return (int) $this->db->setQuery($this->dueQuery($accountIds)->select('COUNT(*)'))->loadResult();
    }

    private function recoverStale(): void
    {
        $running = self::STATUS_RUNNING;
        $queued  = self::STATUS_QUEUED;
        $before  = $this->sql($this->now()->modify('-' . self::STALE_SECONDS . ' seconds'));
        $now     = $this->sql($this->now());
        $last    = max(1, (int) $this->params->get('max_attempts', 5)) - 1;

        // A job that keeps crashing must not start again for ever.
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'account_id']))
            ->from($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($this->db->quoteName('status') . ' = :running')
            ->where($this->db->quoteName('started_at') . ' < :before')
            ->where($this->db->quoteName('attempts') . ' >= :last')
            ->bind(':running', $running)
            ->bind(':before', $before)
            ->bind(':last', $last, ParameterType::INTEGER);

        foreach ($this->db->setQuery($query)->loadObjectList() as $job) {
            $message = 'The synchronisation stopped unexpectedly several times. See the PHP error log of the server.';
            $this->finish((int) $job->id, self::STATUS_FAILED, 0, 'interrupted', $message);
            $this->markAccount((int) $job->account_id, $this->now(), false, 'interrupted', $message);
            $this->logger->log('error', $message, [], (int) $job->account_id, '', (int) $job->id);
        }

        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->set($this->db->quoteName('status') . ' = :queued')
            ->set($this->db->quoteName('attempts') . ' = ' . $this->db->quoteName('attempts') . ' + 1')
            ->set($this->db->quoteName('next_run_at') . ' = :now')
            ->where($this->db->quoteName('status') . ' = :running')
            ->where($this->db->quoteName('started_at') . ' < :before')
            ->bind(':queued', $queued)
            ->bind(':now', $now)
            ->bind(':running', $running)
            ->bind(':before', $before);
        $this->db->setQuery($query)->execute();
    }

    private function hasOpenJob(int $accountId): bool
    {
        $open  = [self::STATUS_QUEUED, self::STATUS_RUNNING];
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($this->db->quoteName('account_id') . ' = :account')
            ->whereIn($this->db->quoteName('status'), $open, ParameterType::STRING)
            ->bind(':account', $accountId, ParameterType::INTEGER);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }

    private function loadAccount(int $accountId): ?object
    {
        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $accountId, ParameterType::INTEGER);

        return $this->db->setQuery($query)->loadObject() ?: null;
    }

    private function requeue(int $jobId, \DateTimeImmutable $at, bool $countAttempt, int $items = 0): void
    {
        $row = (object) [
            'id'              => $jobId,
            'status'          => self::STATUS_QUEUED,
            'next_run_at'     => $this->sql($at),
            'claimed_by'      => '',
            'items_processed' => $items,
        ];

        $this->db->updateObject('#__smanlaytics_sync_jobs', $row, 'id');

        if ($countAttempt) {
            $query = $this->db->createQuery()
                ->update($this->db->quoteName('#__smanlaytics_sync_jobs'))
                ->set($this->db->quoteName('attempts') . ' = ' . $this->db->quoteName('attempts') . ' + 1')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':id', $jobId, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();
        }
    }

    private function finish(int $jobId, string $status, int $items, string $code, string $message): string
    {
        $row = (object) [
            'id'              => $jobId,
            'status'          => $status,
            'finished_at'     => $this->sql($this->now()),
            'items_processed' => $items,
            'error_code'      => mb_substr($code, 0, 50),
            'error_message'   => mb_substr($message, 0, 1024),
        ];
        $this->db->updateObject('#__smanlaytics_sync_jobs', $row, 'id');

        return $status;
    }

    private function markAccount(int $accountId, \DateTimeImmutable $now, bool $success, string $code = '', string $message = ''): void
    {
        $row = (object) [
            'id'                 => $accountId,
            'last_sync_at'       => $this->sql($now),
            'last_error_code'    => mb_substr($code, 0, 50),
            'last_error_message' => mb_substr($message, 0, 1024),
        ];

        if ($success) {
            $row->last_success_at = $this->sql($now);
            $row->status          = AccountService::STATUS_ACTIVE;
        }

        $this->db->updateObject('#__smanlaytics_accounts', $row, 'id');
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    private function utc(string $sql): \DateTimeImmutable
    {
        return new \DateTimeImmutable($sql, new \DateTimeZone('UTC'));
    }

    private function sql(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
