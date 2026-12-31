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
use Joomla\CMS\Plugin\PluginHelper;
use Smanlaytics\Component\Smanlaytics\Administrator\Extension\SmanlayticsComponent;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Static description of the platforms this package plans to support.
 *
 * This is descriptive metadata only (names, official API, data origin). The actual
 * capabilities of a platform are declared at runtime by its provider plugin in the
 * "smanlaytics" plugin group; a platform without an enabled plugin is shown as
 * "not installed" and never as connected.
 *
 * @since  0.2.0
 */
final class PlatformCatalog
{
    /**
     * "ads" names the social platform an advertising connection belongs to ("meta" covers several).
     *
     * @var array<string, array{label: string, api: string, origin: string, docs: string, ads?: string}>
     */
    private const PLATFORMS = [
        'facebook' => [
            'label'  => 'Facebook Pages',
            'api'    => 'Meta Graph API',
            'origin' => 'organic',
            'docs'   => 'https://developers.facebook.com/docs/graph-api/',
        ],
        'instagram' => [
            'label'  => 'Instagram (Professional)',
            'api'    => 'Instagram Graph API',
            'origin' => 'organic',
            'docs'   => 'https://developers.facebook.com/docs/instagram-platform/',
        ],
        'metaads' => [
            'label'  => 'Facebook and Instagram (Meta Ads)',
            'api'    => 'Meta Marketing API',
            'origin' => 'paid',
            'docs'   => 'https://developers.facebook.com/documentation/ads-commerce/marketing-api',
            'ads'    => 'meta',
        ],
        'linkedin' => [
            'label'  => 'LinkedIn Pages',
            'api'    => 'LinkedIn Community Management API',
            'origin' => 'organic',
            'docs'   => 'https://learn.microsoft.com/en-us/linkedin/marketing/',
        ],
        'linkedinads' => [
            'label'  => 'LinkedIn (Ads)',
            'api'    => 'LinkedIn Advertising API',
            'origin' => 'paid',
            'docs'   => 'https://learn.microsoft.com/en-us/linkedin/marketing/integrations/ads-reporting/ads-reporting',
            'ads'    => 'linkedin',
        ],
        'x' => [
            'label'  => 'X (Twitter)',
            'api'    => 'X API v2',
            'origin' => 'organic',
            'docs'   => 'https://docs.x.com/x-api/introduction',
        ],
        'xads' => [
            'label'  => 'X (Ads)',
            'api'    => 'X Ads API',
            'origin' => 'paid',
            'docs'   => 'https://docs.x.com/x-ads-api/introduction',
            'ads'    => 'x',
        ],
        'youtube' => [
            'label'  => 'YouTube',
            'api'    => 'YouTube Data API v3 / YouTube Analytics API',
            'origin' => 'organic',
            'docs'   => 'https://developers.google.com/youtube/analytics',
        ],
        'googleads' => [
            'label'  => 'YouTube (Google Ads)',
            'api'    => 'Google Ads API',
            'origin' => 'paid',
            'docs'   => 'https://developers.google.com/google-ads/api/docs/start',
            'ads'    => 'youtube',
        ],
        'tiktok' => [
            'label'  => 'TikTok',
            'api'    => 'TikTok for Developers / TikTok API for Business',
            'origin' => 'organic',
            'docs'   => 'https://developers.tiktok.com/',
        ],
        'tiktokads' => [
            'label'  => 'TikTok (Ads)',
            'api'    => 'TikTok API for Business',
            'origin' => 'paid',
            'docs'   => 'https://business-api.tiktok.com/portal/docs',
            'ads'    => 'tiktok',
        ],
        'pinterest' => [
            'label'  => 'Pinterest',
            'api'    => 'Pinterest API v5',
            'origin' => 'organic',
            'docs'   => 'https://developers.pinterest.com/docs/api/v5/',
        ],
        'pinterestads' => [
            'label'  => 'Pinterest (Ads)',
            'api'    => 'Pinterest API v5',
            'origin' => 'paid',
            'docs'   => 'https://developers.pinterest.com/docs/analytics-and-reports/ads-reporting/',
            'ads'    => 'pinterest',
        ],
        'snapchat' => [
            'label'  => 'Snapchat (Ads)',
            'api'    => 'Snapchat Marketing API',
            'origin' => 'paid',
            'docs'   => 'https://developers.snap.com/api/marketing-api/Ads-API/introduction',
        ],
        'threads' => [
            'label'  => 'Threads',
            'api'    => 'Threads API',
            'origin' => 'organic',
            'docs'   => 'https://developers.facebook.com/docs/threads/',
        ],
    ];

