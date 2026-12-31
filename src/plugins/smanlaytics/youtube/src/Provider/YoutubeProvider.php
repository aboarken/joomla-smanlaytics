<?php

/**
 * @package     Smanlaytics
 * @subpackage  plg_smanlaytics_youtube
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Plugin\Smanlaytics\Youtube\Provider;

use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AbstractOAuth2Provider;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\AnalyticsProviderInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountDescriptor;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AppCredentials;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AudienceValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ConnectionStatus;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\DateRange;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricDefinition;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricKind;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\MetricValue;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostItem;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostMetrics;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\PostPage;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\ProviderIdentity;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\SetupStep;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ResponseData;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\SetupGuideInterface;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * YouTube through Google OAuth 2.0, YouTube Data API v3 and YouTube Analytics API v2.
 *
 * Verified against developers.google.com (see docs/providers/youtube.md for the sources and
 * the limitations, e.g. subscriberCount rounding and Pacific-time days).
 *
 * @since  0.4.0
 */
final class YoutubeProvider extends AbstractOAuth2Provider implements AnalyticsProviderInterface, SetupGuideInterface
{
    private const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN     = 'https://oauth2.googleapis.com/token';
    private const REVOKE    = 'https://oauth2.googleapis.com/revoke';
    private const USERINFO  = 'https://openidconnect.googleapis.com/v1/userinfo';
    private const DATA_API  = 'https://www.googleapis.com/youtube/v3';
    private const ANALYTICS = 'https://youtubeanalytics.googleapis.com/v2/reports';

    /**
     * YouTube Analytics daily metrics and how they are stored.
     * Normalized keys are used only where the meaning matches; YouTube has no impressions or reach.
     *
     * @var array<string, list<array{0: string, 1: MetricKind, 2: string, 3?: float}>>
     */
    private const DAILY_METRICS = [
        'views'                   => [['core.views', MetricKind::Counter, 'count'], ['core.video_views', MetricKind::Counter, 'count']],
        'estimatedMinutesWatched' => [
            ['youtube.estimated_minutes_watched', MetricKind::Counter, 'count'],
            ['core.watch_time_seconds', MetricKind::Counter, 'seconds', 60.0],
        ],
        'averageViewDuration'     => [['core.avg_view_duration_seconds', MetricKind::Ratio, 'seconds']],
        'averageViewPercentage'   => [['youtube.average_view_percentage', MetricKind::Ratio, 'percent']],
        'likes'                   => [['core.reactions', MetricKind::Counter, 'count'], ['youtube.likes', MetricKind::Counter, 'count']],
        'dislikes'                => [['youtube.dislikes', MetricKind::Counter, 'count']],
        'comments'                => [['core.comments', MetricKind::Counter, 'count']],
        'shares'                  => [['core.shares', MetricKind::Counter, 'count']],
        'subscribersGained'       => [['youtube.subscribers_gained', MetricKind::Counter, 'count']],
        'subscribersLost'         => [['youtube.subscribers_lost', MetricKind::Counter, 'count']],
    ];

    /**
     * videos.list statistics fields and their metric keys (favoriteCount is always 0 and not used).
     */
    private const VIDEO_STATISTICS = [
        'viewCount'    => 'core.views',
        'likeCount'    => 'core.reactions',
        'commentCount' => 'core.comments',
        'dislikeCount' => 'youtube.dislikes',
    ];

    public function getKey(): string
    {
        return 'youtube';
    }

    public function getName(): string
    {
        return 'YouTube';
    }

    public function getCapabilities(): Capabilities
    {
        return new Capabilities(
            Capabilities::ORIGIN_ORGANIC,
            [
                'openid',
                'https://www.googleapis.com/auth/youtube.readonly',
                'https://www.googleapis.com/auth/yt-analytics.readonly',
            ],
            true,
            true,
            'https://developers.google.com/youtube/analytics',
            true
        );
    }

