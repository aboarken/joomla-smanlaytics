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
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AudienceValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Writes collected analytics. Every write replaces the row with the same key, so a day that is
 * fetched again (platforms revise recent days) overwrites the earlier value instead of adding to it.
 *
 * Replacing is done as delete + insert inside a transaction, which works the same on MySQL and
 * PostgreSQL. Values a platform did not return are never written, so they never become 0.
 *
 * @since  0.9.0
 */
final class MetricStore
{
    /**
     * Rows per INSERT statement.
     */
    private const BATCH = 200;

    /**
     * Posts per step when old captures are deleted.
     */
    private const PURGE_POSTS = 500;

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * @param   list<MetricValue>  $values
     *
     * @return  int  Rows written
     */
    public function saveDailyMetrics(int $accountId, array $values, ?\DateTimeImmutable $now = null): int
    {
        // Last value wins when a provider returns the same key and date twice.
        $rows = [];

        foreach ($values as $value) {
            if (!is_finite($value->value)) {
                continue;
            }

            $rows[$value->key . '|' . $value->date] = $value;
        }

        if (!$rows) {
            return 0;
        }

        $fetched = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->inTransaction($accountId, function () use ($accountId, $rows, $fetched): void {
            foreach (array_chunk(array_values($rows), self::BATCH) as $chunk) {
                $this->deleteKeyed('#__smanlaytics_metrics_daily', 'account_id', $accountId, 'metric_key', 'metric_date', array_map(
                    static fn (MetricValue $v): array => [$v->key, $v->date],
                    $chunk
                ));

                $insert = $this->db->createQuery()
                    ->insert($this->db->quoteName('#__smanlaytics_metrics_daily'))
                    ->columns($this->db->quoteName(
                        ['account_id', 'metric_date', 'metric_key', 'value', 'kind', 'origin', 'source_metric', 'fetched_at']
                    ));

                foreach ($chunk as $v) {
                    $insert->values(implode(',', [
                        $accountId,
                        $this->db->quote($v->date),
                        $this->db->quote(mb_substr($v->key, 0, 100)),
                        $this->number($v->value),
                        $this->db->quote($v->kind->value),
                        $this->db->quote($v->origin),
                        $this->db->quote(mb_substr($v->sourceMetric, 0, 100)),
                        $this->db->quote($fetched),
                    ]));
                }

                $this->db->setQuery($insert)->execute();
            }
        });

        return \count($rows);
    }

    /**
     * Inserts new posts and updates the title, link and thumbnail of known ones.
     *
     * @param   list<PostItem>  $items
     *
     * @return  array{inserted: int, known: int}
     */
    public function savePosts(int $accountId, array $items): array
    {
        $result = ['inserted' => 0, 'known' => 0];

        if (!$items) {
            return $result;
        }

        $existing = $this->postIds($accountId, array_map(static fn (PostItem $p): string => $p->externalId, $items));

        $this->inTransaction($accountId, function () use ($accountId, $items, $existing, &$result): void {
            foreach ($items as $item) {
                $row = (object) [
                    'account_id'    => $accountId,
                    'external_id'   => mb_substr($item->externalId, 0, 191),
                    'post_type'     => mb_substr($item->type, 0, 30),
                    'permalink'     => str_starts_with($item->permalink, 'https://') ? mb_substr($item->permalink, 0, 1024) : '',
                    'title'         => mb_substr($item->title, 0, 512),
                    'thumbnail_url' => str_starts_with($item->thumbnailUrl, 'https://') ? mb_substr($item->thumbnailUrl, 0, 1024) : '',
                    'published_at'  => $item->publishedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                ];

                if (isset($existing[$item->externalId])) {
                    $row->id = $existing[$item->externalId];
                    $this->db->updateObject('#__smanlaytics_posts', $row, 'id', true);
                    $result['known']++;
                } else {
                    $this->db->insertObject('#__smanlaytics_posts', $row, 'id');
                    $result['inserted']++;
                }
            }
        });

        return $result;
    }

