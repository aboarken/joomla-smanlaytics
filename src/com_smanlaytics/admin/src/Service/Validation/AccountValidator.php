<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Validation;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Account\AccountService;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\ReportingTimezone;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Validates an integration against the live platform API with a connected account.
 *
 * Runs every call the integration makes (token refresh, connection check, current values, daily
 * metrics, posts, post metrics, audience) and reports what each returned: status, duration, counts
 * and sample values to compare with the platform's own analytics. Nothing is stored except a
 * refreshed token. The report never contains tokens or secrets, so it can be shared.
 *
 * @since  1.0.0
 */
final class AccountValidator
{
    public const OK   = 'ok';
    public const WARN = 'warning';
    public const FAIL = 'failed';
    public const SKIP = 'skipped';

    /**
     * Posts whose metrics are fetched, and days of daily metrics requested.
     */
    private const SAMPLE_POSTS = 5;
    private const DAYS         = 7;

    public function __construct(
        private readonly AccountService $accounts,
        private readonly LogSanitizer $sanitizer
    ) {
    }

    /**
     * @return  list<array{step: string, status: string, ms: int, lines: list<string>}>
     */
    public function run(int $accountId): array
    {
        $steps = [];

        // 1. Token as stored (refreshed only if due), then a forced refresh.
        try {
            [$provider, $app, $context] = $this->accounts->getAccountContext($accountId);
        } catch (AccountException | ApiException $e) {
            return [$this->failure('token', $e)];
        }

        $caps     = $provider->getCapabilities();
        $steps[]  = $this->step('setup', self::OK, 0, [
            'provider: ' . $provider->getKey() . ' (' . $provider->getName() . ')',
            'account type: ' . $context->accountType . ', time zone: ' . $context->timezone,
            'scopes requested: ' . implode(' ', $caps->scopes),
            'refresh supported: ' . ($caps->supportsRefresh ? 'yes' : 'no')
                . ', revocation supported: ' . ($caps->supportsRevoke ? 'yes' : 'no'),
            'access token expires: ' . $this->expiry($context->token->expiresAt),
            'refresh token present: ' . ($context->token->refreshToken !== null ? 'yes' : 'no'),
        ]);

        // Some platforms (Threads) renew the access token itself instead of using a refresh token.
        if ($caps->supportsRefresh && ($context->token->refreshToken !== null || $caps->refreshesWithAccessToken)) {
            $started = microtime(true);

            try {
                $before = $context->token;
                [$provider, $app, $context] = $this->accounts->getAccountContext($accountId, true);
                $changed = !hash_equals($before->accessToken, $context->token->accessToken);
                $steps[] = $this->step('token refresh', $changed ? self::OK : self::FAIL, $this->ms($started), [
                    $changed ? 'a new access token was issued and stored' : 'the access token did not change; see Logs for the refresh error',
                    'expires: ' . $this->expiry($before->expiresAt) . ' → ' . $this->expiry($context->token->expiresAt),
                    $before->refreshToken === null
                        ? 'renewed with the access token (no refresh token)'
                        : 'refresh token ' . ($before->refreshToken === $context->token->refreshToken ? 'kept' : 'replaced (rotation)'),
                ]);
            } catch (AccountException | ApiException $e) {
                $steps[] = $this->failure('token refresh', $e, $started);

                return $steps;
            }
        } else {
            $reason  = $caps->supportsRefresh ? 'no refresh token was issued' : 'the platform has no token refresh';
            $steps[] = $this->step('token refresh', self::SKIP, 0, [$reason]);
        }

        // 2. Connection check (identity and access to the account).
        $started = microtime(true);

        try {
            $status  = $provider->validateConnection($app, $context);
            $steps[] = $this->step('connection', $status->ok ? self::OK : self::FAIL, $this->ms($started), [$this->clean($status->message)]);
        } catch (ApiException $e) {
            $steps[] = $this->failure('connection', $e, $started);
        }

        if (!$provider instanceof AnalyticsProviderInterface) {
            return $steps;
        }

        $timezone = ReportingTimezone::for($provider, $context);
        $today    = (new \DateTimeImmutable('now', $timezone))->setTime(0, 0);
        $end      = $today->modify('-' . (1 + $provider->getDataLatencyDays()) . ' days');
        $range    = new DateRange($end->modify('-' . (self::DAYS - 1) . ' days'), $end);

        // 3. Current values.
        $steps[] = $this->collect('current values', function () use ($provider, $app, $context): array {
            $values = $provider->fetchAccountSnapshot($app, $context);
            $lines  = [\count($values) . ' values'];

            foreach ($values as $v) {
                $lines[] = $v->key . ' = ' . $this->number($v->value) . ' (' . $v->date . ', from ' . $v->sourceMetric . ')';
            }

            return [$values ? self::OK : self::WARN, $lines];
        });

        // 4. Daily metrics for the last complete days, one line per metric with the day values.
        $steps[] = $this->collect('daily metrics', function () use ($provider, $app, $context, $range, $timezone): array {
            $values = $provider->fetchAccountMetrics($app, $context, $range);
            $table  = [];

            foreach ($values as $v) {
                $table[$v->key . ($v->origin === 'paid' ? ' (paid)' : '')][$v->date] = $v->value;
            }

            ksort($table);
            $lines = [
                'days ' . $range->start->format('Y-m-d') . ' to ' . $range->end->format('Y-m-d') . ' in ' . $timezone->getName()
                    . ': ' . \count($values) . ' values, ' . \count($table) . ' metrics',
            ];

            foreach ($table as $key => $days) {
                ksort($days);
                $cells   = array_map(fn (string $d, float $v): string => substr($d, 5) . '=' . $this->number($v), array_keys($days), $days);
                $lines[] = $key . ': ' . implode(', ', $cells);
            }

            return [$values ? self::OK : self::WARN, $lines];
        });

        // 5. Posts (first page) and their metrics.
        $posts   = [];
        $steps[] = $this->collect('posts', function () use ($provider, $app, $context, &$posts): array {
            $page  = $provider->fetchPosts($app, $context, null);
            $posts = $page->items;
            $lines = [\count($page->items) . ' posts on the first page; more pages: ' . ($page->nextCursor !== null ? 'yes' : 'no')];

            foreach (\array_slice($page->items, 0, self::SAMPLE_POSTS) as $p) {
                $lines[] = $p->externalId . ' · ' . ($p->publishedAt?->format('Y-m-d') ?? 'no date') . ' · ' . $p->type . ' · '
                    . mb_substr($this->clean($p->title), 0, 60) . ($p->permalink !== '' ? ' · link ok' : ' · no link');
            }

            return [self::OK, $lines];
        });

        $sample  = \array_slice(array_map(static fn ($p): string => $p->externalId, $posts), 0, self::SAMPLE_POSTS);
        $steps[] = $sample === []
            ? $this->step('post metrics', self::SKIP, 0, ['no posts to check'])
            : $this->collect('post metrics', function () use ($provider, $app, $context, $sample): array {
                $metrics = $provider->fetchPostMetrics($app, $context, $sample);
                $lines   = [\count($metrics) . ' of ' . \count($sample) . ' posts returned metrics'];

                foreach ($metrics as $m) {
                    $cells   = array_map(fn (string $k, float $v): string => $k . '=' . $this->number($v), array_keys($m->values), $m->values);
                    $lines[] = $m->externalId . ': ' . implode(', ', $cells);
                }

                return [$metrics ? self::OK : self::WARN, $lines];
            });

        // 6. Audience.
        $steps[] = $this->collect('audience', function () use ($provider, $app, $context, $today): array {
            $values = $provider->fetchAudience($app, $context, new DateRange($today->modify('-30 days'), $today->modify('-1 day')));
            $groups = [];

            foreach ($values as $v) {
                $groups[$v->dimension . ' / ' . $v->metricKey][] = $v->dimensionValue . '=' . $this->number($v->value);
            }

            $lines = [\count($values) . ' values'];

            foreach ($groups as $group => $items) {
                $lines[] = $group . ': ' . implode(', ', \array_slice($items, 0, 8)) . (\count($items) > 8 ? ', … (' . \count($items) . ')' : '');
            }

            return [self::OK, $lines];
        });

        return $steps;
    }

