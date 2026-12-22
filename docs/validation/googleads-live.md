# Live validation: YouTube (Google Ads)

This guide checks the integration against the real API with your own ad account. The report it produces contains **no tokens or secrets**, but it does contain your advertising figures.

## What you need

- A Joomla site with the extension that you can sign in to over **HTTPS**.
- A Google Ads account with campaigns that ran on YouTube.
- See *Requirements* in [docs/providers/googleads.md](../providers/googleads.md).

Enter the client secret only in the Joomla form. Never send it, or a token, to anyone.

## Steps

1. Install version 1.1.0 or newer, open **Platform Integrations** and copy the **OAuth Redirect URI**.
2. In [Google Cloud Console](https://console.cloud.google.com/), create a separate project and enable the **Google Ads API**.
3. Configure the consent screen with yourself as test user, and create an OAuth client of type *Web application* with the redirect URI from step 1.
4. **Platform Integrations → YouTube (Google Ads) → Configure**: enter the credentials, enable, save.
5. **Social Accounts → Connect Account → YouTube (Google Ads)**: sign in, approve, choose the ad accounts, then run **Test Connection**.
6. **Logs and Diagnostics → Validate Integration**: choose the account and run it. *Current values* and *audience* are empty for ads; every other step should say *ok*.
7. Compare the daily metrics and campaign totals with Google Ads → Campaigns, segmented by *Network (with search partners)*: the YouTube row, for the same days.
8. Run **Sync Now** and look at **Organic and Paid**.
9. Disconnect the account and check at the platform that the access is gone.

## Open points to settle

1. How much YouTube traffic of your Performance Max campaigns is reported as `MIXED`?

## Report back

Send the text report and note any figure that differs, with the day and the platform's own value.
