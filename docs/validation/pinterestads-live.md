# Live validation: Pinterest (Ads)

This guide checks the integration against the real API with your own ad account. The report it produces contains **no tokens or secrets**, but it does contain your advertising figures.

## What you need

- A Joomla site with the extension that you can sign in to over **HTTPS**.
- A Pinterest ad account with campaigns in the last 90 days.
- See *Requirements* in [docs/providers/pinterestads.md](../providers/pinterestads.md).

Enter the client secret only in the Joomla form. Never send it, or a token, to anyone.

## Steps

1. Install the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest).
2. Create the app and enter its credentials: follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/pinterestads.md](../providers/pinterestads.md#set-it-up-step-by-step).
3. **Social Accounts → Connect Account → Pinterest (Ads)**: sign in, approve, choose the ad accounts, then run **Test Connection**.
4. **Logs and Diagnostics → Validate Integration**: choose the account and run it. *Current values* and *audience* are empty for ads; every other step should say *ok*.
5. Compare the daily metrics and campaign totals with Pinterest Ads Manager for the same days, paid results only.
6. Run **Sync Now** and look at **Organic and Paid**.
7. Disconnect the account and check at the platform that the access is gone.

## Open points to settle

1. Is spend shown in the ad account's own currency?

## Report back

Send the text report and note any figure that differs, with the day and the platform's own value.