    /**
     * Checked against the platform's own documentation on 2026-12-26.
     */
    public function getSetupSteps(): array
    {
        return [
            new SetupStep('PLG_SMANLAYTICS_YOUTUBE_SETUP_1', [
                'Google Cloud Console' => 'https://console.cloud.google.com/',
            ]),
            new SetupStep('PLG_SMANLAYTICS_YOUTUBE_SETUP_2', [
                'YouTube Data API v3' => 'https://console.cloud.google.com/apis/library/youtube.googleapis.com',
                'YouTube Analytics API' => 'https://console.cloud.google.com/apis/library/youtubeanalytics.googleapis.com',
            ]),
            new SetupStep('PLG_SMANLAYTICS_YOUTUBE_SETUP_3', [
                'Google Auth Platform' => 'https://console.cloud.google.com/auth/branding',
                'Consent screen (Google guide)' => 'https://developers.google.com/workspace/guides/configure-oauth-consent',
            ]),
            new SetupStep('PLG_SMANLAYTICS_YOUTUBE_SETUP_4', [
                'Audience' => 'https://console.cloud.google.com/auth/audience',
            ]),
            new SetupStep('PLG_SMANLAYTICS_YOUTUBE_SETUP_5', [
                'Data Access' => 'https://console.cloud.google.com/auth/scopes',
            ], permissions: [
                'openid' => 'PLG_SMANLAYTICS_YOUTUBE_PERMISSION_1',
                'https://www.googleapis.com/auth/youtube.readonly' => 'PLG_SMANLAYTICS_YOUTUBE_PERMISSION_2',
                'https://www.googleapis.com/auth/yt-analytics.readonly' => 'PLG_SMANLAYTICS_YOUTUBE_PERMISSION_3',
            ], note: 'PLG_SMANLAYTICS_YOUTUBE_PERMISSIONS_NOTE'),
            new SetupStep('PLG_SMANLAYTICS_YOUTUBE_SETUP_6', [
                'Clients' => 'https://console.cloud.google.com/auth/clients',
                'Manage OAuth clients (Google guide)' => 'https://support.google.com/cloud/answer/15549257',
            ]),
            new SetupStep('PLG_SMANLAYTICS_YOUTUBE_SETUP_SIGN_IN', atSignIn: true),
        ];
    }

    public function getAllowedHosts(): array
    {
        return ['oauth2.googleapis.com', 'openidconnect.googleapis.com', 'www.googleapis.com', 'youtubeanalytics.googleapis.com'];
    }

    protected function getAuthorizeEndpoint(): string
    {
        return self::AUTHORIZE;
    }

    protected function getTokenEndpoint(): string
    {
        return self::TOKEN;
    }

    /**
     * Google's web-server OAuth documentation does not describe PKCE; the single-use,
     * user-bound state value protects the callback.
     */
    protected function usesPkce(): bool
    {
        return false;
    }

    /**
     * A refresh token is only issued with access_type=offline, and only on consent; prompt=consent
     * makes every (re)authorization return one.
     *
     * @return  array<string, string>
     */
    protected function getExtraAuthorizationParams(AppCredentials $app): array
    {
        return ['access_type' => 'offline', 'prompt' => 'consent'];
    }

    /**
     * Google's revocation endpoint takes only the token.
     */
    public function revokeToken(AppCredentials $app, TokenSet $token): void
    {
        $this->api()->postForm(self::REVOKE, ['token' => $token->refreshToken ?: $token->accessToken]);
    }

    public function getIdentity(AppCredentials $app, TokenSet $token): ProviderIdentity
    {
        // "sub" is the stable Google account identifier. With only the openid scope there is no
        // profile name, so the first channel's title is used as a readable label.
        $info  = $this->api()->get(self::USERINFO, [], $this->bearer($token))->json();
        $label = (string) ($this->channels($token, 'snippet')['items'][0]['snippet']['title'] ?? '');

        return new ProviderIdentity((string) ($info['sub'] ?? ''), $label);
    }

    public function discoverAccounts(AppCredentials $app, TokenSet $token): array
    {
        $data     = $this->channels($token, 'snippet');
        $accounts = [];

        foreach (ResponseData::rows($data['items'] ?? null) as $channel) {
            $snippet    = $channel['snippet'] ?? [];
            $accounts[] = new AccountDescriptor(
                (string) $channel['id'],
                'channel',
                (string) ($snippet['title'] ?? $channel['id']),
                (string) ($snippet['customUrl'] ?? ''),
                (string) ($snippet['thumbnails']['default']['url'] ?? ''),
                null,
                'America/Los_Angeles'
            );
        }

        return $accounts;
    }

    public function validateConnection(AppCredentials $app, AccountContext $account): ConnectionStatus
    {
        foreach ($this->channels($account->token, 'snippet')['items'] ?? [] as $channel) {
            if (($channel['id'] ?? '') === $account->externalId) {
                return new ConnectionStatus(true, (string) ($channel['snippet']['title'] ?? ''));
            }
        }

        return new ConnectionStatus(false, 'The authorization no longer gives access to this channel.');
    }

