<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Reads lists and times from platform responses. Entries that are not in the documented form are left out,
 * so one malformed entry does not stop a synchronisation.
 *
 * @since  1.1.12
 */
final class ResponseData
{
    /**
     * The entries of a list that are objects and have an ID.
     *
     * @return  list<array<string, mixed>>
     */
    public static function rows(mixed $list, string $idKey = 'id'): array
    {
        if (!\is_array($list)) {
            return [];
        }

        return array_values(array_filter(
            $list,
            static fn (mixed $row): bool => \is_array($row) && \is_scalar($row[$idKey] ?? null) && (string) $row[$idKey] !== ''
        ));
    }

    /**
     * A time given as text (ISO 8601); null when it is missing or cannot be read.
     */
    public static function time(mixed $value, ?\DateTimeZone $timezone = null): ?\DateTimeImmutable
    {
        if (!\is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value, $timezone);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * A Unix time in seconds, or in milliseconds with $divisor 1000; null when it is missing or not a number.
     */
    public static function unixTime(mixed $value, int $divisor = 1): ?\DateTimeImmutable
    {
        return is_numeric($value) && (int) $value > 0 ? new \DateTimeImmutable('@' . intdiv((int) $value, $divisor)) : null;
    }
}
