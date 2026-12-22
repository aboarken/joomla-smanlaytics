# X (Ads) integration (`plg_smanlaytics_xads`)

**Status: Experimental.** Written from the official documentation of the X Ads API v12 (checked 2026-12-22) and tested with constructed responses in the documented formats. Every call was also sent to the live API with invalid credentials. It has **not yet been validated with a real ad account**.

It collects **paid** figures only, from every ad account the signed-in user can access.

## Requirements

- An X developer app with approved **Ads API** access. Use a **separate app** from the X integration: X keeps one sign-in per user and app.
- Access to the ad account.

## Permissions and tokens

- **Permissions:** `ads.read`, `offline.access`.
- **Tokens:** Refreshed automatically. Disconnecting revokes both tokens.

## Metrics

Per day and per campaign, all marked *paid*:

| Platform metric | Stored as |
|---|---|
| impressions | `core.impressions` |
| url_clicks | `core.clicks` |
| engagements | `core.engagements` |
| video_total_views | `core.video_views` |
| billed_charge_local_micro | `ads.spend` |

Click rate, cost per click and cost per 1,000 impressions are calculated from these totals.

## Limits

- X has no totals per account or per campaign lifetime. Account figures are the sum of the campaigns that were active; campaign totals cover the last 28 days, and the screen says so.
- X offers no single number for conversions, so that column stays empty.
- If an ad account is billed in several currencies, spend is left out.
- Days follow the ad account's time zone, using today's offset. The last 14 days are fetched again.
- X allows few requests for the list of ad accounts (5 per 15 minutes), so repeated sign-ins can fail for a while.

## Validation

Follow [docs/validation/xads-live.md](../validation/xads-live.md). Open points:

1. Do the daily figures around a change of daylight-saving time match X Ads Manager?

## Sources

- https://docs.x.com/x-ads-api/introduction