    public function getMetricDefinitions(): array
    {
        $definitions = [];

        foreach (self::DAILY_METRICS as $source => $targets) {
            foreach ($targets as $target) {
                $definitions[] = new MetricDefinition($target[0], $target[1], $source, $target[2]);
            }
        }

        $definitions[] = new MetricDefinition('core.follower_change', MetricKind::Counter, 'subscribersGained-subscribersLost');
        $definitions[] = new MetricDefinition('core.engagements', MetricKind::Counter, 'likes+comments+shares');
        $definitions[] = new MetricDefinition('core.followers', MetricKind::Gauge, 'statistics.subscriberCount');
        $definitions[] = new MetricDefinition('youtube.video_count', MetricKind::Gauge, 'statistics.videoCount');
        $definitions[] = new MetricDefinition('youtube.lifetime_views', MetricKind::Gauge, 'statistics.viewCount');

        return $definitions;
    }

    public function getReportingTimezone(): string
    {
        return 'America/Los_Angeles';
    }

    /**
     * Not documented as a number: the API omits the most recent days until they are complete.
     * The trailing re-fetch window covers late revisions.
     */
    public function getDataLatencyDays(): int
    {
        return 3;
    }

    public function fetchAccountMetrics(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $report = $this->report($account, $range, array_keys(self::DAILY_METRICS), 'day', ['sort' => 'day']);
        $values = [];

        foreach ($report as $row) {
            $date = (string) $row['day'];

            foreach (self::DAILY_METRICS as $source => $targets) {
                if (!isset($row[$source]) || !is_numeric($row[$source])) {
                    continue;
                }

                foreach ($targets as $target) {
                    $values[] = new MetricValue($target[0], $date, (float) $row[$source] * ($target[3] ?? 1.0), $target[1], $source);
                }
            }

            if (isset($row['subscribersGained'], $row['subscribersLost'])) {
                $change   = (float) $row['subscribersGained'] - (float) $row['subscribersLost'];
                $values[] = new MetricValue('core.follower_change', $date, $change, MetricKind::Counter, 'subscribersGained-subscribersLost');
            }

            if (isset($row['likes'], $row['comments'], $row['shares'])) {
                $total    = (float) $row['likes'] + (float) $row['comments'] + (float) $row['shares'];
                $values[] = new MetricValue('core.engagements', $date, $total, MetricKind::Counter, 'likes+comments+shares');
            }
        }

        return $values;
    }

