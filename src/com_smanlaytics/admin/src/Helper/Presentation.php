<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Labels, number formats and chart colours shared by every screen and report.
 *
 * @since  0.10.0
 */
final class Presentation
{
    /**
     * Fixed chart colour slot per platform: a platform keeps its colour whatever else is shown.
     * Slots 1-8 are the validated categorical palette (see media/css/admin.css); anything else is
     * drawn in neutral grey.
     */
    private const PLATFORM_SLOTS = [
        'facebook'  => 1,
        'instagram' => 2,
        'linkedin'  => 3,
        'x'         => 4,
        'youtube'   => 5,
        'tiktok'    => 6,
        'pinterest' => 7,
        'threads'   => 8,
    ];

    /**
     * Metric keys in a sensible reading order for overviews.
     */
    public const CORE_ORDER = [
        'core.followers',
        'core.impressions',
        'core.reach',
        'core.engagements',
        'core.reactions',
        'core.comments',
        'core.shares',
        'core.saves',
        'core.video_views',
        'core.views',
        'core.watch_time_seconds',
        'core.clicks',
    ];

    /**
     * Joomla icon per normalised metric, for the tiles on the Overview.
     */
    private const METRIC_ICONS = [
        'core.followers'          => 'icon-users',
        'core.impressions'        => 'icon-eye',
        'core.reach'              => 'icon-bullhorn',
        'core.engagements'        => 'icon-star',
        'core.reactions'          => 'icon-thumbs-up',
        'core.comments'           => 'icon-comments',
        'core.shares'             => 'icon-share',
        'core.saves'              => 'icon-bookmark',
        'core.video_views'        => 'icon-video',
        'core.views'              => 'icon-eye',
        'core.watch_time_seconds' => 'icon-clock',
        'core.clicks'             => 'icon-link',
        'ads.spend'               => 'icon-tags',
    ];

    public static function metricIcon(string $key): string
    {
        return self::METRIC_ICONS[$key] ?? 'icon-chart';
    }

    public static function metricLabel(string $key): string
    {
        $constant = 'COM_SMANLAYTICS_METRIC_' . strtoupper(str_replace('.', '_', $key));
        $language = Factory::getApplication()->getLanguage();

        if ($language->hasKey($constant)) {
            return Text::_($constant);
        }

        // Platform-specific metric without a translation: "youtube.average_view_duration" → "Average view duration".
        $parts = explode('.', $key, 2);

        return ucfirst(str_replace('_', ' ', $parts[1] ?? $parts[0]));
    }

    /**
     * The platform's name for a platform-specific metric, or '' for a normalized one.
     */
    public static function metricPlatform(string $key): string
    {
        $prefix = strstr($key, '.', true);

        return $prefix === false || $prefix === 'core' || $prefix === 'ads' ? '' : PlatformCatalog::label($prefix);
    }

    public static function dimensionLabel(string $dimension): string
    {
        $constant = 'COM_SMANLAYTICS_DIMENSION_' . strtoupper((string) preg_replace('/[^a-z0-9_]/i', '_', $dimension));

        return Factory::getApplication()->getLanguage()->hasKey($constant) ? Text::_($constant) : ucfirst(str_replace('_', ' ', $dimension));
    }

    public static function platformLabel(string $provider): string
    {
        return PlatformCatalog::label($provider);
    }

    public static function platformSlot(string $provider): int
    {
        return self::PLATFORM_SLOTS[$provider] ?? 0;
    }

    /**
     * How a ratio metric is expressed: "fraction" (0.05 = 5 %), "percent" (already ×100), "seconds",
     * "milliseconds" or "number". Taken from the key, because platforms differ.
     */
    public static function ratioUnit(string $key): string
    {
        return match (true) {
            $key === 'instagram.reels_avg_watch_time' => 'milliseconds',
            str_ends_with($key, '_rate')              => 'fraction',
            str_ends_with($key, '_percentage')        => 'percent',
            str_ends_with($key, '_seconds')           => 'seconds',
            default                                   => 'number',
        };
    }

    /**
     * Formats a value for display. Ratios use their unit (see ratioUnit()).
     */
    public static function number(?float $value, string $kind = 'counter', string $key = ''): string
    {
        if ($value === null) {
            return '—';
        }

        $plain = static fn (float $v, int $decimals): string
            => number_format($v, $decimals, Text::_('DECIMALS_SEPARATOR'), Text::_('THOUSANDS_SEPARATOR'));

        if ($kind === 'ratio') {
            return match (self::ratioUnit($key)) {
                'fraction'     => self::percent($value),
                'percent'      => Text::sprintf('COM_SMANLAYTICS_UNIT_PERCENT', $plain($value, 2)),
                'seconds'      => Text::sprintf('COM_SMANLAYTICS_UNIT_SECONDS', $plain($value, 1)),
                'milliseconds' => Text::sprintf('COM_SMANLAYTICS_UNIT_SECONDS', $plain($value / 1000, 1)),
                default        => $plain($value, 2),
            };
        }

        // Daily averages of unique counts are shown as whole people.
        return $plain($value, $kind === 'unique' || abs($value - round($value)) < 0.005 ? 0 : 2);
    }

    /**
     * An amount of money with its ISO currency code; the code is left out when it is unknown.
     */
    public static function money(?float $value, string $currency): string
    {
        if ($value === null) {
            return '—';
        }

        $amount = number_format($value, 2, Text::_('DECIMALS_SEPARATOR'), Text::_('THOUSANDS_SEPARATOR'));

        return $currency !== '' ? $amount . ' ' . $currency : $amount;
    }

    public static function percent(float $ratio): string
    {
        $number = number_format($ratio * 100, 2, Text::_('DECIMALS_SEPARATOR'), Text::_('THOUSANDS_SEPARATOR'));

        return Text::sprintf('COM_SMANLAYTICS_UNIT_PERCENT', $number);
    }

    /**
     * Name of a kind of post; the platform's own name for kinds without a translation.
     */
    public static function postType(string $type): string
    {
        $key = 'COM_SMANLAYTICS_POST_TYPE_' . strtoupper($type);

        return Factory::getApplication()->getLanguage()->hasKey($key) ? Text::_($key) : $type;
    }

    /**
     * Tells screen reader users that a link opens in a new window.
     */
    public static function newWindowHint(): string
    {
        return '<span class="visually-hidden"> (' . Text::_('JBROWSERTARGET_NEW') . ')</span>';
    }

    /**
     * Signed number for growth figures.
     */
    public static function delta(float $value): string
    {
        $sign = $value > 0 ? '+' : ($value < 0 ? '−' : '');

        return $sign . self::number(abs($value));
    }

    /**
     * What a combined value means, for labels: "Total", "Latest", "Average per day".
     */
    public static function aggregateLabel(string $kind): string
    {
        return Text::_(match ($kind) {
            'gauge'  => 'COM_SMANLAYTICS_AGGREGATE_LATEST',
            'unique' => 'COM_SMANLAYTICS_AGGREGATE_DAILY_AVERAGE',
            'ratio'  => 'COM_SMANLAYTICS_AGGREGATE_RATIO',
            default  => 'COM_SMANLAYTICS_AGGREGATE_TOTAL',
        });
    }
}
