# Instagram integration (`plg_smanlaytics_instagram`)

**Status: Experimental.** It is implemented against Meta's Instagram Platform documentation (Graph API **v27.0**) and tested with constructed responses in the documented format. It has **not yet been validated against the live API**.

Facts were checked on developers.facebook.com on 2026-12-17. Sources are listed [at the end](#sources).

## Which Instagram API, and why

Meta offers three ways to read Instagram professional accounts:

| Option | Status for this integration |
|---|---|
| **Instagram API with Facebook Login** | **Used.** The Instagram professional account must be **linked to a Facebook Page** that you manage. |
| Instagram API with Instagram Login | Not usable for new apps: Meta's migration guide says "Newly created apps can't set up the Instagram API with Instagram Login". |
| Instagram API with Unified Login | Not supported yet. Meta recommends it for new integrations, but it issues a **Business Integration System User token** that "belongs to your client's business portfolio, not to the person who logged in". That needs a Meta business portfolio set-up rather than an administrator signing in. |

The old Instagram Basic Display API was deprecated on 4 December 2024 and offered no insights anyway.

## Requirements

- An Instagram **Business** or **Creator** account linked to a Facebook Page you manage.
- A Meta app with Facebook Login. It can be the same app as the Facebook Pages integration.
- Permissions: `instagram_basic`, `instagram_manage_insights`, `pages_show_list`, `pages_read_engagement`. These require App Review once the app goes live; in development mode they work for people with a role on the app.

## How it works

1. **Sign-in.** Facebook Login gives a short-lived user token, which is exchanged for a **long-lived user token (about 60 days)**.
2. **Discovery.** `GET /me/accounts` lists your Pages. For each Page, `GET /{page-id}?fields=instagram_business_account` gives the linked Instagram account. Pages without one are skipped.
3. **Instagram calls** use the **user token**; the documentation names no Page token for them. That token **cannot be refreshed**, so Instagram accounts must be **reauthorised about every 60 days**. *Test Connection* reports this as "Reauthorisation required".
4. **Disconnecting** does not revoke permissions at Meta. They are shared with the Facebook Pages integration when both use one Meta app. To remove access completely, remove the app under *Facebook → Settings → Business integrations*.

All calls go to `graph.facebook.com` over HTTPS.

## Metrics

Account metrics are documented as totals over a period (`metric_type=total_value`), not as daily series (no documented time-series response). The integration therefore queries **one Pacific day at a time**.

| Instagram metric | Stored as | Kind | Notes |
|---|---|---|---|
| `reach` | `core.reach` | **unique** | Never summed over days or accounts |
| `views` | `instagram.views` | counter | Meta's "views"; not mixed with YouTube views or with impressions |
| `likes` | `core.reactions` | counter | |
| `comments` | `core.comments` | counter | Marked "in development" by Meta; requested separately |
| `shares` | `core.shares` | counter | |
| `saves` | `core.saves` | counter | |
| `total_interactions` | `core.engagements` | counter | **Meta's definition** |
| `accounts_engaged` | `instagram.accounts_engaged` | unique | |
| `profile_links_taps` | `instagram.profile_links_taps` | counter | |
| `replies`, `reposts` | `instagram.replies`, `instagram.reposts` | counter | Requested separately; skipped if rejected |

Current values from the IG User object: `followers_count` → `core.followers`, `follows_count`, `media_count` (gauges).

**Media.** Lifetime insights are requested per media type:
- **Posts (FEED):** reach, views, likes, comments, shares, saved, total_interactions
- **Reels:** the same, plus `ig_reels_avg_watch_time`
- **Stories:** reach, views, shares, total_interactions, replies

`like_count` and `comments_count` are also read. Albums have no insights, so only those counts are stored for them.

**Audience.** `follower_demographics` (`period=lifetime`, `timeframe=this_month`), broken down by country, city, age and gender. It is returned only for accounts with at least 100 followers.

## Not available or limited

- **Impressions.** Deprecated on 21 April 2025 for accounts, and for media created after 2 July 2024. Not estimated.
- **Profile views, website clicks, email contacts.** No longer supported since January 2025.
- **History.** Account metrics are stored by Meta for **up to 90 days**, so the integration does not request older days. Media metrics are kept for 2 years.
- **Stories.** Story metrics are only available for 24 hours. Stories with very few viewers return no insights.
- **Delay.** Data may be delayed up to 48 hours. Recent days are fetched again on every synchronisation.
- **`viewers`, `total_views`, `active_follower_count`, `follower_demographics_percentage`.** Available with Facebook Login but not used in this version.

## Dates

Meta says response timestamps are UTC. Daily boundaries at midnight Pacific are **inferred** from documented `end_time` values of 07:00 UTC. To be confirmed during validation.

## Open points to settle during validation

1. **Field access.** "Only a few fields will be available for accessing Page-backed Instagram accounts": confirm that `followers_count`, `follows_count` and `media_count` are returned.
2. **Day boundaries.** Confirm the day mapping by comparing one day with Instagram's in-app insights.
3. **`comments`.** It is marked "in development"; confirm it returns values.
4. **`limit` parameter.** It is not documented for `/media`, so it is not sent (Meta's default page size applies).

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/instagram-live.md](../validation/instagram-live.md).

1. Connect: the consent screen lists the four permissions. Each Instagram account linked to one of your Pages is offered; Pages without one are not.
2. Test Connection succeeds.
3. Day check: compare reach, views, likes, shares, saves and total interactions for one day with Instagram's insights.
4. Media: the media list pages past the first page; post, reel and story metrics match the app; albums show likes and comments only.
5. Followers and demographics: values match the app (with at least 100 followers).
6. Token expiry: the account changes to "Reauthorisation required" after the user token expires, and Reauthorise restores it.

## Sources

- Platform overview: https://developers.facebook.com/docs/instagram-platform/overview
- Instagram Login migration guide: https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/migration-guide.md
- Unified Login authentication: https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-unified-login/authentication.md
- Facebook Login get-started: https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-facebook-login/get-started.md
- IG User reference: https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user.md
- IG User media: https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/media.md
- Account insights: https://developers.facebook.com/documentation/instagram-platform/api-reference/instagram-user/insights.md
- Insights guide: https://developers.facebook.com/documentation/instagram-platform/insights.md
- IG Media reference: https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media.md
- Media insights: https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media/insights.md
- Changelog: https://developers.facebook.com/documentation/instagram-platform/changelog.md
- Rate limiting: https://developers.facebook.com/docs/graph-api/overview/rate-limiting
- Error handling: https://developers.facebook.com/docs/graph-api/guides/error-handling