    /**
     * Posts whose metrics should be refreshed: published on or after $since, newest first. Ad campaigns
     * are always included, because they keep running long after their start.
     *
     * @param   string|null  $notSince  Leave out posts whose metrics were stored at or after this time (UTC) …
     * @param   string|null  $always    … unless they were published at or after this time (UTC).
     *
     * @return  array<string, int>  External ID => local post ID
     */
    public function postsPublishedSince(
        int $accountId,
        \DateTimeImmutable $since,
        int $limit,
        ?string $notSince = null,
        ?string $always = null
    ): array {
        $sinceSql = $since->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $query    = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'external_id']))
            ->from($this->db->quoteName('#__smanlaytics_posts'))
            ->where($this->db->quoteName('account_id') . ' = :account')
            ->where(
                '(' . $this->db->quoteName('published_at') . ' >= :since OR '
                    . $this->db->quoteName('post_type') . ' = ' . $this->db->quote('campaign') . ')'
            )
            ->order($this->db->quoteName('published_at') . ' DESC')
            ->bind(':account', $accountId, ParameterType::INTEGER)
            ->bind(':since', $sinceSql)
            ->setLimit($limit);

        if ($notSince !== null) {
            $stamp = $this->db->quoteName('last_metrics_at');
            $fresh = '';

            if ($always !== null) {
                $fresh = ' OR ' . $this->db->quoteName('published_at') . ' >= :always';
                $query->bind(':always', $always);
            }

            $query->where('(' . $stamp . ' IS NULL OR ' . $stamp . ' < :fetched' . $fresh . ')')->bind(':fetched', $notSince);
        }

        $map = [];

        foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
            $map[(string) $row->external_id] = (int) $row->id;
        }

        return $map;
    }

    /**
     * Stores one capture per post and day (lifetime values as reported on that day).
     *
     * @param   list<PostMetrics>     $metrics
     * @param   array<string, int>    $postIds  External ID => local post ID
     *
     * @return  int  Posts updated
     */
    public function savePostMetrics(int $accountId, array $metrics, array $postIds, string $captureDate, ?\DateTimeImmutable $now = null): int
    {
        $rows  = [];
        $posts = [];

        foreach ($metrics as $postMetrics) {
            $postId = $postIds[$postMetrics->externalId] ?? 0;

            if ($postId === 0) {
                continue;
            }

            foreach ($postMetrics->values as $key => $value) {
                if (is_numeric($value) && is_finite((float) $value)) {
                    $rows[$postId . '|' . $key] = [$postId, (string) $key, (float) $value];
                    $posts[$postId]             = true;
                }
            }
        }

        if (!$rows) {
            return 0;
        }

        $stamp = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->inTransaction($accountId, function () use ($rows, $posts, $captureDate, $stamp): void {
            $ids = array_keys($posts);

            $delete = $this->db->createQuery()
                ->delete($this->db->quoteName('#__smanlaytics_post_metrics'))
                ->whereIn($this->db->quoteName('post_id'), $ids)
                ->where($this->db->quoteName('capture_date') . ' = :date')
                ->bind(':date', $captureDate);
            $this->db->setQuery($delete)->execute();

            foreach (array_chunk(array_values($rows), self::BATCH) as $chunk) {
                $insert = $this->db->createQuery()
                    ->insert($this->db->quoteName('#__smanlaytics_post_metrics'))
                    ->columns($this->db->quoteName(['post_id', 'capture_date', 'metric_key', 'value']));

                foreach ($chunk as [$postId, $key, $value]) {
                    $insert->values(implode(',', [
                        $postId,
                        $this->db->quote($captureDate),
                        $this->db->quote(mb_substr($key, 0, 100)),
                        $this->number($value),
                    ]));
                }

                $this->db->setQuery($insert)->execute();
            }

            $update = $this->db->createQuery()
                ->update($this->db->quoteName('#__smanlaytics_posts'))
                ->set($this->db->quoteName('last_metrics_at') . ' = :stamp')
                ->whereIn($this->db->quoteName('id'), $ids)
                ->bind(':stamp', $stamp);
            $this->db->setQuery($update)->execute();
        });

        return \count($posts);
    }

    /**
     * Replaces the audience breakdown captured on one day.
     *
     * @param   list<AudienceValue>  $values
     */
    public function saveAudience(int $accountId, array $values, string $captureDate): int
    {
        $rows = [];

        foreach ($values as $v) {
            if (is_finite($v->value)) {
                $rows[$v->dimension . '|' . $v->dimensionValue . '|' . $v->metricKey] = $v;
            }
        }

        if (!$rows) {
            return 0;
        }

        $this->inTransaction($accountId, function () use ($accountId, $rows, $captureDate): void {
            $delete = $this->db->createQuery()
                ->delete($this->db->quoteName('#__smanlaytics_audience'))
                ->where($this->db->quoteName('account_id') . ' = :account')
                ->where($this->db->quoteName('capture_date') . ' = :date')
                ->bind(':account', $accountId, ParameterType::INTEGER)
                ->bind(':date', $captureDate);
            $this->db->setQuery($delete)->execute();

            foreach (array_chunk(array_values($rows), self::BATCH) as $chunk) {
                $insert = $this->db->createQuery()
                    ->insert($this->db->quoteName('#__smanlaytics_audience'))
                    ->columns($this->db->quoteName(['account_id', 'capture_date', 'dimension', 'dim_value', 'metric_key', 'value']));

                foreach ($chunk as $v) {
                    $insert->values(implode(',', [
                        $accountId,
                        $this->db->quote($captureDate),
                        $this->db->quote(mb_substr($v->dimension, 0, 30)),
                        $this->db->quote(mb_substr($v->dimensionValue, 0, 191)),
                        $this->db->quote(mb_substr($v->metricKey, 0, 100)),
                        $this->number($v->value),
                    ]));
                }

                $this->db->setQuery($insert)->execute();
            }
        });

        return \count($rows);
    }

    /**
     * Latest date with a stored daily (non-gauge) value for the account, or null.
     *
     * @param   string|null  $fetchedSince  Only values stored at or after this time (UTC).
     */
    public function lastMetricDate(int $accountId, ?string $fetchedSince = null): ?string
    {
        $gauge = 'gauge';
        $query = $this->db->createQuery()
            ->select('MAX(' . $this->db->quoteName('metric_date') . ')')
            ->from($this->db->quoteName('#__smanlaytics_metrics_daily'))
            ->where($this->db->quoteName('account_id') . ' = :account')
            ->where($this->db->quoteName('kind') . ' <> :gauge')
            ->bind(':account', $accountId, ParameterType::INTEGER)
            ->bind(':gauge', $gauge);

        if ($fetchedSince !== null) {
            $query->where($this->db->quoteName('fetched_at') . ' >= :fetched')->bind(':fetched', $fetchedSince);
        }

        $date = $this->db->setQuery($query)->loadResult();

        return $date ? substr((string) $date, 0, 10) : null;
    }

    /**
     * Deletes all figures of one provider's accounts from before a date.
     */
    public function purgeProviderData(string $provider, \DateTimeImmutable $before): void
    {
        $date     = $before->format('Y-m-d');
        $accounts = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_accounts'))
            ->where($this->db->quoteName('provider') . ' = ' . $this->db->quote($provider));
        $posts    = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_posts'))
            ->where($this->db->quoteName('account_id') . ' IN (' . $accounts . ')');

        $targets = [
            ['#__smanlaytics_metrics_daily', 'metric_date', 'account_id', $accounts],
            ['#__smanlaytics_audience', 'capture_date', 'account_id', $accounts],
            ['#__smanlaytics_post_metrics', 'capture_date', 'post_id', $posts],
        ];

        foreach ($targets as [$table, $column, $key, $ids]) {
            $query = $this->db->createQuery()
                ->delete($this->db->quoteName($table))
                ->where($this->db->quoteName($column) . ' < :before')
                ->where($this->db->quoteName($key) . ' IN (' . $ids . ')')
                ->bind(':before', $date);
            $this->db->setQuery($query)->execute();
        }
    }

    /**
     * Deletes post captures older than the retention period, keeping each post's latest capture.
     *
     * Works through the posts in batches, so neither memory nor a single statement grows with the table.
     */
    public function purgePostCaptures(\DateTimeImmutable $before): int
    {
        $date    = $before->format('Y-m-d');
        $last    = 0;
        $deleted = 0;

        do {
            $query = $this->db->createQuery()
                ->select([
                    $this->db->quoteName('post_id'),
                    'MIN(' . $this->db->quoteName('capture_date') . ') AS ' . $this->db->quoteName('first'),
                    'MAX(' . $this->db->quoteName('capture_date') . ') AS ' . $this->db->quoteName('latest'),
                ])
                ->from($this->db->quoteName('#__smanlaytics_post_metrics'))
                ->where($this->db->quoteName('post_id') . ' > ' . $last)
                ->group($this->db->quoteName('post_id'))
                ->order($this->db->quoteName('post_id'))
                ->setLimit(self::PURGE_POSTS);
            $rows   = $this->db->setQuery($query)->loadObjectList();
            $limits = [];

            foreach ($rows as $row) {
                $last = (int) $row->post_id;
                // A post whose latest capture is old itself keeps that one.
                $limit = min($date, substr((string) $row->latest, 0, 10));

                if (substr((string) $row->first, 0, 10) < $limit) {
                    $limits[$limit][] = $last;
                }
            }

            foreach ($limits as $limit => $postIds) {
                $limit  = (string) $limit;
                $delete = $this->db->createQuery()
                    ->delete($this->db->quoteName('#__smanlaytics_post_metrics'))
                    ->whereIn($this->db->quoteName('post_id'), $postIds)
                    ->where($this->db->quoteName('capture_date') . ' < :before')
                    ->bind(':before', $limit);
                $this->db->setQuery($delete)->execute();
                $deleted += (int) $this->db->getAffectedRows();
            }
        } while (\count($rows) === self::PURGE_POSTS);

        return $deleted;
    }

    /**
     * Deletes data whose account or post no longer exists (left behind by versions before 1.1.11).
     *
     * @return  int  Rows deleted
     */
    public function purgeOrphans(): int
    {
        $accounts = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_accounts'));
        $posts    = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__smanlaytics_posts'));
        $deleted  = 0;
        $targets  = [
            ['posts', 'account_id', $accounts],
            ['post_metrics', 'post_id', $posts],
            ['metrics_daily', 'account_id', $accounts],
            ['audience', 'account_id', $accounts],
            ['sync_jobs', 'account_id', $accounts],
        ];

        foreach ($targets as [$table, $column, $existing]) {
            // The owners are looked up first: they are few, while the tables can be large.
            $query = $this->db->createQuery()
                ->select('DISTINCT ' . $this->db->quoteName($column))
                ->from($this->db->quoteName('#__smanlaytics_' . $table))
                ->where($this->db->quoteName($column) . ' NOT IN (' . $existing . ')');

            foreach (array_chunk(array_map('intval', $this->db->setQuery($query)->loadColumn()), self::BATCH) as $ids) {
                $delete = $this->db->createQuery()
                    ->delete($this->db->quoteName('#__smanlaytics_' . $table))
                    ->whereIn($this->db->quoteName($column), $ids);
                $this->db->setQuery($delete)->execute();
                $deleted += (int) $this->db->getAffectedRows();
            }
        }

        return $deleted;
    }

    /**
     * @param   list<string>  $externalIds
     *
     * @return  array<string, int>
     */
    private function postIds(int $accountId, array $externalIds): array
    {
        $map = [];

        foreach (array_chunk(array_values(array_unique($externalIds)), self::BATCH) as $chunk) {
            $query = $this->db->createQuery()
                ->select($this->db->quoteName(['id', 'external_id']))
                ->from($this->db->quoteName('#__smanlaytics_posts'))
                ->where($this->db->quoteName('account_id') . ' = :account')
                ->whereIn($this->db->quoteName('external_id'), $chunk, ParameterType::STRING)
                ->bind(':account', $accountId, ParameterType::INTEGER);

            foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
                $map[(string) $row->external_id] = (int) $row->id;
            }
        }

        return $map;
    }

    /**
     * Deletes rows matching ($ownerColumn = $owner AND ($a, $b) IN pairs).
     *
     * @param   list<array{0: string, 1: string}>  $pairs
     */
    private function deleteKeyed(string $table, string $ownerColumn, int $owner, string $a, string $b, array $pairs): void
    {
        $conditions = [];

        foreach ($pairs as [$va, $vb]) {
            $conditions[] = '(' . $this->db->quoteName($a) . ' = ' . $this->db->quote($va)
                . ' AND ' . $this->db->quoteName($b) . ' = ' . $this->db->quote($vb) . ')';
        }

        $query = $this->db->createQuery()
            ->delete($this->db->quoteName($table))
            ->where($this->db->quoteName($ownerColumn) . ' = :owner')
            ->where('(' . implode(' OR ', $conditions) . ')')
            ->bind(':owner', $owner, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    private function number(float $value): string
    {
        // decimal(20,4): plain notation, never exponent form.
        return number_format(round($value, 4), 4, '.', '');
    }

    /**
     * Runs $work in a transaction that holds the account's row. Disconnecting an account locks the same
     * row, so no figures are written for an account that is being deleted or is gone.
     *
     * @throws  JobLostException  When the account does not exist any more.
     */
    private function inTransaction(int $accountId, callable $work): void
    {
        $this->db->transactionStart();

        try {
            if (!AccountLock::acquire($this->db, $accountId)) {
                throw new JobLostException('The account was disconnected.');
            }

            $work();
            $this->db->transactionCommit();
        } catch (\Throwable $e) {
            $this->db->transactionRollback();

            throw $e;
        }
    }
}
