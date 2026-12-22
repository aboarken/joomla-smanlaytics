# Pinterest (Ads) integration (`plg_smanlaytics_pinterestads`)

**Status: Experimental.** Written from the official documentation of the Pinterest API v5 (checked 2026-12-22) and tested with constructed responses in the documented formats. Every call was also sent to the live API with invalid credentials. It has **not yet been validated with a real ad account**.

It collects **paid** figures only, from every ad account the signed-in user can access.

## Requirements

- A Pinterest app with Trial (1,000 requests per day) or Standard access. The app of the Pinterest integration can be used.
- Access to the ad account.

## Permissions and tokens

- **Permissions:** `ads:read`, `user_accounts:read`.
- **Tokens:** Refreshed automatically. Disconnecting revokes both tokens.

## Metrics

Per day and per campaign, all marked *paid*:

| Platform metric | Stored as |
|---|---|
| IMPRESSION_1 | `core.impressions` |
| OUTBOUND_CLICK_1 | `core.clicks` |
| ENGAGEMENT_1 | `core.engagements` |
| VIDEO_MRC_VIEWS_1 | `core.video_views` |
| SPEND_IN_MICRO_DOLLAR (in the account's currency) | `ads.spend` |
| TOTAL_CONVERSIONS | `ads.conversions` |

Click rate, cost per click and cost per 1,000 impressions are calculated from these totals.

## Limits

- Pinterest reports only the **last 90 days**. Older days are kept once collected.
- Campaign totals also cover the last 90 days, not the whole campaign. The screen says so.
- Days are UTC days. The last 30 days are fetched again.
- What people do later with a saved ad ("earned" results, the `_2` columns) is not included.

## Validation

Follow [docs/validation/pinterestads-live.md](../validation/pinterestads-live.md). Open points:

1. Is spend shown in the ad account's own currency?

## Sources

- https://developers.pinterest.com/docs/analytics-and-reports/ads-reporting/
- https://github.com/pinterest/api-description