    /**
     * The report as plain text, for copying into a ticket or the testing report.
     *
     * @param   list<array{step: string, status: string, ms: int, lines: list<string>}>  $steps
     * @param   array<string, string>                                                   $header
     */
    public static function asText(array $steps, array $header): string
    {
        $out = [];

        foreach ($header as $label => $value) {
            $out[] = $label . ': ' . $value;
        }

        foreach ($steps as $s) {
            $out[] = '';
            $out[] = '[' . strtoupper($s['status']) . '] ' . $s['step'] . ($s['ms'] > 0 ? ' (' . $s['ms'] . ' ms)' : '');

            foreach ($s['lines'] as $line) {
                $out[] = '  ' . $line;
            }
        }

        return implode("\n", $out) . "\n";
    }

    /**
     * Runs one step; a permission or unsupported-metric error fails the step, not the run.
     *
     * @param   callable(): array{0: string, 1: list<string>}  $work
     *
     * @return  array{step: string, status: string, ms: int, lines: list<string>}
     */
    private function collect(string $name, callable $work): array
    {
        $started = microtime(true);

        try {
            [$status, $lines] = $work();

            return $this->step($name, $status, $this->ms($started), $lines);
        } catch (ApiException $e) {
            return $this->failure($name, $e, $started);
        } catch (\Throwable $e) {
            return $this->step($name, self::FAIL, $this->ms($started), [\get_class($e) . ': ' . $this->clean($e->getMessage())]);
        }
    }

    /**
     * @return  array{step: string, status: string, ms: int, lines: list<string>}
     */
    private function failure(string $name, \Throwable $e, ?float $started = null): array
    {
        $lines = [$this->clean($e->getMessage())];

        if ($e instanceof ApiException) {
            $lines[] = 'category: ' . $e->category . ', HTTP ' . $e->httpStatus
                . ($e->providerErrorCode !== '' ? ', code ' . $this->clean($e->providerErrorCode) : '');
        } elseif ($e instanceof AccountException && $e->getPrevious() !== null) {
            $lines[] = 'cause: ' . $this->clean($e->getPrevious()->getMessage());
        }

        return $this->step($name, self::FAIL, $started !== null ? $this->ms($started) : 0, $lines);
    }

    /**
     * @param   list<string>  $lines
     *
     * @return  array{step: string, status: string, ms: int, lines: list<string>}
     */
    private function step(string $name, string $status, int $ms, array $lines): array
    {
        return ['step' => $name, 'status' => $status, 'ms' => $ms, 'lines' => $lines];
    }

    private function clean(string $text): string
    {
        return $this->sanitizer->sanitizeText($text, 300);
    }

    private function expiry(?int $timestamp): string
    {
        if ($timestamp === null) {
            return 'no expiry given';
        }

        $minutes = intdiv($timestamp - time(), 60);

        return gmdate('Y-m-d H:i', $timestamp) . ' UTC (in ' . ($minutes >= 1440 ? intdiv($minutes, 1440) . ' days' : $minutes . ' minutes') . ')';
    }

    private function number(float $value): string
    {
        return abs($value - round($value)) < 0.0001 ? (string) (int) round($value) : rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    private function ms(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
