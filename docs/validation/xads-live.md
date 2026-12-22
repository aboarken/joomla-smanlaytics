# Live validation: X (Ads)

This guide checks the integration against the real API with your own ad account. The report it produces contains **no tokens or secrets**, but it does contain your advertising figures.

## What you need

- A Joomla site with the extension that you can sign in to over **HTTPS**.
- An X ad account with campaigns in the last weeks.
- See *Requirements* in [docs/providers/xads.md](../providers/xads.md).

Enter the client secret only in the Joomla form. Never send it, or a token, to anyone.

## Steps

1. Install version 1.1.0 or newer, open **Platform Integrations** and copy the **OAuth Redirect URI**.
2. In the [X developer console](https://console.x.com/), create a separate app, apply for Ads API access, and enable OAuth 2.0 as a confidential client.
3. Add the redirect URI from step 1.
4. **Platform Integrations → X (Ads) → Configure**: enter the credentials, enable, save.
5. **Social Accounts → Connect Account → X (Ads)**: sign in, approve, choose the ad accounts, then run **Test Connection**.
6. **Logs and Diagnostics → Validate Integration**: choose the account and run it. *Current values* and *audience* are empty for ads; every other step should say *ok*.
7. Compare the daily metrics and campaign totals with X Ads Manager for the same days.
8. Run **Sync Now** and look at **Organic and Paid**.
9. Disconnect the account and check at the platform that the access is gone.

## Open points to settle

1. Do the daily figures around a change of daylight-saving time match X Ads Manager?

## Report back

Send the text report and note any figure that differs, with the day and the platform's own value.