    public function fetchAccountSnapshot(AppCredentials $app, AccountContext $account): array
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone($this->getReportingTimezone())))->format('Y-m-d');

        foreach ($this->channels($account->token, 'statistics')['items'] ?? [] as $channel) {
            if (($channel['id'] ?? '') !== $account->externalId) {
                continue;
            }

            $stats  = $channel['statistics'] ?? [];
            $values = [];

            // Rounded down to three significant figures by YouTube.
            if (isset($stats['subscriberCount']) && is_numeric($stats['subscriberCount'])) {
                $followers = (float) $stats['subscriberCount'];
                $values[]  = new MetricValue('core.followers', $today, $followers, MetricKind::Gauge, 'statistics.subscriberCount');
            }

            if (isset($stats['videoCount']) && is_numeric($stats['videoCount'])) {
                $values[] = new MetricValue('youtube.video_count', $today, (float) $stats['videoCount'], MetricKind::Gauge, 'statistics.videoCount');
            }

            if (isset($stats['viewCount']) && is_numeric($stats['viewCount'])) {
                $values[] = new MetricValue('youtube.lifetime_views', $today, (float) $stats['viewCount'], MetricKind::Gauge, 'statistics.viewCount');
            }

            return $values;
        }

        return [];
    }

    public function fetchPosts(AppCredentials $app, AccountContext $account, ?string $cursor): PostPage
    {
        $state = $cursor !== null ? json_decode($cursor, true) : null;

        if (\is_array($state) && isset($state['playlist'])) {
            $playlist  = (string) $state['playlist'];
            $pageToken = (string) ($state['page'] ?? '');
        } else {
            $playlist  = '';
            $pageToken = '';

            foreach ($this->channels($account->token, 'contentDetails')['items'] ?? [] as $channel) {
                if (($channel['id'] ?? '') === $account->externalId) {
                    $playlist = (string) ($channel['contentDetails']['relatedPlaylists']['uploads'] ?? '');
                }
            }

            if ($playlist === '') {
                return new PostPage([], null);
            }
        }

        $query = ['part' => 'snippet,contentDetails', 'playlistId' => $playlist, 'maxResults' => 50];

        if ($pageToken !== '') {
            $query['pageToken'] = $pageToken;
        }

        $data  = $this->api()->get(self::DATA_API . '/playlistItems', $query, $this->bearer($account->token))->json();
        $items = [];

        foreach ($data['items'] ?? [] as $item) {
            $videoId = (string) ($item['contentDetails']['videoId'] ?? '');

            if ($videoId === '') {
                continue;
            }

            // videoPublishedAt is omitted for private or deleted videos.
            $published = $item['contentDetails']['videoPublishedAt'] ?? null;
            $items[]   = new PostItem(
                $videoId,
                'video',
                (string) ($item['snippet']['title'] ?? ''),
                'https://www.youtube.com/watch?v=' . rawurlencode($videoId),
                ResponseData::time($published),
                (string) ($item['snippet']['thumbnails']['medium']['url'] ?? '')
            );
        }

        $next = isset($data['nextPageToken']) && \is_string($data['nextPageToken'])
            ? json_encode(['playlist' => $playlist, 'page' => $data['nextPageToken']])
            : null;

        return new PostPage($items, $next ?: null);
    }

    public function fetchPostMetrics(AppCredentials $app, AccountContext $account, array $externalIds): array
    {
        $result = [];

        // videos.list accepts up to 50 ids per request.
        foreach (array_chunk(array_values(array_unique($externalIds)), 50) as $chunk) {
            $data = $this->api()->get(
                self::DATA_API . '/videos',
                ['part' => 'statistics', 'id' => implode(',', $chunk), 'maxResults' => 50],
                $this->bearer($account->token)
            )->json();

            foreach (ResponseData::rows($data['items'] ?? null) as $video) {
                $stats  = $video['statistics'] ?? [];
                $values = [];

                foreach (self::VIDEO_STATISTICS as $field => $key) {
                    // A count hidden by the owner is absent, not zero.
                    if (isset($stats[$field]) && is_numeric($stats[$field])) {
                        $values[$key] = (float) $stats[$field];
                    }
                }

                $result[] = new PostMetrics((string) $video['id'], $values);
            }
        }

        return $result;
    }

    public function fetchAudience(AppCredentials $app, AccountContext $account, DateRange $range): array
    {
        $values = [];

        foreach ($this->report($account, $range, ['viewerPercentage'], 'ageGroup,gender') as $row) {
            $segment  = $row['ageGroup'] . '|' . $row['gender'];
            $values[] = new AudienceValue('age_gender', $segment, 'youtube.viewer_percentage', (float) $row['viewerPercentage']);
        }

        foreach ($this->report($account, $range, ['views'], 'country', ['sort' => '-views', 'maxResults' => 50]) as $row) {
            $values[] = new AudienceValue('country', (string) $row['country'], 'core.views', (float) $row['views']);
        }

        return $values;
    }

    /**
     * @return  array<mixed>
     */
    private function channels(TokenSet $token, string $parts): array
    {
        $query = ['part' => 'id,' . $parts, 'mine' => 'true', 'maxResults' => 50];

        return $this->api()->get(self::DATA_API . '/channels', $query, $this->bearer($token))->json();
    }

    /**
     * Runs a YouTube Analytics report and returns its rows as associative arrays.
     *
     * @param   list<string>               $metrics
     * @param   array<string, string|int>  $extra
     *
     * @return  list<array<string, mixed>>
     */
    private function report(AccountContext $account, DateRange $range, array $metrics, string $dimensions, array $extra = []): array
    {
        $query = [
            'ids'        => 'channel==' . $account->externalId,
            'startDate'  => $range->startDate(),
            'endDate'    => $range->endDate(),
            'metrics'    => implode(',', $metrics),
            'dimensions' => $dimensions,
        ] + $extra;

        $data    = $this->api()->get(self::ANALYTICS, $query, $this->bearer($account->token))->json();
        $columns = array_map(static fn (array $h): string => (string) $h['name'], $data['columnHeaders'] ?? []);

        if (!$columns && isset($data['rows'])) {
            throw new ApiException('The YouTube Analytics response has rows but no column headers.', ApiException::PERMANENT);
        }

        $rows = [];

        // "rows" is omitted when there is no data.
        foreach ($data['rows'] ?? [] as $row) {
            if (\is_array($row) && \count($row) === \count($columns)) {
                $rows[] = array_combine($columns, $row);
            }
        }

        return $rows;
    }
}
