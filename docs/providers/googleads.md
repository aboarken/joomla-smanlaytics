# YouTube (Google Ads) integration (`plg_smanlaytics_googleads`)

**Status: Experimental.** Written from the official documentation of the Google Ads API v26 (checked 2026-12-22) and tested with constructed responses in the documented formats. Every call was also sent to the live API with invalid credentials. It has **not yet been validated with a real ad account**.

It collects **paid** figures only, from ads shown on **YouTube** (the `YOUTUBE` part of `segments.ad_network_type`). Search, Display and other networks are left out, because they are not social media.

## Requirements

- A Google Cloud project with the **Google Ads API** enabled. Developer tokens were abolished in September 2026. *Explorer* access is enough; with *Test* access only test accounts can be read (`CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION`).
- A Google account with access to the Google Ads account, directly or through a manager account.
- Use a **separate Google Cloud project** from the YouTube channel integration: revoking access ends it for the whole project.
- While the consent screen is in *Testing*, Google ends access after 7 days and you must reauthorise.

## Permissions and tokens

- **Permissions:** `https://www.googleapis.com/auth/adwords` and `openid`. Google offers no read-only permission for ads; the integration only reads.
- **Tokens:** Access tokens are refreshed automatically. Disconnecting revokes the access at Google.

## Metrics

Per day and per campaign, all marked *paid*:

| Platform metric | Stored as |
|---|---|
| metrics.impressions | `core.impressions` |
| metrics.clicks | `core.clicks` |
| metrics.video_trueview_views | `core.video_views` |
| metrics.cost_micros | `ads.spend` |
| metrics.conversions | `ads.conversions` |
| metrics.conversions_value | `ads.conversion_value` |

Click rate, cost per click and cost per 1,000 impressions are calculated from these totals.

## Limits

- Days follow the ad account's time zone. Recent figures are fetched again for 30 days, because conversions arrive late.
- Google may report part of the YouTube traffic of Performance Max campaigns as `MIXED`; that part is not included.
- Daily figures go back 37 months.

## Validation

Follow [docs/validation/googleads-live.md](../validation/googleads-live.md). Open points:

1. How much YouTube traffic of your Performance Max campaigns is reported as `MIXED`?

## Sources

- https://developers.google.com/google-ads/api/docs/start
