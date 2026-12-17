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
     * @param   array<string, list<list<string|int|float|null>>>  $sheets  Sheet name => rows (first row: header).
     */
    public static function build(array $sheets): string
    {
        if (!$sheets) {
            $sheets = ['Sheet1' => [['']]];
        }

        $names   = [];
        $files   = [];
        $index   = 0;

        foreach ($sheets as $name => $rows) {
            $index++;
            $names[$index] = self::sheetName((string) $name, $names);
            $files[]       = ['name' => 'xl/worksheets/sheet' . $index . '.xml', 'data' => self::sheet($rows)];
        }

        $sheetEntries = '';
        $relEntries   = '';
        $typeEntries  = '';

        foreach ($names as $i => $name) {
            $sheetEntries .= '<sheet name="' . self::xml($name) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $relEntries   .= '<Relationship Id="rId' . $i . '" Type="' . self::REL . 'worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
            $typeEntries  .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="' . self::OOXML . 'worksheet+xml"/>';
        }

        $stylesId = \count($names) + 1;

        $files[] = ['name' => '[Content_Types].xml', 'data' => self::XML
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $typeEntries . '</Types>'];
        $files[] = ['name' => '_rels/.rels', 'data' => self::XML
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . self::REL . 'officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>'];
        $files[] = ['name' => 'xl/workbook.xml', 'data' => self::XML
            . '<workbook xmlns="' . self::MAIN . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetEntries . '</sheets></workbook>'];
        $files[] = ['name' => 'xl/_rels/workbook.xml.rels', 'data' => self::XML
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relEntries
            . '<Relationship Id="rId' . $stylesId . '" Type="' . self::REL . 'styles" Target="styles.xml"/>'
            . '</Relationships>'];
        $files[] = ['name' => 'xl/styles.xml', 'data' => self::XML
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>'];

        $path = tempnam(sys_get_temp_dir(), 'smx');

        if ($path === false) {
            throw new \RuntimeException('Cannot create a temporary file for the export.');
        }

        try {
            $time = time();

            if (!(new Zip())->create($path, array_map(static fn (array $f): array => $f + ['time' => $time], $files))) {
                throw new \RuntimeException('The workbook could not be written.');
            }

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    private const MAIN  = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL   = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
    private const OOXML = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';

    /**
     * @param   list<list<string|int|float|null>>  $rows
     */
    private static function sheet(array $rows): string
    {
        $data = '';

        foreach ($rows as $r => $row) {
            $rowNumber = $r + 1;
            $data     .= '<row r="' . $rowNumber . '">';

            foreach (array_values($row) as $c => $value) {
                $ref   = self::column($c) . $rowNumber;
                $style = $r === 0 ? ' s="1"' : '';

                if ((\is_int($value) || \is_float($value)) && is_finite((float) $value)) {
                    $data .= '<c r="' . $ref . '"' . $style . '><v>' . $value . '</v></c>';
                } elseif ($value !== null && $value !== '') {
                    $data .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">'
                        . self::xml((string) $value) . '</t></is></c>';
                }
            }

            $data .= '</row>';
        }

        return self::XML
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetData>' . $data . '</sheetData></worksheet>';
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
