<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AudienceValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricDefinition;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Data retrieval contract. Implementations return only what the platform's official API
 * reports: a metric the platform does not provide is simply absent, never zero.
 *
 * @since  0.4.0
 */
interface AnalyticsProviderInterface
{
    /**
     * Every metric this provider can return.
     *
     * @return  list<MetricDefinition>
     */
    public function getMetricDefinitions(): array;

    /**
     * IANA time zone in which the platform reports daily figures.
     */
    public function getReportingTimezone(): string;

    /**
     * Number of most recent days for which the platform's daily figures are not yet final.
     */
    public function getDataLatencyDays(): int;

    /**
     * Daily account-level metrics for the range.
     *
     * @return  list<MetricValue>
     */
    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array;

    /**
     * Current values of gauge metrics (e.g. followers), reported for today's date.
     *
     * @return  list<MetricValue>
     */
    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array;

    /**
     * Content items, newest first.
     */
    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage;

    /**
     * Lifetime metrics of the given content items.
     *
     * @param   list<string>  $externalIds
     *
     * @return  list<PostMetrics>
     */
    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array;

    /**
     * Audience breakdowns for the range; an empty list if the platform provides none for this account.
     *
     * @return  list<AudienceValue>
     */
    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array;
}
