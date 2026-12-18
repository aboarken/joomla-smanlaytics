# Threads integration (`plg_smanlaytics_threads`)

**Status: Experimental.** It is implemented against Meta's Threads API documentation (`graph.threads.com`, v1.0) and tested with constructed responses in the documented format. It has **not yet been validated against the live API**.

Facts were checked on developers.facebook.com/docs/threads on 2026-12-17. Sources are listed [at the end](#sources).

## Requirements

- A Meta app with the Threads use case.
- Permissions: `threads_basic` (required) and `threads_manage_insights`. Both are read-only.
- A Threads profile. One authorisation covers exactly one profile.

## How it works

| Step | Endpoint |
|---|---|
| Consent screen | `https://www.threads.com/oauth/authorize` (`threads.com/…` redirects there permanently) |
| Code → short-lived token (1 hour) | `POST https://graph.threads.com/oauth/access_token` |
| → long-lived token (60 days) | `GET https://graph.threads.com/access_token?grant_type=th_exchange_token` |
| Refresh | `GET https://graph.threads.com/refresh_access_token?grant_type=th_refresh_token` |
| Profile | `GET /v1.0/me?fields=id,username,name,threads_profile_picture_url` |

- **Refreshing.** A long-lived token can be refreshed while it is still valid and at least 24 hours old. The integration refreshes it **7 days before expiry**: on demand now, and by the scheduled task in Phase 5. A token that is not refreshed for 60 days expires and the profile must be reauthorised.
- **Grant renewal.** Meta notes that permission grants last 90 days and are extended by refreshing only for **public** profiles. Private profiles must grant access again.
- **User ID.** It is read from `/me` as a string, because the token response returns `user_id` as a JSON number that can lose precision.
- **No revocation.** Threads documents no revoke endpoint, so disconnecting only deletes the local tokens.
- **No PKCE.** It is not described for this flow; the component's single-use state value protects the callback.

All API calls go to `graph.threads.com` over HTTPS.

## Metrics

User insights (`/threads_insights`):

| Threads metric | Stored as | Notes |
|---|---|---|
| `views` (time series) | `threads.profile_views` | **Profile views**: "The number of times your profile was viewed" |
| `likes` | `core.reactions`, `threads.likes` | Total value, queried per Pacific day |
| `replies` | `core.comments`, `threads.replies` | Top-level replies only |
| `reposts` | `core.shares`, `threads.reposts` | |
| `quotes` | `threads.quotes` | |
| `clicks` | `core.clicks` | Sum of the per-link totals |
| (derived) | `core.engagements` | **Threads definition:** likes + replies + reposts + quotes |
| `followers_count` | `core.followers` | Current value (gauge); no date range possible |

Post insights (lifetime): `likes`, `replies`, `reposts`, `quotes`. Meta marks `views` and `shares` as "in development"; they are requested separately and skipped if rejected. Reposts of other people's posts (`REPOST_FACADE`) have no insights.

## Not available or limited

- **Earliest date.** Insights cannot be requested before 13 April 2024 (timestamp 1712991600) and "are not guaranteed to work before June 1, 2024". Earlier dates are not requested.
- **Range size.** No maximum range is documented. Profile-view requests are kept to 90 days.
- **Audience demographics.** `follower_demographics` is documented (100 or more followers, one breakdown per request), but the format of its breakdown results is not, so it is not collected yet.

## Dates

The documentation does not state a time zone. Daily values are mapped to **Pacific** days, as for the other Meta APIs: totals are requested from midnight to midnight Pacific, and time-series `end_time` values are read as the end of the previous Pacific day. **To be confirmed during validation.**

## Open points to settle during validation

1. **Day mapping.** Check it for `views` (the documented example shows 08:00 UTC in July, which is not Pacific midnight in summer).
2. **Daily totals.** Confirm that per-day `since`/`until` totals for likes, replies, reposts, quotes and clicks match the Threads app.
3. **Invalid-token error code.** The Threads documentation lists none. Confirmed against the live API on 2026-12-18: an invalid token is answered with HTTP 400 and code `190`, which the integration maps to reauthorisation.
4. **Post views and shares.** Confirm whether they now return values.

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/threads-live.md](../validation/threads-live.md).

1. Connect, then Test Connection.
2. After 24 hours, set the token's `expires_at` within 7 days and run Test Connection. Confirm that the token is refreshed and `expires_at` moves about 60 days ahead.
3. Compare one day of likes, replies, reposts, quotes, clicks and profile views, plus the follower count, with the Threads app.
4. Post list: paging works and reposts are marked as such; post metrics match.

## Sources

- Access tokens and permissions: https://developers.facebook.com/docs/threads/get-started/get-access-tokens-and-permissions
- Long-lived tokens: https://developers.facebook.com/docs/threads/get-started/long-lived-tokens
- Insights: https://developers.facebook.com/docs/threads/insights
- User reference: https://developers.facebook.com/docs/threads/reference/user
- Retrieve posts: https://developers.facebook.com/docs/threads/retrieve-and-discover-posts/retrieve-posts
- Overview (rate limits): https://developers.facebook.com/docs/threads/overview
- Debug access token: https://developers.facebook.com/docs/threads/troubleshooting/debug-access-token
