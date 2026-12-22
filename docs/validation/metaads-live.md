# Live validation: Facebook and Instagram (Meta Ads)

This guide checks the integration against the real API with your own ad account. The report it produces contains **no tokens or secrets**, but it does contain your advertising figures.

## What you need

- A Joomla site with the extension that you can sign in to over **HTTPS**.
- A Meta ad account with recent campaigns.
- See *Requirements* in [docs/providers/metaads.md](../providers/metaads.md).

Enter the client secret only in the Joomla form. Never send it, or a token, to anyone.

## Steps

1. Install version 1.1.0 or newer, open **Platform Integrations** and copy the **OAuth Redirect URI**.
2. On [developers.facebook.com](https://developers.facebook.com/apps/), create or open a Business app and add the Marketing API and Facebook Login.
3. Add the redirect URI from step 1 to the valid OAuth redirect URIs.
4. **Platform Integrations → Facebook and Instagram (Meta Ads) → Configure**: enter the credentials, enable, save.
5. **Social Accounts → Connect Account → Facebook and Instagram (Meta Ads)**: sign in, approve, choose the ad accounts, then run **Test Connection**.
6. **Logs and Diagnostics → Validate Integration**: choose the account and run it. *Current values* and *audience* are empty for ads; every other step should say *ok*.
7. Compare the daily metrics and campaign totals with Ads Manager with the breakdown *By delivery → Platform*, for the same days.
8. Run **Sync Now** and look at **Organic and Paid**.
9. Disconnect the account and check at the platform that the access is gone.

## Open points to settle

1. Do your ad accounts appear in the selection? Meta documents the list of a person's ad accounts only by example.

## Report back

Send the text report and note any figure that differs, with the day and the platform's own value.
