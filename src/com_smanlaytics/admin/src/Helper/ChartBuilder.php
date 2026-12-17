<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Helper;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Turns analytics results into the display data of layouts/chart.php: the chart definition for
 * media/js/charts.js and the same numbers as a table.
 *
 * @since  0.10.0
 */
final class ChartBuilder
{
    /**
     * Line chart of a daily series (AnalyticsService::series()).
     *
     * @param   array{dates: list<string>, kind: string,
     *                series: array<string, array{label: string, provider: string, values: list<float|null>}>}  $series
     *
     * @return  array{id: string, title: string, note?: string, spec: array<string, mixed>,
     *                 table: array{head: list<string>, rows: list<list<string>>}}
     */
    public static function line(string $id, string $title, array $series, string $note = '', string $key = ''): array
    {
        $labels   = array_map(static fn (string $d): string => HTMLHelper::_('date', $d, Text::_('DATE_FORMAT_LC4'), false), $series['dates']);
        $datasets = [];
        $head     = [Text::_('COM_SMANLAYTICS_HEADING_DATE')];
        $percent  = $series['kind'] === 'ratio' && Presentation::ratioUnit($key) === 'fraction';

        foreach ($series['series'] as $group => $s) {
            $isPlatform = $s['provider'] !== '' && $s['label'] === $s['provider'];
            $name       = $group === 'total' ? $title : ($isPlatform ? Presentation::platformLabel($s['provider']) : $s['label']);
            $datasets[] = [
                'label' => $name,
                'slot'  => $group === 'total' ? 1 : Presentation::platformSlot($s['provider']),
                'data'  => $s['values'],
            ];
            $head[] = $name;
        }

        // Several accounts of one platform share its colour; give them the next free slots instead,
        // in a fixed order, so lines stay distinguishable.
        if (\count($datasets) > 1 && \count(array_unique(array_column($datasets, 'slot'))) < \count($datasets)) {
            foreach ($datasets as $i => &$d) {
                $d['slot'] = $i < 8 ? $i + 1 : 0;
            }
            unset($d);
        }

        $rows = [];

        foreach ($series['dates'] as $i => $date) {
            $row = [$labels[$i]];

            foreach ($series['series'] as $s) {
                $row[] = Presentation::number($s['values'][$i], $series['kind'], $key);
            }

            $rows[] = $row;
        }

        return [
            'id'    => $id,
            'title' => $title,
            'note'  => $note,
            'spec'  => ['type' => 'line', 'labels' => $labels, 'datasets' => $datasets, 'percent' => $percent],
            'table' => ['head' => $head, 'rows' => $rows],
        ];
    }

    /**
     * Horizontal bar chart comparing platforms (AnalyticsService::byPlatform()). One series: every
     * bar has its platform's colour, and each bar is labelled on the axis.
     *
     * @param   array<string, array{value: float, accounts: int}>  $byPlatform
     *
     * @return  array{id: string, title: string, note?: string, spec: array<string, mixed>,
     *                 table: array{head: list<string>, rows: list<list<string>>}}
     */
    public static function platformBars(string $id, string $title, array $byPlatform, string $kind, string $note = ''): array
    {
        $labels = [];
        $values = [];
        $rows   = [];

        foreach ($byPlatform as $provider => $entry) {
            $labels[] = Presentation::platformLabel($provider);
            $values[] = $entry['value'];
            $rows[]   = [Presentation::platformLabel($provider), Presentation::number($entry['value'], $kind), (string) $entry['accounts']];
        }

        return [
            'id'    => $id,
            'title' => $title,
            'note'  => $note,
            'spec'  => [
                'type'       => 'bar',
                'horizontal' => true,
                'labels'     => $labels,
                'datasets'   => [['label' => $title, 'slot' => 1, 'data' => $values]],
            ],
            'table' => [
                'head' => [
                    Text::_('COM_SMANLAYTICS_HEADING_PLATFORM'),
                    Presentation::aggregateLabel($kind),
                    Text::_('COM_SMANLAYTICS_HEADING_ACCOUNTS'),
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * Horizontal bars for one breakdown (for example followers by country), largest first.
     *
     * @param   array<string, float>  $values  Label => value
     *
     * @return  array{id: string, title: string, note?: string, spec: array<string, mixed>,
     *                 table: array{head: list<string>, rows: list<list<string>>}}
     */
    public static function breakdown(string $id, string $title, array $values, int $slot, string $valueLabel, int $limit = 10): array
    {
        arsort($values);
        $shown = \array_slice($values, 0, $limit, true);
        $rest  = \array_slice($values, $limit, null, true);

        if ($rest) {
            $shown[Text::_('COM_SMANLAYTICS_OTHER')] = array_sum($rest);
        }

        $rows = [];

        foreach ($values as $label => $value) {
            $rows[] = [(string) $label, Presentation::number($value)];
        }

        return [
            'id'    => $id,
            'title' => $title,
            'spec'  => [
                'type'       => 'bar',
                'horizontal' => true,
                'labels'     => array_map('strval', array_keys($shown)),
                'datasets'   => [['label' => $valueLabel, 'slot' => $slot, 'data' => array_values($shown)]],
            ],
            'table' => ['head' => [$title, $valueLabel], 'rows' => $rows],
        ];
    }
}
