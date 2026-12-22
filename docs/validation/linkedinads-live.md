# Live validation: LinkedIn (Ads)

This guide checks the integration against the real API with your own ad account. The report it produces contains **no tokens or secrets**, but it does contain your advertising figures.

## What you need

- A Joomla site with the extension that you can sign in to over **HTTPS**.
- A LinkedIn ad account with recent campaigns.
- See *Requirements* in [docs/providers/linkedinads.md](../providers/linkedinads.md).

Enter the client secret only in the Joomla form. Never send it, or a token, to anyone.

## Steps

1. Install version 1.1.0 or newer, open **Platform Integrations** and copy the **OAuth Redirect URI**.
2. On [developer.linkedin.com](https://developer.linkedin.com/), create an app and request the **Advertising API** product.
3. Add the redirect URI from step 1 under *Auth*.
4. **Platform Integrations → LinkedIn (Ads) → Configure**: enter the credentials, enable, save.
5. **Social Accounts → Connect Account → LinkedIn (Ads)**: sign in, approve, choose the ad accounts, then run **Test Connection**.
6. **Logs and Diagnostics → Validate Integration**: choose the account and run it. *Current values* and *audience* are empty for ads; every other step should say *ok*.
7. Compare the daily metrics and campaign totals with Campaign Manager for the same **UTC** days.
8. Run **Sync Now** and look at **Organic and Paid**.
9. Disconnect the account and check at the platform that the access is gone.

## Open points to settle

1. Does LinkedIn return daily figures older than 6 months?

## Report back

Send the text report and note any figure that differs, with the day and the platform's own value.
