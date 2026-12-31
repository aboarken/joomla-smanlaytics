<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * What a provider supports. Metric declarations are added with the analytics engine.
 *
 * @since  0.3.0
 */
final class Capabilities
{
    public const ORIGIN_ORGANIC = 'organic';
    public const ORIGIN_PAID    = 'paid';

    /**
     * @param   list<string>  $scopes        OAuth scopes requested on connect (shown to administrators).
     * @param   bool          $experimental        True until the integration has passed validation against the real platform API.
     * @param   int           $refreshLeadSeconds  How long before expiry an access token is refreshed. Platforms whose tokens can
     *                                             only be refreshed while still valid (e.g. 60-day Meta tokens) need days, not seconds.
     * @param   bool          $refreshesWithAccessToken  The platform refreshes a still-valid access token itself, without a refresh token.
     * @param   int           $refetchDays  Recent days the platform still revises, if more than the "Re-fetch Recent Days" option.
     * @param   int           $maxStorageDays  Days the platform's terms allow its figures to be kept; older ones are deleted by the
     *                                         cleanup task. 0 = no limit.
     * @param   int           $maxRangeDays  Read and store daily figures in steps of this many days, for platforms that need many
     *                                       requests per day of data. An interrupted run then continues where it stopped. 0 = all at once.
     * @param   bool          $staticRedirectUri  The platform does not accept a redirect URI with a query string.
     * @param   string        $apiSupportedUntil  First day (YYYY-MM-DD) from which the platform may switch off the API version in
     *                                            use, for platforms that publish it. Diagnostics warns ahead of it. '' = not known.
     */
    public function __construct(
        public readonly string $dataOrigin = self::ORIGIN_ORGANIC,
        public readonly array $scopes = [],
        public readonly bool $supportsRefresh = true,
        public readonly bool $supportsRevoke = false,
        public readonly string $documentationUrl = '',
        public readonly bool $experimental = false,
        public readonly int $refreshLeadSeconds = 120,
        public readonly bool $refreshesWithAccessToken = false,
        public readonly int $refetchDays = 0,
        public readonly int $maxStorageDays = 0,
        public readonly int $maxRangeDays = 0,
        public readonly bool $staticRedirectUri = false,
        public readonly string $apiSupportedUntil = ''
    ) {
    }
}
