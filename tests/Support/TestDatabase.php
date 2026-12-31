<?php

/**
 * The component's tables in an in-memory SQLite database.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Support;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;

/**
 * Built from the real MySQL install script, so the tests use the shipped columns and keys. Row locks and
 * MySQL's or PostgreSQL's own behaviour are covered by the browser suites, not here.
 */
final class TestDatabase
{
    public static function create(): SqliteDriver
    {
        $db = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 't_']);

        foreach (explode(';', (string) file_get_contents(\dirname(__DIR__, 2) . '/src/com_smanlaytics/admin/sql/install.mysql.utf8.sql')) as $sql) {
            if (!preg_match('/CREATE TABLE.*\)/s', $sql, $match)) {
                continue;
            }

            $sql = (string) preg_replace('/\) ENGINE=.*$/s', ')', $match[0]);
            $sql = (string) preg_replace('/`id` (?:big)?int unsigned NOT NULL AUTO_INCREMENT/', '`id` INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
            $sql = (string) preg_replace('/,\s*PRIMARY KEY \(`id`\)/', '', $sql);
            $sql = (string) preg_replace('/,\s*KEY `\w+` \([^)]*\)/', '', $sql);
            $sql = (string) preg_replace('/UNIQUE KEY `\w+`/', 'UNIQUE', $sql);
            $sql = (string) preg_replace("/ COMMENT '[^']*'/", '', $sql);
            $sql = str_replace(' CHARACTER SET utf8mb4 COLLATE utf8mb4_bin', '', $sql);
            $db->setQuery(str_replace(' unsigned', '', $sql))->execute();
        }

        return $db;
    }

    /**
     * @param   array<string, mixed>  $values
     */
    public static function insert(DatabaseInterface $db, string $table, array $values): int
    {
        $row = (object) $values;
        $db->insertObject('#__smanlaytics_' . $table, $row);

        return (int) $db->insertid();
    }

    /**
     * @param   array<string, mixed>  $values
     */
    public static function account(DatabaseInterface $db, int $id, array $values = []): void
    {
        self::insert($db, 'accounts', $values + [
            'id'                    => $id,
            'connection_id'         => 1,
            'provider'              => 'fake',
            'network'               => 'fake',
            'external_id'           => 'ext-' . $id,
            'name'                  => 'Account ' . $id,
            'status'                => 'active',
            'state'                 => 1,
            'timezone'              => 'UTC',
            'sync_interval_minutes' => 60,
            'params'                => '{}',
            'created'               => '2026-01-01 00:00:00',
            'modified'              => '2026-01-01 00:00:00',
        ]);
    }

    public static function value(DatabaseInterface $db, string $sql): mixed
    {
        return $db->setQuery($sql)->loadResult();
    }
}
