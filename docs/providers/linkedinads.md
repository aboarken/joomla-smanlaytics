# LinkedIn (Ads) integration (`plg_smanlaytics_linkedinads`)

**Status: Experimental.** Written from the official documentation of the LinkedIn Advertising API, version 202611 (checked 2026-12-22) and tested with constructed responses in the documented formats. Every call was also sent to the live API with invalid credentials. It has **not yet been validated with a real ad account**.

It collects **paid** figures only, from every ad account the signed-in member can access. Test accounts are left out.

## Requirements

- A LinkedIn app with the **Advertising API** product, approved by LinkedIn. Use a **separate app** from the LinkedIn Pages integration.
- A role on the ad account (Viewer is enough to read).

## Permissions and tokens

- **Permissions:** `r_ads`, `r_ads_reporting`, `r_basicprofile` (to recognise the signed-in member).
- **Tokens:** Refreshed automatically where LinkedIn issues a refresh token. LinkedIn has no revocation call: remove the app under *Settings → Data privacy → Permitted services* after disconnecting.

## Metrics

Per day and per campaign, all marked *paid*:

| Platform metric | Stored as |
|---|---|
| impressions | `core.impressions` |
| clicks | `core.clicks` |
| totalEngagements | `core.engagements` |
| videoViews | `core.video_views` |
| costInLocalCurrency | `ads.spend` |
| externalWebsiteConversions | `ads.conversions` |
| conversionValueInLocalCurrency | `ads.conversion_value` |
| oneClickLeads | `linkedinads.leads` |

Click rate, cost per click and cost per 1,000 impressions are calculated from these totals.

## Limits

- **One year of storage.** LinkedIn allows this data to be kept for at most one year. The *Delete old data* task deletes older LinkedIn figures, for this integration and for LinkedIn Pages.
- Days are UTC days. The last 30 days are fetched again.
- LinkedIn answers with an empty report, not an error, when access to the reporting is missing.

## Validation

Follow [docs/validation/linkedinads-live.md](../validation/linkedinads-live.md). Open points:

1. Does LinkedIn return daily figures older than 6 months?

## Sources

- https://learn.microsoft.com/en-us/linkedin/marketing/integrations/ads-reporting/ads-reporting
