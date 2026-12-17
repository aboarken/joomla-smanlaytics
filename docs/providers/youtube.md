# YouTube integration (`plg_smanlaytics_youtube`)

**Status: Experimental.** It is implemented against Google's published documentation and tested with constructed responses in the documented format. It has **not yet been validated against the live API** with a real channel. Until that validation passes, the integration is labelled *Experimental* in the administrator. See the [validation checklist](#validation-checklist).

Facts in this document were checked on developers.google.com on 2026-12-17. The sources are listed [at the end](#sources).

## What it uses

| API | Used for | Quota |
|---|---|---|
| Google OAuth 2.0 (web server flow) | Authorization, token refresh, revocation | n/a |
| Google OpenID Connect userinfo | The stable Google account ID (`sub`), so reauthorisation can check it is the same user | n/a |
| YouTube Data API v3: `channels.list` (`mine=true`) | Discovering the channel, subscriber/video/view totals, the uploads playlist | 1 unit per call |
| YouTube Data API v3: `playlistItems.list` | Listing uploaded videos (50 per page) | 1 unit per call |
| YouTube Data API v3: `videos.list` | Lifetime view, like and comment counts (50 videos per call) | 1 unit per call |
| YouTube Analytics API v2: `reports.query` | Daily channel metrics, demographics and countries | separate Analytics API quota |

The default Data API allocation is 10,000 units per day per Google Cloud project. It resets at midnight Pacific Time.

## Scopes

- `openid`
- `https://www.googleapis.com/auth/youtube.readonly`
- `https://www.googleapis.com/auth/yt-analytics.readonly`

Google requires `youtube.readonly` in addition to `yt-analytics.readonly` for Analytics reports. Everything is read-only.

## Setting up the Google Cloud app

1. In the Google Cloud Console, create a project and enable the **YouTube Data API v3** and the **YouTube Analytics API**.
2. Configure the **OAuth consent screen** and add the three scopes above.
3. Create an **OAuth client ID** of type *Web application*. Add the **OAuth Redirect URI** shown under *Platform Integrations* as an *Authorized redirect URI*.
4. In Joomla, go to **Social Media Analytics → Platform Integrations → YouTube → Configure**. Enter the client ID and client secret, enable the platform and save.
5. Go to **Social Accounts → Connect Account → Connect with YouTube**. Sign in with the Google account that owns the channel; if it manages several channels, choose the channel when Google asks.

Things to know about Google's OAuth rules:
- **Testing status.** While the consent screen is in **Testing** with the *External* user type, Google issues refresh tokens that **expire after 7 days**. After that the account must be reauthorised. Publish the app to avoid this.
- **Verification.** Unverified apps that request sensitive scopes show an "unverified app" warning and are limited to 100 users. For your own channels this is usually acceptable; Google requires verification before an app is offered to other users. Check in the Console whether Google classifies these scopes as sensitive for your project.
- **Refresh tokens.** Google returns a refresh token only when consent is given. The integration therefore always asks for consent (`prompt=consent`, `access_type=offline`).
- **Token limit.** Google allows 100 refresh tokens per Google account per client ID; older ones are invalidated.
- **Unused tokens.** A refresh token stops working after six months without use, or when the user revokes access.

## Metrics

Daily values from YouTube Analytics (`dimensions=day`):

| YouTube metric | Stored as | Kind | Notes |
|---|---|---|---|
| `views` | `core.views`, `core.video_views` | counter | Includes co-views on TV screens, per Google. |
| `estimatedMinutesWatched` | `youtube.estimated_minutes_watched`, `core.watch_time_seconds` (×60) | counter | |
| `averageViewDuration` | `core.avg_view_duration_seconds` | ratio | Never summed. |
| `averageViewPercentage` | `youtube.average_view_percentage` | ratio | |
| `likes` | `core.reactions`, `youtube.likes` | counter | |
| `dislikes` | `youtube.dislikes` | counter | Not part of normalized reactions. |
| `comments` | `core.comments` | counter | |
| `shares` | `core.shares` | counter | |
| `subscribersGained` | `youtube.subscribers_gained` | counter | |
| `subscribersLost` | `youtube.subscribers_lost` | counter | |
| (derived) | `core.follower_change` | counter | `subscribersGained − subscribersLost` |
| (derived) | `core.engagements` | counter | **YouTube definition:** `likes + comments + shares` |

Current totals from `channels.list` (stored for the day they are read):

| Field | Stored as | Kind | Notes |
|---|---|---|---|
| `statistics.subscriberCount` | `core.followers` | gauge | **Rounded down to three significant figures by YouTube**, e.g. 12,345 is reported as 12,300. |
| `statistics.videoCount` | `youtube.video_count` | gauge | Public videos only. |
| `statistics.viewCount` | `youtube.lifetime_views` | gauge | |

Per video (`videos.list`, lifetime values): `viewCount` → `core.views`, `likeCount` → `core.reactions`, `commentCount` → `core.comments`, `dislikeCount` → `youtube.dislikes`. Google returns `dislikeCount` only to the video owner. A count the owner has hidden is left out, not stored as 0. `favoriteCount` is ignored; Google has fixed it at 0 since 2015.

Audience (`reports.query`):
- `ageGroup` × `gender` with `viewerPercentage`. Google counts only viewers who were logged in.
- `country` with `views`, top 50. `ZZ` means YouTube could not identify the country.

## Not available from YouTube

- **Impressions and reach.** The Analytics API offers no thumbnail-impressions metric (only ad, annotation and card impressions), so YouTube shows no impressions or reach. They are not estimated.
- **Daily subscriber totals for past days.** Only the current, rounded total is available. History is built from daily snapshots starting on the day the channel is connected. `core.follower_change` gives exact daily gains and losses.
- **Audience retention.** `audienceWatchRatio` is reported per single video only. It is not collected in this version.

## Dates and freshness

- **Pacific Time.** YouTube Analytics days run from 00:00 to 23:59 **Pacific Time**, and accounts are created with the reporting time zone `America/Los_Angeles`.
- **Recent days.** Google documents no fixed delay. The API leaves out the most recent days until all metrics for them are available. The synchronisation (Phase 5) re-fetches the last days on every run.

## Privacy and security

- **Account identity.** The integration stores the Google account ID (`sub`), the channel ID, name, handle and thumbnail URL. It does not store the Google account's email address.
- **Tokens.** Access and refresh tokens are encrypted; see the administrator guide.
- **Network.** API calls go only to `oauth2.googleapis.com`, `openidconnect.googleapis.com`, `www.googleapis.com` and `youtubeanalytics.googleapis.com`, over HTTPS.
- **No PKCE.** Google's web-server OAuth documentation does not describe PKCE, so the integration does not send it. The callback is protected by the component's single-use state value, which is bound to the administrator who started the flow.
- **Disconnect.** Disconnecting the last channel of a Google authorisation revokes it at `oauth2.googleapis.com/revoke`.

## Validation checklist

Run this with a Google Cloud OAuth client in production status, or in testing status with your account added as a test user, and a channel you own. The integration loses its *Experimental* label only when every step passes.

1. Connect: the consent screen lists the three scopes. After approval, the channel appears on the selection screen with the correct name and handle.
2. Test Connection succeeds.
3. In the Joomla database, `#__smanlaytics_connections.external_user_id` holds a numeric Google `sub`, not an email address.
4. Reauthorise with the same Google account works. With a different Google account it is refused.
5. Token refresh: **Logs and Diagnostics → Validate Integration** forces a refresh and reports whether a new token was issued.
6. Data: the same Validate run shows current values, 7 days of daily metrics, the first page of videos, metrics of 5 videos and the audience. Compare these against YouTube Studio for the same Pacific-time days:
   - daily views, watch time, likes, comments, shares, subscribers gained and lost
   - the subscriber total (expect three-significant-figure rounding)
   - the video list, paging past 50 videos
   - per-video views, likes and comments
   - age/gender and country breakdowns
7. Revocation: disconnect the channel, then check that the app no longer appears under *Third-party apps with account access* in the Google Account settings.
8. Quota: the Google Cloud Console shows the expected small number of Data API units per sync.

Record the results, with date and API versions, in `docs/testing-report.md`. Step-by-step instructions: [docs/validation/youtube-live.md](../validation/youtube-live.md).

## Sources

- OAuth 2.0 for web server apps: https://developers.google.com/identity/protocols/oauth2/web-server
- Refresh token expiration: https://developers.google.com/identity/protocols/oauth2
- OpenID Connect: https://developers.google.com/identity/openid-connect/openid-connect
- Unverified apps: https://support.google.com/cloud/answer/7454865
- Channels: https://developers.google.com/youtube/v3/docs/channels and …/channels/list
- PlaylistItems: https://developers.google.com/youtube/v3/docs/playlistItems/list
- Videos: https://developers.google.com/youtube/v3/docs/videos and …/videos/list
- Quota costs: https://developers.google.com/youtube/v3/determine_quota_cost
- Reports: https://developers.google.com/youtube/analytics/reference/reports/query
- Metrics: https://developers.google.com/youtube/analytics/metrics
- Dimensions: https://developers.google.com/youtube/analytics/dimensions
