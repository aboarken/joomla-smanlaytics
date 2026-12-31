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
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\PlatformCatalog;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderNoticesInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderRegistry;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Export\XlsxWriter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\ActivityLogger;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;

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
     * Some platforms need one or two requests per post. Start with a small group and enlarge it while
     * the platform answers quickly, so a run can stop close to its time limit.
     */
    private const FIRST_METRIC_CHUNK = 10;
    private const FAST_CHUNK_SECONDS = 2.0;

    /**
     * Jobs of "Sync Now" stop themselves within seconds. One still "running" after this time was cut off.
     */
    private const MANUAL_STALE_SECONDS = 300;
    private const MANUAL_WORKER        = 'manual:';

    /**
     * Error code of a waiting job that stopped at the time limit.
     */
    public const CODE_CONTINUES = 'continues';

    /**
     * What the current job has already done, kept in its cursor_data.
     *
     * @var array{steps: list<string>, posts: list<string>, warnings: list<string>, metricsUntil: string}
     */
    private array $progress = ['steps' => [], 'posts' => [], 'warnings' => [], 'metricsUntil' => ''];

    private int $currentJob         = 0;
    private string $worker          = '';
    private bool $shutdownRegistered = false;

    /**
     * One capture per post and day is stored, so a scheduled run reads a post's statistics once a day.
     * Only posts younger than this are read every time, because their figures still move quickly.
     */
    private const FRESH_POST_HOURS = 48;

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
        $ids    = array_values(array_unique(array_map('intval', $accountIds)));
        $open   = $this->accountsWithOpenJob($ids);

        foreach ($ids as $accountId) {
            if ($accountId <= 0 || isset($open[$accountId])) {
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

            // Two runs can queue at the same moment: the later job gives way.
            if ($this->hasEarlierJob($accountId, (int) $row->id)) {
                $delete = $this->db->createQuery()
                    ->delete($this->db->quoteName('#__smanlaytics_sync_jobs'))
                    ->where($this->db->quoteName('id') . ' = ' . (int) $row->id);
                $this->db->setQuery($delete)->execute();

                continue;
            }

            $queued++;
        }

        return $queued;
    }

    /**
     * Runs queued jobs that are due, until none are left or the time budget is used up. A job that
     * needs longer stops between two parts, keeps what it has stored and continues in the next run.
     *
     * @param   list<int>|null  $accountIds  Only jobs of these accounts (manual synchronisation).
     * @param   bool            $manual      Started with "Sync Now" in the browser.
     *
     * @return  array{processed: int, failed: int, remaining: int}
     */
    public function runQueue(int $timeBudgetSeconds, ?array $accountIds = null, bool $manual = false): array
    {
        $started = microtime(true);
        $worker  = substr(($manual ? self::MANUAL_WORKER : '') . bin2hex(random_bytes(8)) . '@' . (gethostname() ?: 'host'), 0, 64);
        $result  = ['processed' => 0, 'failed' => 0, 'remaining' => 0];

        $this->worker = $worker;
        $this->recoverStale();

        while (microtime(true) - $started < $timeBudgetSeconds) {
            $job = $this->claimNext($worker, $accountIds);

            if ($job === null) {
                break;
            }

            $this->guard((int) $job->id);

            try {
                $status = $this->runJob($job, $started + $timeBudgetSeconds);
            } catch (JobLostException $e) {
                // Disconnected, or taken over by another run: whoever has it now decides about its state.
                $this->logger->log('info', 'Synchronisation stopped: ' . $e->getMessage(), [], (int) $job->account_id, '', (int) $job->id);
                $status = '';
            } catch (\Throwable $e) {
                $status = $this->failUnexpectedly($job, $e);
            }

            $this->currentJob = 0;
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

        // The limits of the bundled platforms also hold while their plugin is disabled.
        $limits = PlatformCatalog::storageLimits();

        foreach ($this->registry->all() as $key => $provider) {
            $limits[(string) $key] = $provider->getCapabilities()->maxStorageDays;
        }

        foreach (array_filter($limits) as $key => $maxDays) {
            $this->store->purgeProviderData((string) $key, $now->modify('-' . $maxDays . ' days'));
        }

        $this->accounts->purgeStalePending();
        $orphans = $this->store->purgeOrphans();

        if ($orphans > 0) {
            $this->logger->log('info', 'Deleted data of accounts and posts that no longer exist.', ['rows' => $orphans]);
        }

        $captures = $this->store->purgePostCaptures($now->modify('-' . $postDays . ' days'));
        XlsxWriter::purgeTemporaryFiles();

        if ($this->dataChanged !== null) {
            ($this->dataChanged)();
        }

        return ['jobs' => $jobCount, 'logs' => $logCount, 'captures' => $captures];
    }

    /**
     * Runs one claimed job and returns its final status.
     */
    private function runJob(object $job, float $deadline): string
    {
        $jobId     = (int) $job->id;
        $accountId = (int) $job->account_id;
        $now       = $this->now();
        $account   = $this->loadAccount($accountId);

        $problem = match (true) {
            $account === null => 'The account was removed.',
            (int) $account->state !== 1 => 'The account is disabled. Enable it on the Social Accounts screen (Actions, Enable).',
            \in_array($account->status, [AccountService::STATUS_ACTIVE, AccountService::STATUS_ERROR], true) => '',
            $account->status === AccountService::STATUS_REAUTH_REQUIRED => 'The platform no longer accepts the sign-in. '
                . 'Select the account on the Social Accounts screen and choose Reauthorise.',
            default => 'The account is not connected completely. Connect it again.',
        };

        if ($account === null || $problem !== '') {
            return $this->finish($jobId, self::STATUS_FAILED, 0, 'account_unavailable', $problem);
        }

        if ($job->error_code === 'interrupted' && (int) $job->attempts >= max(1, (int) $this->params->get('max_attempts', 5))) {
            $message = 'The synchronisation stopped unexpectedly several times. See the PHP error log of the server.';
            $this->markAccount($accountId, $now, false, 'interrupted', $message);
            $this->logger->log('error', $message, [], $accountId, (string) $account->provider, $jobId);

            return $this->finish($jobId, self::STATUS_FAILED, 0, 'interrupted', $message);
        }

        $paused = $this->limits->pausedUntil((string) $account->provider, $now);

        if ($paused !== null) {
            $this->requeue($jobId, $paused, false, (int) ($job->items_processed ?? 0), 'quota', 'The platform\'s request limit was reached.');

            return self::STATUS_QUEUED;
        }

        try {
            [$provider, $app, $context] = $this->accounts->getAccountContext($accountId);
        } catch (AccountException $e) {
            $message = $e->describe();
            $this->markAccount($accountId, $now, false, $e->code(), $message);

            return $this->finish($jobId, self::STATUS_FAILED, 0, $e->code(), $message);
        } catch (ApiException $e) {
            return $this->handleApiFailure($job, $account, $e, 0, $now);
        }

        if (!$provider instanceof AnalyticsProviderInterface) {
            $this->markAccount($accountId, $now, true);

            return $this->finish($jobId, self::STATUS_DONE, 0, '', '');
        }

        $items          = (int) ($job->items_processed ?? 0);
        $ranStep        = false;
        $this->progress = $this->loadProgress((string) ($job->cursor_data ?? ''));
        $steps          = $this->steps($provider, $app, $context, $accountId, $now, $job, $deadline);

        foreach ($steps as $name => $step) {
            if (\in_array($name, $this->progress['steps'], true)) {
                continue;
            }

            try {
                // Every run finishes at least one part, so a job always gets to its end.
                if ($ranStep && microtime(true) >= $deadline) {
                    throw new TimeUpException();
                }

                $ranStep = true;
                $items  += $step();
            } catch (TimeUpException) {
                $this->requeue($jobId, $this->now(), false, $items, self::CODE_CONTINUES, '');

                return self::STATUS_QUEUED;
            } catch (ApiException $e) {
                if (\in_array($e->category, [ApiException::PERMISSION, ApiException::PERMANENT], true)) {
                    $this->progress['warnings'][] = $name . ': ' . $e->getMessage();
                    $this->progress['steps'][]    = $name;
                    $this->saveProgress($jobId);
                    $this->logger->log('warning', 'Synchronisation step "' . $name . '" failed: ' . $e->getMessage(), [
                        'category'    => $e->category,
                        'http_status' => $e->httpStatus,
                        'code'        => $e->providerErrorCode,
                    ], $accountId, (string) $account->provider, $jobId);

                    continue;
                }

                return $this->handleApiFailure($job, $account, $e, $items, $now);
            } finally {
                $this->logNotices($provider, $accountId, (string) $account->provider, $jobId);
            }

            $this->progress['steps'][] = $name;
            $this->saveProgress($jobId);
        }

        $warnings = $this->progress['warnings'];
        $status   = $warnings ? self::STATUS_PARTIAL : self::STATUS_DONE;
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
        object $job,
        float $deadline
    ): array {
        $jobId      = (int) $job->id;
        $jobCreated = (string) $job->created;
        $timezone   = ReportingTimezone::for($provider, $context);
        $today    = $now->setTimezone($timezone)->setTime(0, 0);
        $range    = $this->metricRange($provider, $accountId, $today);
        $stepDays = $provider instanceof ProviderInterface ? $provider->getCapabilities()->maxRangeDays : 0;

        // Posts read since then are skipped: within a job that continues, and today's posts in a scheduled run.
        $scheduled = (string) $job->trigger_src === self::TRIGGER_SCHEDULED;
        $notSince  = max($stepDays > 0 ? $jobCreated : '', $scheduled ? $this->sql($today) : '') ?: null;
        $always    = $scheduled ? $this->sql($now->modify('-' . self::FRESH_POST_HOURS . ' hours')) : null;

        $audienceRange = new DateRange($today->modify('-' . self::AUDIENCE_DAYS . ' days'), $today->modify('-1 day'));

        return [
            'snapshot'     => fn (): int => $this->store->saveDailyMetrics($accountId, $provider->fetchAccountSnapshot($app, $context), $now),
            'metrics'      => function () use ($provider, $app, $context, $accountId, $range, $stepDays, $now, $jobCreated, $deadline): int {
                if ($range === null) {
                    return 0;
                }

                $saved = $this->syncDailyMetrics($provider, $app, $context, $accountId, $range, $stepDays, $now, $jobCreated, $deadline);
                $this->setAccountParam($accountId, 'metrics_until', $range->end->format('Y-m-d'));

                return $saved;
            },
            'posts'        => fn (): int => $this->syncPosts($provider, $app, $context, $accountId),
            'post_metrics' => fn (): int => $this->syncPostMetrics(
                $provider,
                $app,
                $context,
                $accountId,
                $today,
                $notSince,
                $always,
                $jobId,
                $deadline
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

        // Platforms leave out days without activity. The last day that was read counts as well, so a
        // quiet account does not ask for its whole history again on every run.
        $read = $this->accountParam($accountId, 'metrics_until');

        if ($last !== null && $read > $last && preg_match('/^\d{4}-\d{2}-\d{2}$/', $read)) {
            $last = $read;
        }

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
        string $jobCreated,
        float $deadline
    ): int {
        if ($stepDays < 1) {
            return $this->store->saveDailyMetrics($accountId, $provider->fetchAccountMetrics($app, $context, $range), $now);
        }

        $start = $range->start;
        $done  = $this->store->lastMetricDate($accountId, $jobCreated);
        $saved = 0;

        // Windows without any figure store nothing, so the window reached is kept with the job as well.
        foreach (array_filter([$done, $this->progress['metricsUntil']]) as $reached) {
            $start = max($start, (new \DateTimeImmutable($reached, $start->getTimezone()))->modify('+1 day'));
        }

        while ($start <= $range->end) {
            $end    = min($start->modify('+' . ($stepDays - 1) . ' days'), $range->end);
            $saved += $this->store->saveDailyMetrics($accountId, $provider->fetchAccountMetrics($app, $context, new DateRange($start, $end)), $now);
            $start  = $end->modify('+1 day');

            $this->progress['metricsUntil'] = $end->format('Y-m-d');
            $this->saveProgress($this->currentJob);

            if ($start <= $range->end && microtime(true) >= $deadline) {
                throw new TimeUpException();
            }
        }

        return $saved;
    }

    /**
     * Stores new posts, newest first, and works its way back through older ones over several runs
     * until the history period is covered. One run reads at most MAX_POST_PAGES pages.
     */
    private function syncPosts(AnalyticsProviderInterface $provider, AppCredentials $app, AccountContext $context, int $accountId): int
    {
        $oldest = $this->now()->modify('-' . max(1, (int) $this->params->get('initial_backfill_days', 90)) . ' days');
        $older  = $this->accountParam($accountId, 'posts_cursor');
        $cursor = null;
        $stored = 0;
        $pages  = 0;

        while ($pages < self::MAX_POST_PAGES) {
            $result = $provider->fetchPosts($app, $context, $cursor);
            $saved  = $this->store->savePosts($accountId, $result->items);
            $stored += $saved['inserted'] + $saved['known'];
            $pages++;

            if ($result->nextCursor === null || $this->allOlderThan($result->items, $oldest)) {
                // Everything inside the history period has been read.
                $older = '';

                break;
            }

            // Newest posts come first: a page with nothing new means the following pages were read before.
            if ($saved['inserted'] === 0 && $pages > 1) {
                break;
            }

            $cursor = $result->nextCursor;

            if ($pages === self::MAX_POST_PAGES) {
                $older = $cursor;
            }
        }

        // Continue with the older posts where an earlier run stopped.
        try {
            while ($older !== '' && $pages < self::MAX_POST_PAGES) {
                $result = $provider->fetchPosts($app, $context, $older);
                $saved  = $this->store->savePosts($accountId, $result->items);
                $stored += $saved['inserted'] + $saved['known'];
                $pages++;
                $older = $result->nextCursor === null || $this->allOlderThan($result->items, $oldest) ? '' : $result->nextCursor;
            }
        } catch (ApiException $e) {
            if ($e->category !== ApiException::PERMANENT) {
                throw $e;
            }

            // The platform no longer accepts the stored position: start again from the newest posts next time.
            $older = '';
        }

        $this->setAccountParam($accountId, 'posts_cursor', $older);

        return $stored;
    }

    /**
     * @param   list<\Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem>  $items
     */
    private function allOlderThan(array $items, \DateTimeImmutable $limit): bool
    {
        $dated = array_filter($items, static fn ($item): bool => $item->publishedAt !== null);

        if (!$dated) {
            return false;
        }

        foreach ($dated as $item) {
            if ($item->publishedAt >= $limit) {
                return false;
            }
        }

        return true;
    }

    private function accountParam(int $accountId, string $name): string
    {
        $params = json_decode((string) ($this->loadAccount($accountId)->params ?? ''), true);

        return \is_array($params) && \is_string($params[$name] ?? null) ? $params[$name] : '';
    }

    private function setAccountParam(int $accountId, string $name, string $value): void
    {
        $account = $this->loadAccount($accountId);

        if ($account === null) {
            return;
        }

        $params = json_decode((string) ($account->params ?? ''), true);
        $params = \is_array($params) ? $params : [];

        if (($params[$name] ?? '') === $value) {
            return;
        }

        if ($value === '') {
            unset($params[$name]);
        } else {
            $params[$name] = $value;
        }

        $row = (object) ['id' => $accountId, 'params' => json_encode($params, JSON_FORCE_OBJECT | JSON_INVALID_UTF8_SUBSTITUTE)];
        $this->db->updateObject('#__smanlaytics_accounts', $row, 'id');
    }

    private function syncPostMetrics(
        AnalyticsProviderInterface $provider,
        AppCredentials $app,
        AccountContext $context,
        int $accountId,
        \DateTimeImmutable $today,
        ?string $notSince,
        ?string $always,
        int $jobId,
        float $deadline
    ): int {
        $days  = max(1, (int) $this->params->get('initial_backfill_days', 90));
        $since = $today->modify('-' . $days . ' days');
        $posts = $this->store->postsPublishedSince($accountId, $since, self::MAX_METRIC_POSTS, $notSince, $always);
        $saved = 0;
        $size  = self::FIRST_METRIC_CHUNK;
        $open  = array_values(array_diff(array_map('strval', array_keys($posts)), $this->progress['posts']));

        while ($open) {
            $chunk   = array_splice($open, 0, $size);
            $started = microtime(true);
            $saved  += $this->store->savePostMetrics(
                $accountId,
                $provider->fetchPostMetrics($app, $context, $chunk),
                $posts,
                $today->format('Y-m-d')
            );

            $this->progress['posts'] = array_merge($this->progress['posts'], $chunk);
            $this->saveProgress($jobId);

            if ($open && microtime(true) >= $deadline) {
                throw new TimeUpException();
            }

            if (microtime(true) - $started < self::FAST_CHUNK_SECONDS) {
                $size = self::METRIC_CHUNK;
            }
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
            $this->requeue($jobId, $until, false, $items, 'quota', 'The platform\'s request limit was reached.');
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
                $this->requeue($jobId, $now->modify('+' . min($delay, 86400) . ' seconds'), true, $items, $e->category, $e->getMessage());
                $message = 'Temporary failure; retry ' . $attempts . ' of ' . ($max - 1) . ' scheduled: ' . $e->getMessage();
                $this->logger->log('warning', $message, $context, $accountId, $provider, $jobId);

                return self::STATUS_QUEUED;
            }
        }

        if (!$this->ownsJob($jobId)) {
            throw new JobLostException('another run took the job over, or the account was disconnected.');
        }

        // Authorization failures mark the connection's accounts "Reauthorisation required".
        $this->accounts->reportApiFailure($accountId, $e);
        $this->markAccount($accountId, $now, false, $e->category, $e->getMessage());
        $this->logger->log('error', 'Synchronisation failed: ' . $e->getMessage(), $context, $accountId, $provider, $jobId);

        return $this->finish($jobId, self::STATUS_FAILED, $items, $e->category, $e->getMessage());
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

        // An account is synchronised by one job at a time.
        $busy = $this->db->setQuery(
            $this->db->createQuery()
                ->select($this->db->quoteName('account_id'))
                ->from($this->db->quoteName('#__smanlaytics_sync_jobs'))
                ->where($this->db->quoteName('status') . ' = ' . $this->db->quote(self::STATUS_RUNNING))
        )->loadColumn();

        if ($busy) {
            $query->whereNotIn($this->db->quoteName('account_id'), array_map('intval', $busy));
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
            $this->finish((int) $job->id, self::STATUS_FAILED, 0, 'interrupted', $message, false);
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

    /**
     * Synchronises accounts because a person asked for it: a job waiting for its next attempt starts
     * right away, and a "Sync Now" that the server cut off is taken over. A platform's request limit
     * is still respected.
     *
     * @param   list<int>  $accountIds
     *
     * @return  list<object>  Per account: name, status, error_code, error_message, next_run_at, started_at
     */
    public function syncNow(array $accountIds, int $userId, int $timeBudgetSeconds): array
    {
        $accountIds = $this->existingAccounts($accountIds);

        if (!$accountIds) {
            return [];
        }

        $this->recoverStale();
        $this->releaseForUser($accountIds);
        $this->queueAccounts($accountIds, self::TRIGGER_MANUAL, $userId);
        $this->runQueue($timeBudgetSeconds, $accountIds, true);

        $result = [];

        foreach ($accountIds as $accountId) {
            $query = $this->db->createQuery()
                ->select($this->db->quoteName(['a.name', 'j.status', 'j.error_code', 'j.error_message', 'j.next_run_at', 'j.started_at']))
                ->from($this->db->quoteName('#__smanlaytics_sync_jobs', 'j'))
                ->join(
                    'INNER',
                    $this->db->quoteName('#__smanlaytics_accounts', 'a'),
                    $this->db->quoteName('a.id') . ' = ' . $this->db->quoteName('j.account_id')
                )
                ->where($this->db->quoteName('j.account_id') . ' = :account')
                // A job that is running says more than one waiting behind it.
                ->order(
                    'CASE WHEN ' . $this->db->quoteName('j.status') . ' = ' . $this->db->quote(self::STATUS_RUNNING)
                    . ' THEN 0 ELSE 1 END, ' . $this->db->quoteName('j.id') . ' DESC'
                )
                ->bind(':account', $accountId, ParameterType::INTEGER)
                ->setLimit(1);

            if ($row = $this->db->setQuery($query)->loadObject()) {
                $result[] = $row;
            }
        }

        return $result;
    }

    /**
     * Keeps only the IDs of accounts that exist and were confirmed, so invented IDs create no jobs.
     *
     * @param   list<int>  $accountIds
     *
     * @return  list<int>
     */
    private function existingAccounts(array $accountIds): array
    {
        $accountIds = array_values(array_unique(array_filter(array_map('intval', $accountIds), static fn (int $id): bool => $id > 0)));

        if (!$accountIds) {
            return [];
        }

        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->whereIn($this->db->quoteName('id'), $accountIds)
            ->where($this->db->quoteName('status') . ' <> ' . $this->db->quote(AccountService::STATUS_PENDING));

        return array_map('intval', $this->db->setQuery($query)->loadColumn());
    }

    /**
     * Enabled accounts, for synchronising all of them at once.
     *
     * @return  list<int>
     */
    public function enabledAccounts(): array
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('state') . ' = 1')
            ->where($this->db->quoteName('status') . ' <> ' . $this->db->quote(AccountService::STATUS_PENDING))
            ->order($this->db->quoteName('last_sync_at') . ' ASC, ' . $this->db->quoteName('id') . ' ASC');

        return array_map('intval', $this->db->setQuery($query)->loadColumn());
    }

    /**
     * @param   list<int>  $accountIds
     */
    private function releaseForUser(array $accountIds): void
    {
        $now     = $this->sql($this->now());
        $before  = $this->sql($this->now()->modify('-' . self::MANUAL_STALE_SECONDS . ' seconds'));
        $queued  = self::STATUS_QUEUED;
        $running = self::STATUS_RUNNING;
        $worker  = self::MANUAL_WORKER . '%';

        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->set($this->db->quoteName('status') . ' = :status')
            ->set($this->db->quoteName('next_run_at') . ' = :now')
            ->set($this->db->quoteName('error_code') . ' = ' . $this->db->quote(''))
            ->set($this->db->quoteName('error_message') . ' = ' . $this->db->quote(''))
            ->whereIn($this->db->quoteName('account_id'), $accountIds)
            ->where(
                '(' . $this->db->quoteName('status') . ' = :queued OR ('
                    . $this->db->quoteName('status') . ' = :running AND '
                    . $this->db->quoteName('claimed_by') . ' LIKE :worker AND ' . $this->db->quoteName('started_at') . ' < :before))'
            )
            ->bind(':status', $queued)
            ->bind(':now', $now)
            ->bind(':queued', $queued)
            ->bind(':running', $running)
            ->bind(':worker', $worker)
            ->bind(':before', $before);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Puts the job back in the queue if PHP stops in the middle of it (for example at its time limit).
     */
    private function guard(int $jobId): void
    {
        $this->currentJob = $jobId;

        if ($this->shutdownRegistered) {
            return;
        }

        $this->shutdownRegistered = true;

        register_shutdown_function(function (): void {
            if ($this->currentJob === 0) {
                return;
            }

            try {
                $message = 'The server stopped the synchronisation before it was finished.';
                $this->requeue($this->currentJob, $this->now(), true, 0, 'interrupted', $message);
            } catch (\Throwable) {
                // The clean-up of interrupted jobs handles it later.
            }
        });
    }

    /**
     * A program error must not leave the job "running", which would block the account.
     */
    private function failUnexpectedly(object $job, \Throwable $e): string
    {
        $jobId     = (int) $job->id;
        $accountId = (int) $job->account_id;
        $place     = (new \ReflectionClass($e))->getShortName() . ', ' . basename($e->getFile()) . ':' . $e->getLine();
        $message   = 'Unexpected error (' . $place . '). See the Logs screen.';

        $this->logger->log('error', 'Unexpected error (' . $place . '): ' . $e->getMessage(), [], $accountId, '', $jobId);
        $this->markAccount($accountId, $this->now(), false, 'unexpected', $message);

        return $this->finish($jobId, self::STATUS_FAILED, 0, 'unexpected', $message);
    }

    /**
     * @return  array{steps: list<string>, posts: list<string>, warnings: list<string>, metricsUntil: string}
     */
    private function loadProgress(string $json): array
    {
        $data = json_decode($json, true);
        $list = static fn (string $key): array => array_values(
            array_map('strval', array_filter((array) ($data[$key] ?? []), 'is_scalar'))
        );

        $until = \is_string($data['metricsUntil'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['metricsUntil'])
            ? $data['metricsUntil']
            : '';

        return ['steps' => $list('steps'), 'posts' => $list('posts'), 'warnings' => $list('warnings'), 'metricsUntil' => $until];
    }

    /**
     * Whether this run still holds the job: it was neither taken over nor deleted with its account.
     */
    private function ownsJob(int $jobId): bool
    {
        $running = self::STATUS_RUNNING;
        $query   = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->where($this->db->quoteName('status') . ' = :running')
            ->where($this->db->quoteName('claimed_by') . ' = :worker')
            ->bind(':id', $jobId, ParameterType::INTEGER)
            ->bind(':running', $running)
            ->bind(':worker', $this->worker);

        return (int) $this->db->setQuery($query)->loadResult() === 1;
    }

    /**
     * Changes the job only while this run holds it.
     *
     * @param   array<string, string|int>  $values
     */
    private function updateOwnJob(int $jobId, array $values, bool $countAttempt = false): void
    {
        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($this->db->quoteName('id') . ' = ' . $jobId)
            ->where($this->db->quoteName('claimed_by') . ' = ' . $this->db->quote($this->worker));

        foreach ($values as $column => $value) {
            $query->set($this->db->quoteName($column) . ' = ' . (\is_int($value) ? $value : $this->db->quote($value)));
        }

        if ($countAttempt) {
            $query->set($this->db->quoteName('attempts') . ' = ' . $this->db->quoteName('attempts') . ' + 1');
        }

        $this->db->setQuery($query)->execute();
    }

    private function logNotices(AnalyticsProviderInterface $provider, int $accountId, string $key, int $jobId): void
    {
        if (!$provider instanceof ProviderNoticesInterface) {
            return;
        }

        foreach ($provider->takeNotices() as $notice) {
            $this->logger->log('info', $notice, [], $accountId, $key, $jobId);
        }
    }

    /**
     * @throws  JobLostException
     */
    private function saveProgress(int $jobId): void
    {
        if (!$this->ownsJob($jobId)) {
            throw new JobLostException('another run took the job over, or the account was disconnected.');
        }

        $json = json_encode($this->progress, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
        // started_at doubles as a sign of life: a job that still makes progress is not taken over as stale.
        $this->updateOwnJob($jobId, ['cursor_data' => (string) $json, 'started_at' => $this->sql($this->now())]);
    }

    /**
     * @param   int  $before  Only count jobs created before this job ID (0 = any).
     */
    /**
     * @param   list<int>  $accountIds
     *
     * @return  array<int, true>
     */
    private function accountsWithOpenJob(array $accountIds): array
    {
        if (!$accountIds) {
            return [];
        }

        $open  = [self::STATUS_QUEUED, self::STATUS_RUNNING];
        $query = $this->db->createQuery()
            ->select('DISTINCT ' . $this->db->quoteName('account_id'))
            ->from($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->whereIn($this->db->quoteName('account_id'), $accountIds)
            ->whereIn($this->db->quoteName('status'), $open, ParameterType::STRING);

        return array_fill_keys(array_map('intval', $this->db->setQuery($query)->loadColumn()), true);
    }

    private function hasEarlierJob(int $accountId, int $before): bool
    {
        $open  = [self::STATUS_QUEUED, self::STATUS_RUNNING];
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__smanlaytics_sync_jobs'))
            ->where($this->db->quoteName('account_id') . ' = :account')
            ->whereIn($this->db->quoteName('status'), $open, ParameterType::STRING)
            ->where($this->db->quoteName('id') . ' < ' . $before)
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

    private function requeue(int $jobId, \DateTimeImmutable $at, bool $countAttempt, int $items, string $code, string $message): void
    {
        $this->updateOwnJob($jobId, [
            'status'          => self::STATUS_QUEUED,
            'next_run_at'     => $this->sql($at),
            'items_processed' => $items,
            'error_code'      => mb_substr($code, 0, 50),
            'error_message'   => (new LogSanitizer())->sanitizeText($message, 1024),
            'claimed_by'      => '',
        ], $countAttempt);
    }

    /**
     * @param   bool  $own  False to end a job that another run left behind.
     */
    private function finish(int $jobId, string $status, int $items, string $code, string $message, bool $own = true): string
    {
        $values = [
            'status'          => $status,
            'finished_at'     => $this->sql($this->now()),
            'cursor_data'     => '',
            'items_processed' => $items,
            'error_code'      => mb_substr($code, 0, 50),
            'error_message'   => (new LogSanitizer())->sanitizeText($message, 1024),
        ];

        if ($own) {
            $this->updateOwnJob($jobId, $values);
        } else {
            $row = (object) (['id' => $jobId] + $values);
            $this->db->updateObject('#__smanlaytics_sync_jobs', $row, 'id');
        }

        return $status;
    }

    private function markAccount(int $accountId, \DateTimeImmutable $now, bool $success, string $code = '', string $message = ''): void
    {
        $row = (object) [
            'id'                 => $accountId,
            'last_sync_at'       => $this->sql($now),
            'last_error_code'    => mb_substr($code, 0, 50),
            'last_error_message' => (new LogSanitizer())->sanitizeText($message, 1024),
        ];

        if ($success) {
            $row->last_success_at = $this->sql($now);
            $row->status          = AccountService::STATUS_ACTIVE;
        }

        $this->db->updateObject('#__smanlaytics_accounts', $row, 'id');

        if (!$success && $code !== '') {
            // Keeps "Reauthorisation required"; only a working account becomes "Error".
            $query = $this->db->createQuery()
                ->update($this->db->quoteName('#__smanlaytics_accounts'))
                ->set($this->db->quoteName('status') . ' = ' . $this->db->quote(AccountService::STATUS_ERROR))
                ->where($this->db->quoteName('id') . ' = :id')
                ->where($this->db->quoteName('status') . ' = ' . $this->db->quote(AccountService::STATUS_ACTIVE))
                ->bind(':id', $accountId, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();
        }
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
