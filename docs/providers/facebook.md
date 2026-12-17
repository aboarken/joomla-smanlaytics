# Facebook Pages integration (`plg_smanlaytics_facebook`)

**Status: Experimental.** It is implemented against Meta's published documentation for **Graph API v27.0** and tested with constructed responses in the documented format. It has **not yet been validated against the live API**. Meta's documentation contradicts itself on several points (see [Open points](#open-points-to-settle-during-validation)), so live validation matters more here than for most platforms.

Facts were checked on developers.facebook.com on 2026-12-17. The sources are listed [at the end](#sources).

## What it uses

| Endpoint | Used for |
|---|---|
| `www.facebook.com/v27.0/dialog/oauth` | Facebook Login consent screen |
| `GET /oauth/access_token` | Code → short-lived user token → long-lived user token (`grant_type=fb_exchange_token`, about 60 days) |
| `GET /me?fields=id,name` | App-scoped user ID; reauthorisation must come from the same user |
| `GET /me/accounts` | The Pages the user has a role on, each with its own **Page access token** |
| `GET /{page-id}?fields=followers_count` | Current follower count |
| `GET /{page-id}/insights` (`period=day`) | Daily Page metrics, at most **90 days per request** (longer ranges are split automatically) |
| `GET /{page-id}/published_posts` | Published posts, 100 per page, cursor paging |
| `GET /{post-id}/insights` (`period=lifetime`), `GET /{post-id}?fields=shares` | Post metrics |
| `DELETE /me/permissions/{permission}` | Revoking each requested permission when the last Page of an authorisation is disconnected |

All API calls go to `graph.facebook.com` over HTTPS.

## Permissions

`pages_show_list`, `pages_read_engagement`, `pages_read_user_content`, `read_insights`. All are read-only.

- **App Review.** Meta requires App Review for every Page permission before an app goes live, and Business Verification for Advanced Access.
- **Development mode.** An app in development mode can request any permission from people who have a role on the app. That is enough to analyse your own Pages.
- **Unused permissions.** A permission the app hasn't used for 90 days must be granted again.
- **ANALYZE task.** Only Pages where the signing-in user has the **ANALYZE** task are offered, because Meta requires it for Page Insights.

## Tokens

- **The user's token** is exchanged for a long-lived token, about 60 days according to Meta, which notes "Do not depend on these lifetimes remaining the same". Facebook issues **no refresh tokens**. When the long-lived token expires, the authorisation must be renewed with *Reauthorise*.
- **Each Page** is stored with its own Page access token obtained from the long-lived user token. Meta's access-token guide says these "do not have an expiration date"; see the open points.
- **Invalid tokens.** Meta reports them with error code `190`, which marks the account *Reauthorisation required*. Rate-limit codes `4`, `17`, `32`, `613` and `80001` are treated as quota errors, so the request is retried later.
- **No PKCE.** PKCE is not described for the Facebook Login manual flow and is not used. The component's single-use state value protects the callback.

## Metrics

Daily Page Insights (`period=day`), using only metrics the reference lists as active:

| Meta metric | Stored as | Kind | Notes |
|---|---|---|---|
| `page_post_engagements` | `core.engagements` | counter | **Meta's definition** of engagement |
| `page_actions_post_reactions_total` | `core.reactions` (sum), `facebook.reactions_<type>` | counter | Reported per reaction type |
| `page_video_views` | `core.video_views` | counter | |
| `page_media_view` | `facebook.media_views` | counter | Meta's "views" metric. It is **not** stored as `core.views` or `core.impressions`, because its meaning differs from YouTube views and from the withdrawn impressions metric. |
| `page_total_media_view_unique` | `facebook.media_viewers` | unique | Never summed over days |
| `page_views_total` | `facebook.page_views` | counter | Page profile views |
| `page_daily_follows_unique` | `facebook.daily_follows` | counter | Estimated by Meta |
| `page_daily_unfollows_unique` | `facebook.daily_unfollows` | counter | |
| (derived) | `core.follower_change` | counter | follows − unfollows (both estimated by Meta) |

Current value: `followers_count` → `core.followers` (gauge).

Per post (lifetime): `post_media_view` → `facebook.media_views`, `post_total_media_view_unique` → `facebook.media_viewers`, `post_clicks` → `core.clicks`, `post_reactions_by_type_total` → `core.reactions` (sum), `shares.count` → `core.shares`.

If Meta answers that a metric is invalid (error `100`, for example after a further deprecation), that metric is skipped and the others are still collected.

### Deliberately not used

- `page_impressions*`, `page_fans`, `page_fan_adds`: deprecated on 15 November 2025.
- `page_impressions_unique`: deprecated on 15 June 2025.
- `post_impressions*`: deprecated on 15 November 2025.

Meta also announced that "By June 15, 2026, a number of the Page Insights metrics will be deprecated for all API versions" without listing them in the pages read.

## Not available

- **Impressions and reach.** They are deprecated; no replacement is estimated.
- **Comment counts.** The documented `reactions` and `comments` fields on a post are edges, and the count syntax for them could not be confirmed in the documentation, so comment counts are **not collected yet**.
- **Audience breakdowns** (country, city, age and gender). The breakdown metrics still available after the 2025 deprecations could not be confirmed, so none are collected.
- **Small Pages.** Page Insights are available only for Pages with **100 or more likes**.
- **History.** Only the **last two years** of insights are available.

## Dates

- **Pacific time is an inference.** The documentation shows daily `end_time` values such as `…T07:00:00+0000`, which is midnight Pacific. It does not state the time zone. The integration treats a value with `end_time` at midnight Pacific as belonging to the previous Pacific day, and sets the account time zone to `America/Los_Angeles`. **To be confirmed during validation.**
- **Daily updates.** "Most metrics will update once every 24 hours." Recent days are fetched again on every synchronisation.

## Open points to settle during validation

1. **Page token expiry.** The access-token guide says long-lived Page tokens don't expire; the Pages overview says Page tokens "have an expiration time".
2. **Deprecated but still listed.** `page_fans`, `page_fan_adds` and `page_impressions` appear in the deprecation list (15 November 2025) but are still in the reference. This integration does not use them.
3. **The June 2026 deprecation list.** Check that every metric in the table above still returns data with v27.0.
4. **Day boundaries.** Confirm the time zone of `end_time` and the "previous day" mapping by comparing one day with Meta Business Suite.
5. **Error subcodes.** Code `190` subcode `460` is described both as "password changed" and in a "logged out" example. Both mean reauthorisation, which is how they are handled.

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/facebook-live.md](../validation/facebook-live.md).

Use a Meta app in development mode, with yourself as an app admin, and a Page where you have the ANALYZE task and that has at least 100 likes.

1. Connect: the consent screen lists the four permissions. Only Pages with the ANALYZE task are offered, with correct names.
2. Test Connection succeeds for each Page.
3. `#__smanlaytics_connections.external_user_id` is the app-scoped user ID.
4. Reauthorise as the same Facebook user works; as another user it is refused.
5. Data: compare one Pacific-time day with Meta Business Suite for each metric in the table above, plus `followers_count`, the post list (paging past 100 posts) and the per-post values.
6. Token lifetime: record `expires_at` of the user token, and check after 7 days that the Page tokens still work (open point 1).
7. Revocation: disconnect the last Page, then check under *Settings → Business integrations* (or *Apps and websites*) that the permissions were removed.
8. Rate limits: check the `X-App-Usage` and `X-Business-Use-Case-Usage` response headers for a full sync.

Record the results in `docs/testing-report.md`.

## Sources

- Graph API changelog (versions): https://developers.facebook.com/docs/graph-api/changelog
- Facebook Login manual flow: https://developers.facebook.com/docs/facebook-login/guides/advanced/manual-flow
- Long-lived tokens: https://developers.facebook.com/docs/facebook-login/guides/access-tokens/get-long-lived
- Access tokens: https://developers.facebook.com/docs/facebook-login/guides/access-tokens
- Token debugging and errors: https://developers.facebook.com/docs/facebook-login/access-tokens/debugging-and-error-handling
- User accounts edge: https://developers.facebook.com/docs/graph-api/reference/user/accounts
- User permissions: https://developers.facebook.com/docs/graph-api/reference/user/permissions
- Pages overview: https://developers.facebook.com/docs/pages/overview
- Access levels: https://developers.facebook.com/docs/graph-api/overview/access-levels
- Page insights reference: https://developers.facebook.com/docs/graph-api/reference/page/insights
- Page insights guide: https://developers.facebook.com/docs/platforminsights/page
- Deprecated Page metrics: https://developers.facebook.com/docs/platforminsights/page/deprecated-metrics
- Page reference: https://developers.facebook.com/docs/graph-api/reference/page
- Page feed: https://developers.facebook.com/docs/graph-api/reference/page/feed
- Post reference: https://developers.facebook.com/docs/graph-api/reference/post
- Rate limiting: https://developers.facebook.com/docs/graph-api/overview/rate-limiting
- Error handling: https://developers.facebook.com/docs/graph-api/guides/error-handling
