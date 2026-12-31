<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Export;

use Joomla\Archive\Zip;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Minimal Office Open XML workbook (.xlsx): one worksheet per table, inline strings, a bold
 * header row and frozen header. Built with Joomla's archive library, so no PHP extension beyond
 * zlib is needed.
 *
 * Cells are typed: numbers as numbers, everything else as text. Text is never interpreted as a
 * formula, because only inline strings are written.
 *
 * @since  0.10.0
 */
final class XlsxWriter
{
    /**
     * Rows Excel can open per worksheet.
     */
    public const MAX_ROWS = 1048576;

    private const TEMP_PREFIX = 'smanlaytics-export-';

    /**
     * @param   array<string, iterable<list<string|int|float|null>>>  $sheets  Sheet name => rows (first row: header).
     */
    public static function build(array $sheets): string
    {
        $path = self::tempFile();

        try {
            self::write($sheets, $path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Writes the workbook to a file. Worksheets are written row by row to temporary files, so large
     * exports do not have to fit in memory; they are zipped with ZipArchive where available.
     *
     * @param   array<string, iterable<list<string|int|float|null>>>  $sheets
     *
     * @throws  \LengthException  If a sheet has more rows than Excel can open.
     */
    public static function write(array $sheets, string $path, int $maxRows = self::MAX_ROWS): void
    {
        if (!$sheets) {
            $sheets = ['Sheet1' => [['']]];
        }

        $names      = [];
        $sheetFiles = [];
        $index      = 0;

        try {
            foreach ($sheets as $name => $rows) {
                $index++;
                $names[$index]      = self::sheetName((string) $name, $names);
                $sheetFiles[$index] = self::tempFile();
                self::writeSheet($rows, $sheetFiles[$index], $maxRows);
            }

            $parts = self::parts($names);

            if (class_exists(\ZipArchive::class)) {
                $zip = new \ZipArchive();

                if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                    throw new \RuntimeException('The workbook could not be written.');
                }

                foreach ($parts as $name => $data) {
                    $zip->addFromString($name, $data);
                }

                foreach ($sheetFiles as $i => $file) {
                    $zip->addFile($file, 'xl/worksheets/sheet' . $i . '.xml');
                }

                if (!$zip->close()) {
                    throw new \RuntimeException('The workbook could not be written.');
                }

                return;
            }

            $time  = time();
            $files = [];

            foreach ($sheetFiles as $i => $file) {
                $files[] = ['name' => 'xl/worksheets/sheet' . $i . '.xml', 'data' => (string) file_get_contents($file), 'time' => $time];
            }

            foreach ($parts as $name => $data) {
                $files[] = ['name' => $name, 'data' => $data, 'time' => $time];
            }

            if (!(new Zip())->create($path, $files)) {
                throw new \RuntimeException('The workbook could not be written.');
            }
        } finally {
            foreach ($sheetFiles as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * The package parts other than the worksheets.
     *
     * @param   array<int, string>  $names
     *
     * @return  array<string, string>
     */
    private static function parts(array $names): array
    {
        $sheetEntries = '';
        $relEntries   = '';
        $typeEntries  = '';

        foreach ($names as $i => $name) {
            $sheetEntries .= '<sheet name="' . self::xml($name) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $relEntries   .= '<Relationship Id="rId' . $i . '" Type="' . self::REL . 'worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
            $typeEntries  .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="' . self::OOXML . 'worksheet+xml"/>';
        }

        $stylesId = \count($names) + 1;

        return [
            '[Content_Types].xml' => self::XML
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="' . self::OOXML . 'sheet.main+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="' . self::OOXML . 'styles+xml"/>'
                . $typeEntries . '</Types>',
            '_rels/.rels' => self::XML
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . self::REL . 'officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => self::XML
                . '<workbook xmlns="' . self::MAIN . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets>' . $sheetEntries . '</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => self::XML
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relEntries
                . '<Relationship Id="rId' . $stylesId . '" Type="' . self::REL . 'styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => self::XML
                . '<styleSheet xmlns="' . self::MAIN . '">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>',
        ];
    }

    /**
     * Deletes export files that a cancelled request left behind.
     */
    public static function purgeTemporaryFiles(int $olderThanSeconds = 86400): void
    {
        foreach (glob(sys_get_temp_dir() . '/' . self::TEMP_PREFIX . '*') ?: [] as $file) {
            if (is_file($file) && (int) @filemtime($file) < time() - $olderThanSeconds) {
                @unlink($file);
            }
        }
    }

    public static function tempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), self::TEMP_PREFIX);

        if ($path === false) {
            throw new \RuntimeException('Cannot create a temporary file for the export.');
        }

        return $path;
    }

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    private const MAIN  = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL   = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
    private const OOXML = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';

    /**
     * @param   iterable<list<string|int|float|null>>  $rows
     */
    private static function writeSheet(iterable $rows, string $file, int $maxRows): void
    {
        $out = fopen($file, 'wb');

        if ($out === false) {
            throw new \RuntimeException('Cannot write a temporary worksheet.');
        }

        fwrite($out, self::XML . '<worksheet xmlns="' . self::MAIN . '">'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>');

        $r = 0;

        foreach ($rows as $row) {
            $rowNumber = ++$r;

            if ($rowNumber > $maxRows) {
                fclose($out);

                throw new \LengthException('The worksheet has more rows than Excel can open.');
            }

            $data      = '<row r="' . $rowNumber . '">';

            foreach (array_values($row) as $c => $value) {
                $ref   = self::column($c) . $rowNumber;
                $style = $rowNumber === 1 ? ' s="1"' : '';

                if ((\is_int($value) || \is_float($value)) && is_finite((float) $value)) {
                    $data .= '<c r="' . $ref . '"' . $style . '><v>' . $value . '</v></c>';
                } elseif ($value !== null && $value !== '') {
                    $data .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">'
                        . self::xml((string) $value) . '</t></is></c>';
                }
            }

            fwrite($out, $data . '</row>');
        }

        fwrite($out, '</sheetData></worksheet>');
        fclose($out);
    }

    /**
     * Column letters for a zero-based index: 0 → A, 26 → AA.
     */
    private static function column(int $index): string
    {
        $name = '';

        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = \chr(65 + (($n - 1) % 26)) . $name;
        }

        return $name;
    }

    /**
     * Escapes text and drops characters XML 1.0 does not allow.
     */
    private static function xml(string $text): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * Excel sheet names: at most 31 characters, none of []:*?/\, unique.
     *
     * @param   array<int, string>  $taken
     */
    private static function sheetName(string $name, array $taken): string
    {
        $name = trim((string) preg_replace('/[\[\]:*?\/\\\\]/', ' ', $name)) ?: 'Sheet';
        $base = mb_substr($name, 0, 31);
        $name = $base;

        for ($i = 2; \in_array($name, $taken, true); $i++) {
            $name = mb_substr($base, 0, 28) . ' ' . $i;
        }

        return $name;
    }
}
