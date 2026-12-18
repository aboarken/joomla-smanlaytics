# X integration (`plg_smanlaytics_x`)

**Status: Experimental.** It is implemented against the **X API v2** reference on docs.x.com (Markdown sources, checked 2026-12-17). It is tested with constructed responses in the documented formats and has **not yet been validated against the live API**.

## Cost: X API access is paid

X bills API usage **per request** (pay-per-use credits; a 402 response means the credits are used up). Per X's pricing page at the time of writing: reading a post costs about $0.005, reading a user about $0.010, and reads of the app owner's own data are cheaper. Prices change; check console.x.com before enabling.

So, as agreed (decision D5), the plugin is installed but does nothing until an administrator enters X app credentials on the Platforms screen. It keeps calls to a minimum:

- one `users/me` call per account per synchronisation (profile counts);
- the post list in pages of **100** (the maximum);
- post metrics for **100 posts per request**.

## Requirements

- An app in the X developer console with **OAuth 2.0** enabled as a **confidential client** ("Web App"), and the redirect URI from the Platforms screen registered.
- Scopes: `tweet.read`, `users.read`, `offline.access` (the last one is needed for a refresh token). All are read-only.

## Tokens

- **Authorization.** `https://x.com/i/oauth2/authorize` with **PKCE (S256)** and the one-time `state` check.
- **Token request.** `POST https://api.x.com/2/oauth2/token` with **HTTP Basic** client authentication.
- **Lifetimes.** Access tokens last **2 hours**; a refresh token is issued because of `offline.access`. Any refresh token returned on refresh replaces the old one.
- **Revocation.** Disconnecting calls `POST https://api.x.com/2/oauth2/revoke` (Basic authentication) for the refresh token and then the access token. The live API requires `token_type_hint`, which the documentation's examples leave out (checked 2026-12-18).
- **Unknown tokens.** X answers a token it does not recognise with HTTP 403 "Application-Only is forbidden" instead of 401; the integration treats it as "Reauthorisation required".

## Metrics

Profile counts (`GET /2/users/me?user.fields=public_metrics,…`), stored as daily gauges:

| X field | Stored as |
|---|---|
| `followers_count` | `core.followers` |
| `following_count` | `x.following_count` |
| `post_count` | `x.post_count` |
| `listed_count` | `x.listed_count` |

Posts: `GET /2/users/{id}/tweets` (`max_results=100`, `pagination_token`). Lifetime counts per post from `GET /2/tweets?ids=…&post.fields=public_metrics`:

| X field | Stored as |
|---|---|
| `impression_count` | `core.impressions` |
| `like_count` | `core.reactions` |
| `reply_count` | `core.comments` |
| `repost_count` | `core.shares` |
| `quote_count` | `x.quotes` |
| `bookmark_count` | `core.saves` |

Counts missing from a response are left out, never stored as 0.

## Limits

- **No account-level daily analytics.** X API v2 has none; follower history is built from daily snapshots and starts on the day the account is connected.
- **Per-post daily analytics** (`GET /2/tweets/analytics`, with `granularity=daily`) exist but cover only posts from the **last 30 days** and cost a request per batch. They are **not used yet**; they may be added as an option in Phase 5 if the cost is acceptable.
- **No audience data** in X API v2.
- **Rate limits.** 429 responses are retried after `retry-after` / `x-rate-limit-reset`.

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/x-live.md](../validation/x-live.md).

1. Enter credentials, connect an account, then run Test Connection.
2. Compare follower, following and post counts with the profile.
3. Confirm the post list pages past 100 posts, and that likes, replies, reposts, quotes, bookmarks and impressions match the post's analytics view.
4. Refresh: set `expires_at` in the past and run Test Connection. Confirm new tokens are stored.
5. Revoke: disconnect, then confirm the app is gone from "Connected apps" in the X settings.
6. Note the credits used by one full synchronisation in the developer console.

## Sources

- OAuth 2.0 Authorization Code with PKCE: https://docs.x.com/fundamentals/authentication/oauth-2-0/authorization-code
- Get my user: https://docs.x.com/x-api/users/get-my-user
- Get posts of a user: https://docs.x.com/x-api/users/get-posts
- Get posts by IDs: https://docs.x.com/x-api/posts/get-posts-by-ids
- Post analytics: https://docs.x.com/x-api/posts/get-post-analytics
- Pricing: https://docs.x.com/x-api/getting-started/pricing
- Rate limits: https://docs.x.com/x-api/fundamentals/rate-limits
