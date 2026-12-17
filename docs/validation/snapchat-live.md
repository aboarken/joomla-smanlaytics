# Live validation: Snapchat Ads

This guide runs the Snapchat Ads integration (Marketing API v1) against the real API with an ad account. All figures are **advertising (paid)** data.

It takes about 25 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla 6 site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- A **Snap Business Manager** account in which you are an **Organization Admin**.
- An **ad account** with spend in the last week (test ad accounts are not offered, because they never serve ads).

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload `pkg_smanlaytics-1.0.0-rc3.zip` (or newer). Open **Components → Social Media Analytics → Platform Integrations** and copy the **OAuth Redirect URI** shown there (it ends in `task=oauth.callback`). The platform must be given this exact address.

## 2. Create the developer app

1. In [Snap Business Manager](https://business.snapchat.com/), open **Business Details** and create an **OAuth app**. You must accept the Snap Developer and Business Tools terms.
2. Add the redirect URI from step 1 as the app's redirect URI.
3. Copy the **client ID** and the **client secret**. Snap shows the secret **only once**, when the app is created.
4. The scope used is `snapchat-marketing-api`. Snap has no read-only scope; the integration only reads.

## 3. Connect

1. **Platform Integrations → Snapchat Ads → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → Snapchat Ads**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

Every ad account of every organization you belong to is offered, except test ad accounts.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *ok*: Snap access tokens last 1 hour. |
| connection | The ad account's name. |
| current values | Empty: no current values are collected for ad accounts. |
| daily metrics | Ads Manager for the same days **in the ad account's time zone**: impressions, swipes, video views, spend (in the account currency) and screen time. Only days Snap has finalised (48 hours) are included, so the newest days may be missing. |
| posts | Your campaigns (they take the place of posts). |
| post metrics | Lifetime impressions, swipes, video views and spend of those campaigns in Ads Manager. |
| audience | Empty: not collected for ad accounts. |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens (tick **Include paid data**).

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/snapchat.md`):

1. **`/v1/me` response**: did the connection succeed with your name (the response wrapper was not documented)?
2. **Refresh token**: does the token refresh step say the refresh token was kept or replaced?

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