    /**
     * The bundled platforms, followed by those of enabled third-party provider plugins.
     *
     * @return  array<string, array{label: string, api: string, origin: string, docs: string, ads?: string}>
     */
    public static function all(): array
    {
        $platforms = self::PLATFORMS;

        foreach (self::providers() as $key => $provider) {
            $capabilities = $provider->getCapabilities();
            $platforms[$key] ??= [
                'label'  => $provider->getName(),
                'api'    => '',
                'origin' => $capabilities->dataOrigin,
                'docs'   => $capabilities->documentationUrl,
            ];
        }

        return $platforms;
    }

    /**
     * Providers of the enabled plugins; none when the component cannot be booted.
     *
     * @return  array<string, ProviderInterface>
     */
    private static function providers(): array
    {
        try {
            $component = Factory::getApplication()->bootComponent('com_smanlaytics');

            return $component instanceof SmanlayticsComponent ? $component->getProviderRegistry()->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Days for which a platform's terms allow its figures to be stored, for the platforms that limit it.
     * Repeats Capabilities::$maxStorageDays, so the limit also holds while the plugin is disabled.
     */
    private const STORAGE_LIMITS = ['linkedin' => 365, 'linkedinads' => 365];

    /**
     * @return array<string, int>
     */
    public static function storageLimits(): array
    {
        return self::STORAGE_LIMITS;
    }

    /**
     * Brand icon of a platform, from the Font Awesome brand icons that Joomla ships.
     */
    private const ICONS = [
        'facebook'     => 'fa-facebook',
        'instagram'    => 'fa-instagram',
        'metaads'      => 'fa-meta',
        'linkedin'     => 'fa-linkedin',
        'linkedinads'  => 'fa-linkedin',
        'x'            => 'fa-x-twitter',
        'xads'         => 'fa-x-twitter',
        'youtube'      => 'fa-youtube',
        'googleads'    => 'fa-google',
        'tiktok'       => 'fa-tiktok',
        'tiktokads'    => 'fa-tiktok',
        'pinterest'    => 'fa-pinterest',
        'pinterestads' => 'fa-pinterest',
        'snapchat'     => 'fa-snapchat',
        'threads'      => 'fa-threads',
    ];

    /**
     * An icon element for the platform (decorative: always shown next to the platform's name).
     */
    public static function icon(string $key): string
    {
        $class = isset(self::ICONS[$key]) ? 'fa-brands ' . self::ICONS[$key] : 'icon-plug';

        return '<span class="' . $class . ' fa-fw smanlaytics-brand" aria-hidden="true"></span>';
    }

    public static function has(string $key): bool
    {
        return isset(self::PLATFORMS[$key]);
    }

    /**
     * Human-readable platform label; falls back to the raw key for platforms added by third-party plugins.
     */
    public static function label(string $key): string
    {
        if (isset(self::PLATFORMS[$key])) {
            return self::PLATFORMS[$key]['label'];
        }

        // Platforms added by third-party plugins: use the name their provider declares.
        $provider = self::providers()[$key] ?? null;

        return $provider !== null ? $provider->getName() : $key;
    }

    /**
     * Whether the provider plugin for a platform is installed and enabled.
     */
    public static function isPluginEnabled(string $key): bool
    {
        return PluginHelper::isEnabled('smanlaytics', $key) || isset(self::providers()[$key]);
    }
}
