# TikTok (Ads) integration (`plg_smanlaytics_tiktokads`)

**Status: Experimental.** Written from the official documentation of the TikTok API for Business v1.3 (checked 2026-12-22) and tested with constructed responses in the documented formats. Every call was also sent to the live API with invalid credentials. It has **not yet been validated with a real ad account**.

It collects **paid** figures only, from auction ads of every advertiser account you authorise.

## Requirements

- A developer app at **TikTok for Business** (business-api.tiktok.com), which is a different portal from *TikTok for Developers*. TikTok reviews the app, usually in 2 to 3 business days.
- The app permissions *Read Ad Account Information*, *Read Campaigns* and *Consolidated Report*.

## Permissions and tokens

- **Permissions:** Chosen in the app, not requested at sign-in.
- **Tokens:** The sign-in address is specific to your app: copy the **Advertiser authorization URL** from the app into *Platform Integrations → TikTok (Ads) → Configure*. The extension replaces its `state` with a one-time value. The token does not expire. Disconnecting revokes it.

## Metrics

Per day and per campaign, all marked *paid*:

| Platform metric | Stored as |
|---|---|
| impressions | `core.impressions` |
| clicks (to a destination) | `core.clicks` |
| engagements (all clicks) | `core.engagements` |
| video_play_actions | `core.video_views` |
| spend | `ads.spend` |
| conversion | `ads.conversions` |

Click rate, cost per click and cost per 1,000 impressions are calculated from these totals.

## Limits

- A *conversion* is the result each campaign optimises for, so campaigns can count different things.
- Days follow the ad account's time zone. The last 28 days are fetched again.
- Campaigns show their creation date, because TikTok gives no start date for them.

## Validation

Follow [docs/validation/tiktokads-live.md](../validation/tiktokads-live.md). Open points:

1. Which query parameters does your authorization URL contain, and does the sign-in return to Joomla correctly? TikTok documents no fixed format.

## Sources

- https://business-api.tiktok.com/portal/docs
