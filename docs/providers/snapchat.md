# Snapchat integration (`plg_smanlaytics_snapchat`)

**Status: Experimental.** It is implemented against Snap's **Marketing API (Ads API v1)** documentation on developers.snap.com, checked 2026-12-17. It is tested with constructed responses in the documented formats and has **not yet been validated against the live API**.

## What is collected: advertising (paid) data only

The integration reads **ad account** reporting. Every figure is labelled **Paid** and is left out of organic totals unless **Options → Include Paid Data in Totals** is on (decision D4).

Organic Snapchat analytics (Public Profile, Stories and Spotlight statistics) are offered through Snap's **Public Profile API**, which is **allowlist-only**: Snap must approve the app's client ID. It is not used. It can be added as a separate integration if your app is allowlisted.

## Requirements

- A **Snap Business Manager** account. You must be an **Organization Admin** to create the OAuth app (Business Details → OAuth apps) and accept the Snap Developer and Business Tools terms. The client secret is shown only once, when the app is created.
- The redirect URI from the Platforms screen registered in the app.
- Scope: `snapchat-marketing-api`. Snap offers **no read-only scope**: this one allows reading and writing. The integration only reads.
- The signed-in user needs a role on each ad account whose reports are read.

## Tokens

- **Authorization.** `https://accounts.snapchat.com/login/oauth2/authorize`, with the one-time `state` check. PKCE is not described by Snap and is not used.
- **Token request.** `POST https://accounts.snapchat.com/login/oauth2/access_token` with `client_id` and `client_secret` in the form.
- **Lifetimes.** Access tokens last **1 hour** and are refreshed automatically. The refresh token's lifetime is not documented; if the refresh response contains a new refresh token, it replaces the old one.
- **Revocation.** Snap documents no revocation endpoint. Disconnecting deletes the tokens locally; remove the app's access in Snap's account settings if required.

## Accounts

`GET /v1/me/organizations?with_ad_accounts=true` lists the ad accounts of every organization the user belongs to; you choose which to add. **Test ad accounts** (`"test": true`, which can never serve ads) are not offered. Each account keeps its own **time zone**, and its days are requested on that time zone's boundaries, including daylight-saving changes. The user's email address in `/v1/me` is not stored.

## Metrics

Daily ad account statistics (`GET /v1/adaccounts/{id}/stats`, `granularity=DAY`), requested in 7-day windows:

| Snap field | Stored as | Notes |
|---|---|---|
| `impressions` | `core.impressions` (paid) | |
| `swipes` | `snapchat.swipes` | swipe-ups |
| `video_views` | `core.video_views` (paid) | |
| `spend` | `snapchat.spend` | converted from micro-currency (÷ 1,000,000) into the ad account's currency |
| `screen_time_millis` | `snapchat.screen_time_seconds` | converted to seconds |

- **Finalised days only.** Snap finalises metrics 48 hours after the end of the day; days after `finalized_data_end_time` are skipped and fetched on a later run.
- **Campaigns** take the place of posts: `GET /v1/adaccounts/{id}/campaigns` (200 per page, `next_link` paging), with lifetime impressions, swipes, video views and spend from `GET /v1/campaigns/{id}/stats?granularity=LIFETIME`.
- **No current-value snapshot or audience data** is collected.
- Reach metrics (`uniques`, `frequency`) are not collected: the documentation pages read did not confirm whether they can be requested per day.

## Errors and limits

- Errors come as `{"request_status": "ERROR", "error_code": …, "display_message": …}`, sometimes with HTTP 200; both are treated as errors.
- HTTP 401 marks the account "Reauthorisation required". HTTP 429 pauses Snapchat synchronisation; Snap documents no reset header, so the pause is 15 minutes.
- Rate limits: about 20 requests per second per app and 10 per second per token.

## Open points (check against the live API)

1. The exact wrapper of the `/v1/me` response (the integration accepts both `{"me": {…}}` and a flat object).
2. Whether DAY statistics accept ranges longer than 7 days (would reduce requests).
3. The refresh token's lifetime and whether it changes on refresh.

## Validation checklist

Step-by-step instructions, including the developer app setup and what to compare: [docs/validation/snapchat-live.md](../validation/snapchat-live.md).

1. Connect, choose an ad account, then run Test Connection.
2. Sync Now, then compare impressions, swipes, video views and spend for one finalised day with Ads Manager, in the ad account's time zone.
3. Check that campaign totals match Ads Manager's lifetime figures.
4. Wait more than an hour (or set `expires_at` in the past) and run Test Connection; confirm a new access token is stored.

## Sources

- Introduction: https://developers.snap.com/api/marketing-api/Ads-API/introduction
- Authentication: https://developers.snap.com/marketing-api/Ads-API/authentication
- Organizations / Ad accounts: https://developers.snap.com/marketing-api/Ads-API/organizations, https://developers.snap.com/marketing-api/Ads-API/ad-accounts
- Measurement: https://developers.snap.com/marketing-api/Ads-API/measurement
- API patterns (paging): https://developers.snap.com/marketing-api/Ads-API/api-patterns
- Errors / Rate limits: https://developers.snap.com/marketing-api/Ads-API/errors, https://developers.snap.com/marketing-api/Ads-API/rate-limits
- Public Profile API (not used): https://developers.snap.com/marketing-api/Public-Profile-API/Introduction
