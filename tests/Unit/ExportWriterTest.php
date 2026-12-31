<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Export\CsvWriter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Export\XlsxWriter;

final class ExportWriterTest extends TestCase
{
    public function testCsvQuotesTextAndKeepsNumbers(): void
    {
        $csv = CsvWriter::build([['Date', 'Value'], ['2026-01-01', 1500], ['say "hi", ok', 12.25], ['', null]]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertSame("\"Date\",\"Value\"\r\n\"2026-01-01\",1500\r\n\"say \"\"hi\"\", ok\",12.25\r\n\"\",\r\n", substr($csv, 3));
    }

    public function testCsvNeutralisesFormulas(): void
    {
        foreach (['=HYPERLINK("http://x")', '+1', '-2+3', '@SUM(A1)', "\tx", "\rx"] as $text) {
            $this->assertStringStartsWith("\"'", CsvWriter::cell($text), $text);
        }

        $this->assertSame('-5', CsvWriter::cell(-5), 'real negative numbers stay numbers');
    }

    public function testTooManyRowsForExcelAreRefusedAndLeaveNoFile(): void
    {
        $path = XlsxWriter::tempFile();

        try {
            XlsxWriter::write(['Data' => [['A'], [1], [2]]], $path, 2);
            $this->fail('Expected an exception.');
        } catch (\LengthException) {
            $this->assertCount(1, glob(\dirname($path) . '/smanlaytics-export-*') ?: [], 'only the target file is left');
        }

        touch($path, time() - 7200);
        XlsxWriter::purgeTemporaryFiles(86400);
        $this->assertFileExists($path, 'a recent export may still be running');
        XlsxWriter::purgeTemporaryFiles(3600);
        $this->assertFileDoesNotExist($path);
    }

    public function testXlsxIsAValidWorkbook(): void
    {
        $bytes = XlsxWriter::build([
            'Summary'              => [['Metric', 'Value'], ['Impressions', 1234], ['=cmd|"/c calc"!A0', 2.5]],
            'A/very:long*name?[x]' => [['A'], ['<b>&</b>']],
        ]);

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents((string) $file, $bytes);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open((string) $file) === true);

        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $sheet1   = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2   = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        unlink((string) $file);

        foreach ([$workbook, $sheet1, $sheet2] as $xml) {
            $this->assertNotFalse(simplexml_load_string($xml), 'well-formed XML');
        }

        $this->assertStringContainsString('name="Summary"', $workbook);
        $this->assertStringContainsString('name="A very long name  x"', $workbook);
        $this->assertStringContainsString('<c r="B2"><v>1234</v></c>', $sheet1);
        $this->assertStringContainsString('t="inlineStr"><is><t xml:space="preserve">=cmd|&quot;/c calc&quot;!A0</t>', $sheet1, 'text is never a formula');
        $this->assertStringNotContainsString('<f>', $sheet1);
        $this->assertStringContainsString('&lt;b&gt;&amp;&lt;/b&gt;', $sheet2);
    }
}
