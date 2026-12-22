<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Advertising (paid) figures, and organic and paid figures side by side per platform.
 *
 * Rules:
 * - organic and paid values are never added together here;
 * - money is only added within one currency;
 * - CTR, CPC and CPM are calculated from sums, over the accounts that report both parts, never
 *   averaged from daily or per-account rates.
 *
 * @since  1.1.0
 */
final class AdvertisingService
{
    /**
     * Metrics compared between organic and paid.
     */
    public const COMPARED = ['core.impressions', 'core.clicks', 'core.engagements', 'core.video_views'];

    private const ADS = ['core.impressions', 'core.clicks', 'ads.spend', 'ads.conversions', 'ads.conversion_value'];

    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    /**
     * The same selection with paid data, whatever the "include paid data" setting is.
     */
    public static function withPaid(AnalyticsFilter $filter): AnalyticsFilter
    {
        return new AnalyticsFilter($filter->start, $filter->end, $filter->providers, $filter->accountIds, true, $filter->preset);
    }

    /**
     * Organic and paid totals per platform. A metric no account reports is missing, not 0.
     *
     * @return  array<string, array{organic: array<string, float>, paid: array<string, float>}>
     */
    public function byPlatform(AnalyticsFilter $filter): array
    {
        $filter   = self::withPaid($filter);
        $accounts = $this->analytics->accounts($filter);
        $result   = [];

        foreach ($this->analytics->perAccount($filter, self::COMPARED) as $id => $metrics) {
            if (!isset($accounts[$id])) {
                continue;
            }

            foreach ($metrics as $key => $m) {
                if ($m['kind'] !== 'counter') {
                    continue;
                }

                $platform = $accounts[$id]['provider'];
                $side     = $m['origin'] === 'paid' ? 'paid' : 'organic';
                $result[$platform] ??= ['organic' => [], 'paid' => []];
                $result[$platform][$side][$key] = ($result[$platform][$side][$key] ?? 0.0) + $m['value'];
            }
        }

        ksort($result);

        return $result;
    }

    /**
     * Figures of each ad account in the period.
     *
     * @return  list<array{id: int, name: string, provider: string, currency: string, metrics: array<string, float>,
     *                     ctr: float|null, cpc: float|null, cpm: float|null}>
     */
    public function byAccount(AnalyticsFilter $filter): array
    {
        $filter   = self::withPaid($filter);
        $accounts = $this->analytics->accounts($filter);
        $rows     = [];

        foreach ($this->analytics->perAccount($filter, self::ADS) as $id => $metrics) {
            $paid = array_filter($metrics, static fn (array $m): bool => $m['origin'] === 'paid' && $m['kind'] === 'counter');

            if (!$paid || !isset($accounts[$id])) {
                continue;
            }

            $values = array_map(static fn (array $m): float => $m['value'], $paid);
            $rows[] = [
                'id'       => $id,
                'name'     => $accounts[$id]['name'],
                'provider' => $accounts[$id]['provider'],
                'currency' => $accounts[$id]['currency'],
                'metrics'  => $values,
            ] + self::rates($values);
        }

        return $rows;
    }

    /**
     * Totals per currency, largest spend first. Accounts with an unknown currency are kept apart.
     *
     * @return  array<string, array{accounts: int, metrics: array<string, float>, ctr: float|null, cpc: float|null, cpm: float|null}>
     */
    public function byCurrency(AnalyticsFilter $filter): array
    {
        $result = [];

        foreach ($this->byAccount($filter) as $row) {
            if (!isset($row['metrics']['ads.spend'])) {
                continue;
            }

            $group = $row['currency'] !== '' ? $row['currency'] : '#' . $row['id'];
            $result[$group] ??= ['accounts' => 0, 'metrics' => [], 'pairs' => []];
            $result[$group]['accounts']++;

            foreach ($row['metrics'] as $key => $value) {
                $result[$group]['metrics'][$key] = ($result[$group]['metrics'][$key] ?? 0.0) + $value;
            }

            // Numerator and denominator of each rate, only from accounts that report both.
            foreach (self::PAIRS as $rate => [$top, $bottom]) {
                if (isset($row['metrics'][$top], $row['metrics'][$bottom])) {
                    $result[$group]['pairs'][$rate][0] = ($result[$group]['pairs'][$rate][0] ?? 0.0) + $row['metrics'][$top];
                    $result[$group]['pairs'][$rate][1] = ($result[$group]['pairs'][$rate][1] ?? 0.0) + $row['metrics'][$bottom];
                }
            }
        }

        $totals = [];

        foreach ($result as $group => $r) {
            $rate = static fn (string $name): ?float => self::divide(
                $r['pairs'][$name][0] ?? null,
                $r['pairs'][$name][1] ?? null,
                $name === 'cpm' ? 1000 : 1
            );

            $totals[$group] = [
                'accounts' => $r['accounts'],
                'metrics'  => $r['metrics'],
                'ctr'      => $rate('ctr'),
                'cpc'      => $rate('cpc'),
                'cpm'      => $rate('cpm'),
            ];
        }

        uasort($totals, static fn (array $a, array $b): int => ($b['metrics']['ads.spend'] ?? 0) <=> ($a['metrics']['ads.spend'] ?? 0));

        return $totals;
    }

    /**
     * Each rate as [numerator, denominator].
     */
    private const PAIRS = [
        'ctr' => ['core.clicks', 'core.impressions'],
        'cpc' => ['ads.spend', 'core.clicks'],
        'cpm' => ['ads.spend', 'core.impressions'],
    ];

    /**
     * Click-through rate, cost per click and cost per 1,000 impressions of one set of values.
     *
     * @param   array<string, float>  $values
     *
     * @return  array{ctr: float|null, cpc: float|null, cpm: float|null}
     */
    public static function rates(array $values): array
    {
        return [
            'ctr' => self::divide($values['core.clicks'] ?? null, $values['core.impressions'] ?? null),
            'cpc' => self::divide($values['ads.spend'] ?? null, $values['core.clicks'] ?? null),
            'cpm' => self::divide($values['ads.spend'] ?? null, $values['core.impressions'] ?? null, 1000),
        ];
    }

    private static function divide(?float $top, ?float $bottom, int $factor = 1): ?float
    {
        return $top === null || $bottom === null || $bottom <= 0.0 ? null : $top / $bottom * $factor;
    }
}
