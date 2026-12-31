<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ProviderInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The time zone in which a platform cuts the days of an account.
 *
 * @since  1.1.11
 */
final class ReportingTimezone
{
    public static function for(AnalyticsProviderInterface $provider, AccountContext $context): \DateTimeZone
    {
        $name = $provider->getReportingTimezone();

        // Ad accounts report in their own time zone; their providers say "UTC" here. For every other
        // platform the account's time zone setting must not move the day boundaries.
        $perAccount = $provider instanceof ProviderInterface && $provider->getCapabilities()->dataOrigin === Capabilities::ORIGIN_PAID;

        if ($perAccount && $name === 'UTC' && $context->timezone !== 'UTC') {
            $name = $context->timezone;
        }

        try {
            return new \DateTimeZone($name);
        } catch (\Exception) {
            return new \DateTimeZone('UTC');
        }
    }
}
