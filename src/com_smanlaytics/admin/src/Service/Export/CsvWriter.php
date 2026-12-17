<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Export;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * CSV (RFC 4180) with a UTF-8 byte order mark, so spreadsheet programs detect the encoding.
 *
 * Text that a spreadsheet would run as a formula (starting with =, +, -, @, tab or carriage
 * return) is prefixed with an apostrophe. Platform-supplied text such as post titles is not
 * trusted. Numbers are written as numbers.
 *
 * @since  0.10.0
 */
final class CsvWriter
{
    /**
     * @param   list<list<string|int|float|null>>  $rows  The first row is the header.
     */
    public static function build(array $rows): string
    {
        $out = "\xEF\xBB\xBF";

        foreach ($rows as $row) {
            $out .= implode(',', array_map([self::class, 'cell'], $row)) . "\r\n";
        }

        return $out;
    }

    public static function cell(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (\is_int($value) || \is_float($value)) {
            return is_finite((float) $value) ? rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.') : '';
        }

        if ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
            $value = "'" . $value;
        }

        return '"' . str_replace('"', '""', $value) . '"';
    }
}
