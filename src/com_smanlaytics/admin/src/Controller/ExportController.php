<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Controller;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\ComponentTrait;
use Smanlaytics\Component\Smanlaytics\Administrator\Helper\FilterState;
use Smanlaytics\Component\Smanlaytics\Administrator\Model\ReportModel;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\ReportBuilder;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Export\CsvWriter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Export\XlsxWriter;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Downloads analytics as CSV or Excel (permission "Export Reports"). Requests carry the form token,
 * so a download cannot be triggered from another site.
 *
 * @since  0.10.0
 */
class ExportController extends BaseController
{
    use ComponentTrait;
    use NoDisplayTrait;

    private const CSV  = 'text/csv; charset=utf-8';
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * Every stored value for the current analytics filter (long format), plus a summary sheet in Excel.
     */
    public function data(): void
    {
        $this->guard();

        $app = $this->app;

        if (!$app instanceof CMSApplication) {
            throw new \RuntimeException('Exports need the administrator application.');
        }

        $filter  = FilterState::fromRequest($app);
        $builder = new ReportBuilder($this->smanlaytics()->getAnalyticsService());
        $daily   = $builder->dailyLong($filter);
        $name    = 'smanlaytics-data-' . $filter->startDate() . '-' . $filter->endDate();

        if ($this->format() === 'xlsx') {
            $sections = array_merge($builder->build('overview', $filter), [$daily]);

            try {
                $this->sendWorkbook($name . '.xlsx', $sections);
            } catch (\LengthException) {
                $this->setRedirect(
                    Route::_('index.php?option=com_smanlaytics&view=analytics', false),
                    Text::_('COM_SMANLAYTICS_EXPORT_TOO_LARGE'),
                    'warning'
                );
            }

            return;
        }

        // Runs the query, so that a database error is shown as an error and not as an incomplete file.
        if ($daily['rows'] instanceof \Generator) {
            $daily['rows']->valid();
        }

        $this->sendHeaders($name . '.csv', self::CSV, null);
        $out = fopen('php://output', 'wb');

        if ($out === false) {
            throw new \RuntimeException('Cannot write the export.');
        }

        CsvWriter::stream($this->withHead($daily), $out);
        fclose($out);
        $this->app->close();
    }

    /**
     * A saved report as CSV (its tables one after another) or Excel (one sheet per table).
     */
    public function report(): void
    {
        $this->guard();

        $id     = $this->input->getInt('id');
        $report = $this->loadReport($id);

        if ($report === null) {
            throw new \RuntimeException(Text::_('COM_SMANLAYTICS_REPORT_NOT_FOUND'), 404);
        }

        $filter   = $this->reportFilter($report);
        $builder  = new ReportBuilder($this->smanlaytics()->getAnalyticsService());
        $sections = $builder->build((string) $report->report_type, $filter);
        $slug     = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $report->title)), '-') ?: 'report';
        $name     = 'smanlaytics-' . $slug . '-' . $filter->startDate() . '-' . $filter->endDate();

        if ($this->format() === 'xlsx') {
            $this->sendWorkbook($name . '.xlsx', $sections);

            return;
        }

        $rows = [[(string) $report->title], [Text::sprintf('COM_SMANLAYTICS_REPORT_RANGE', $filter->startDate(), $filter->endDate())]];

        foreach ($sections as $section) {
            $rows[] = [];
            $rows[] = [$section['title']];
            $rows[] = $section['head'];
            array_push($rows, ...$section['rows']);
        }

        $this->send($name . '.csv', CsvWriter::build($rows), self::CSV);
    }

    /**
     * The filter of a saved report, in the administrator's time zone.
     */
    private function reportFilter(object $report): AnalyticsFilter
    {
        $config = json_decode((string) $report->config, true);
        $app    = $this->app;

        return ReportBuilder::filterFor(
            (string) $report->period,
            \is_array($config) ? $config : [],
            $app instanceof CMSApplication ? FilterState::timezone($app) : new \DateTimeZone('UTC')
        );
    }

    private function guard(): void
    {
        $this->checkToken('get');

        if (!$this->app->getIdentity()->authorise('smanlaytics.report.export', 'com_smanlaytics')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    private function format(): string
    {
        return $this->input->getCmd('type') === 'xlsx' ? 'xlsx' : 'csv';
    }

    private function loadReport(int $id): ?object
    {
        $model = $this->getModel('Report', 'Administrator', ['ignore_request' => true]);

        return $model instanceof ReportModel ? $model->find($id) : null;
    }

    /**
     * @param   array{head: list<string>, rows: iterable<list<string|int|float|null>>}  $section
     *
     * @return  \Generator<int, list<string|int|float|null>>
     */
    private function withHead(array $section): \Generator
    {
        yield $section['head'];
        yield from $section['rows'];
    }

    /**
     * Writes the workbook to a temporary file and sends it.
     *
     * @param   list<array{title: string, head: list<string>, rows: iterable<list<string|int|float|null>>}>  $sections
     */
    private function sendWorkbook(string $filename, array $sections): void
    {
        $sheets = [];

        foreach ($sections as $section) {
            $title = $section['title'];

            while (isset($sheets[$title])) {
                $title .= ' ';
            }

            $sheets[$title] = $this->withHead($section);
        }

        $path = XlsxWriter::tempFile();

        try {
            XlsxWriter::write($sheets, $path);
            $this->sendHeaders($filename, self::XLSX, (int) filesize($path));
            readfile($path);
        } finally {
            @unlink($path);
        }

        $this->app->close();
    }

    private function send(string $filename, string $body, string $type): void
    {
        $this->sendHeaders($filename, $type, \strlen($body));
        echo $body;
        $this->app->close();
    }

    /**
     * The file name is built from fixed text, dates and [a-z0-9-] only, so it cannot break the header.
     */
    private function sendHeaders(string $filename, string $type, ?int $length): void
    {
        $app = $this->app;

        if (!$app instanceof CMSApplication) {
            throw new \RuntimeException('Exports need the administrator application.');
        }

        $app->setHeader('Content-Type', $type, true);
        $app->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"', true);

        if ($length !== null) {
            $app->setHeader('Content-Length', (string) $length, true);
        }

        $app->setHeader('Cache-Control', 'no-store, private', true);
        $app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $app->sendHeaders();

        // Send rows as they are produced instead of collecting them in output buffers.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }
}
