# Facebook and Instagram (Meta Ads) integration (`plg_smanlaytics_metaads`)

**Status: Experimental.** Written from the official documentation of the Meta Marketing API v27.0 (checked 2026-12-22) and tested with constructed responses in the documented formats. Every call was also sent to the live API with invalid credentials. It has **not yet been validated with a real ad account**.

It collects **paid** figures only, from ads on **Facebook, Instagram and Threads**. Each ad account is offered once per platform, for example "Shop (Instagram)", and reads only that platform's part (`publisher_platform`). Messenger, Audience Network and WhatsApp are not included, so the sum can be lower than the Ads Manager total.

## Requirements

- A Meta app of type Business with the **Marketing API**. For your own ad accounts, standard access is enough.
- A role on the ad account that allows viewing performance.

## Permissions and tokens

- **Permissions:** `ads_read`.
- **Tokens:** Meta's long-lived token lasts about 60 days and cannot be refreshed: reauthorise when the account shows *Reauthorisation required*. Disconnecting removes only the `ads_read` permission, so a Facebook Pages connection of the same app keeps working.

## Metrics

Per day and per campaign, all marked *paid*:

| Platform metric | Stored as |
|---|---|
| impressions | `core.impressions` |
| clicks (all clicks) | `core.clicks` |
| inline_post_engagement | `core.engagements` |
| actions: video_view (3 seconds or more) | `core.video_views` |
| spend | `ads.spend` |
| actions: omni_purchase | `metaads.purchases` |
| actions: lead | `metaads.leads` |

Click rate, cost per click and cost per 1,000 impressions are calculated from these totals.

## Limits

- Meta has no single number for conversions, so purchases and leads are stored separately and the *Conversions* column stays empty.
- Reach is not collected: it cannot be added up over days or platforms.
- Days follow the ad account's time zone. The last 28 days are fetched again, because Meta revises them. Daily figures and campaign totals go back 37 months.
- A figure that Meta leaves out is stored as missing, not as 0.

## Validation

Follow [docs/validation/metaads-live.md](../validation/metaads-live.md). Open points:

1. Do your ad accounts appear in the selection? Meta documents the list of a person's ad accounts only by example.

## Sources

- https://developers.facebook.com/documentation/ads-commerce/marketing-api
