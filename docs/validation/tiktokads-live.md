# Live validation: TikTok (Ads)

This guide checks the integration against the real API with your own ad account. The report it produces contains **no tokens or secrets**, but it does contain your advertising figures.

## What you need

- A Joomla site with the extension that you can sign in to over **HTTPS**.
- A TikTok ad account with recent campaigns.
- See *Requirements* in [docs/providers/tiktokads.md](../providers/tiktokads.md).

Enter the client secret only in the Joomla form. Never send it, or a token, to anyone.

## Steps

1. Install version 1.1.0 or newer, open **Platform Integrations** and copy the **OAuth Redirect URI**.
2. On [business-api.tiktok.com](https://business-api.tiktok.com/portal/), create an app with the three permissions and the redirect URI from step 1 as its advertiser redirect URL.
3. After approval, copy the App ID, the secret and the **Advertiser authorization URL**.
4. **Platform Integrations → TikTok (Ads) → Configure**: enter the credentials, enable, save.
5. **Social Accounts → Connect Account → TikTok (Ads)**: sign in, approve, choose the ad accounts, then run **Test Connection**.
6. **Logs and Diagnostics → Validate Integration**: choose the account and run it. *Current values* and *audience* are empty for ads; every other step should say *ok*.
7. Compare the daily metrics and campaign totals with TikTok Ads Manager for the same days.
8. Run **Sync Now** and look at **Organic and Paid**.
9. Disconnect the account and check at the platform that the access is gone.

## Open points to settle

1. Which query parameters does your authorization URL contain, and does the sign-in return to Joomla correctly? TikTok documents no fixed format.

## Report back

Send the text report and note any figure that differs, with the day and the platform's own value.
