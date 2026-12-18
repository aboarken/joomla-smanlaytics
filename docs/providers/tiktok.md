# TikTok integration (`plg_smanlaytics_tiktok`)

**Status: Experimental.** It is implemented against TikTok for Developers' **Login Kit for Web** and **Display API** documentation (developers.tiktok.com, checked 2026-12-17). It is tested with constructed responses in the documented formats and has **not yet been validated against the live API**.

## What TikTok offers to this kind of app

The Display API gives an app read access to the signed-in creator's **profile counts** and **public videos with their lifetime counts**. It has **no daily, historical or audience analytics**. TikTok's richer analytics (Business API / TikTok API for Business) are tied to ad accounts and a separate approval process, and are not used.

What this means in the dashboard:

- Follower and like totals are **daily snapshots** taken by the synchronisation (from Phase 5). Growth charts start on the day the account is connected; there is no back-fill.
- Video views, likes, comments and shares are **lifetime values per video**, not per day.
- Reach, impressions, watch time and demographics are shown as "Not available on this platform".

## Requirements

- A TikTok for Developers app with **Login Kit** and the scopes below approved by TikTok (app review).
- Scopes: `user.info.basic`, `user.info.profile`, `user.info.stats`, `video.list`. All are read-only.
- The redirect URI shown on the Platforms screen must be registered in the app.

## Tokens

- **Authorization.** `https://www.tiktok.com/v2/auth/authorize/` with the app's **client key** (`client_key`, not `client_id`) and comma-separated scopes. PKCE is documented for desktop and mobile apps only, so it is not used for this web flow; the one-time `state` check still applies.
- **Token request.** `POST https://open.tiktokapis.com/v2/oauth/token/` with `client_key` and `client_secret` in the form.
- **Lifetimes.** Taken from each response: `expires_in` (access token, about 24 hours) and `refresh_expires_in` (refresh token, about 365 days). The refresh token can be replaced on refresh; the new one is always stored.
- **Revocation.** Disconnecting calls `POST /v2/oauth/revoke/`. A failure is answered with HTTP 200 and an `error` field (checked 2026-12-18) and is reported as an error.
- **Token errors** can arrive in a 200 response (`{"error": "invalid_grant", …}`); `invalid_grant` marks the account "Reauthorisation required".

## Metrics

Profile counts (`GET /v2/user/info/`), stored as daily gauges:

| TikTok field | Stored as |
|---|---|
| `follower_count` | `core.followers` |
| `following_count` | `tiktok.following_count` |
| `likes_count` | `tiktok.likes_total` (likes received across all videos) |
| `video_count` | `tiktok.video_count` |

Videos: `POST /v2/video/list/` (20 per page, millisecond cursor), then `POST /v2/video/query/` (20 IDs per request) for lifetime counts:

| TikTok field | Stored as |
|---|---|
| `view_count` | `core.video_views` |
| `like_count` | `core.reactions` |
| `comment_count` | `core.comments` |
| `share_count` | `core.shares` |

Counts missing from a response are left out, never stored as 0.

## Errors

API responses carry `{"error": {"code": "ok"}}` on success. `access_token_invalid` and `scope_not_authorized` mark the account "Reauthorisation required"; `rate_limit_exceeded` is retried later.

## Open points (check against the live API)

1. Whether `video/list` returns private or friends-only videos (the documentation describes public videos).
2. Whether `share_url` is always present.
3. The exact rate limits per endpoint for the app's tier.

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/tiktok-live.md](../validation/tiktok-live.md).

1. Connect a creator account, then run Test Connection.
2. Compare follower, following, like and video counts with the TikTok app.
3. Confirm the video list pages past 20 videos and that view, like, comment and share counts match the app.
4. Refresh: set `expires_at` in the past and run Test Connection. Confirm a new access token (and, if returned, refresh token) is stored.
5. Revoke: disconnect, then confirm the app is gone from the account's "Manage app permissions".

## Sources

- Login Kit for Web: https://developers.tiktok.com/doc/login-kit-web
- OAuth user access token management: https://developers.tiktok.com/doc/oauth-user-access-token-management
- Scopes: https://developers.tiktok.com/doc/tiktok-api-scopes
- Display API overview: https://developers.tiktok.com/doc/display-api-overview
- Get user info: https://developers.tiktok.com/doc/tiktok-api-v2-get-user-info
- List videos / Query videos: https://developers.tiktok.com/doc/tiktok-api-v2-video-list, https://developers.tiktok.com/doc/tiktok-api-v2-video-query
- Error handling: https://developers.tiktok.com/doc/tiktok-api-v2-error-handling
