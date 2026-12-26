<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Helper;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\AnalyticsFilter;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Analytics\DateRangePresets;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Reads the date, platform and account filters from the request. The selection is kept in the
 * user's session, so moving between the dashboard, analytics and audience screens keeps it.
 *
 * @since  0.10.0
 */
final class FilterState
{
    private const CONTEXT = 'com_smanlaytics.analytics.';

    public static function fromRequest(CMSApplication $app): AnalyticsFilter
    {
        $params   = ComponentHelper::getParams('com_smanlaytics');
        $default  = (string) $params->get('default_range', 'last30');
        $preset   = (string) $app->getUserStateFromRequest(self::CONTEXT . 'preset', 'preset', $default, 'cmd');
        $from     = (string) $app->getUserStateFromRequest(self::CONTEXT . 'from', 'from', '', 'string');
        $to       = (string) $app->getUserStateFromRequest(self::CONTEXT . 'to', 'to', '', 'string');
        $provider = (string) $app->getUserStateFromRequest(self::CONTEXT . 'provider', 'provider', '', 'cmd');
        $account  = (int) $app->getUserStateFromRequest(self::CONTEXT . 'account', 'account', '0', 'uint');

        // An account that was disconnected since must not leave every screen empty.
        if ($account > 0) {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__smanlaytics_accounts'))
                ->where($db->quoteName('id') . ' = ' . $account);

            if ((int) $db->setQuery($query)->loadResult() === 0) {
                $account = 0;
                $app->setUserState(self::CONTEXT . 'account', 0);
            }
        }

        // An unticked checkbox sends nothing; the hidden "paid_sent" field says the form was submitted.
        if ($app->getInput()->getInt('paid_sent') === 1) {
            $app->setUserState(self::CONTEXT . 'paid', $app->getInput()->getInt('paid', 0) === 1 ? 1 : 0);
        }

        $paid = (int) $app->getUserState(self::CONTEXT . 'paid', (int) $params->get('include_paid', 0));

        return self::build($preset, $from, $to, $provider, $account, $paid === 1, self::timezone($app));
    }

    public static function build(
        string $preset,
        string $from,
        string $to,
        string $provider,
        int $account,
        bool $includePaid,
        \DateTimeZone $timezone
    ): AnalyticsFilter {
        $preset         = \in_array($preset, DateRangePresets::PRESETS, true) ? $preset : 'last30';
        [$start, $end, $used] = DateRangePresets::resolve($preset, $from, $to, $timezone);

        return new AnalyticsFilter(
            $start,
            $end,
            $provider !== '' ? [$provider] : [],
            $account > 0 ? [$account] : [],
            $includePaid,
            $used
        );
    }

    /**
     * The administrator's time zone (user setting, else the site setting).
     */
    public static function timezone(CMSApplication $app): \DateTimeZone
    {
        $name = (string) $app->getIdentity()?->getParam('timezone', '') ?: (string) $app->get('offset', 'UTC');

        try {
            return new \DateTimeZone($name);
        } catch (\Exception) {
            return new \DateTimeZone('UTC');
        }
    }
}
