# Live validation: Pinterest

This guide runs the Pinterest integration (API v5) against the real API with your Pinterest business account.

It takes about 25 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla 6 site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- A **Pinterest business account** with some Pins and recent activity.
- **Two-factor authentication** on the Pinterest account that owns the app (Pinterest requires it for revoking tokens).

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload `pkg_smanlaytics-1.0.0-rc3.zip` (or newer). Open **Components → Social Media Analytics → Platform Integrations** and copy the **OAuth Redirect URI** shown there (it ends in `task=oauth.callback`). The platform must be given this exact address.

## 2. Create the developer app

1. On [developers.pinterest.com](https://developers.pinterest.com/apps/), create an app. New apps start with **Trial** access (1,000 requests per day), which is enough. Analytics are not available in Pinterest's sandbox, so use the production API.
2. Add the redirect URI from step 1 to the app's redirect URIs.
3. The permissions used are `user_accounts:read`, `boards:read` and `pins:read`.
4. Copy the **App ID** and **App secret key**.

## 3. Connect

1. **Platform Integrations → Pinterest → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → Pinterest**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *ok*: both tokens are replaced (continuous refresh). |
| connection | Your account name. |
| current values | Followers, following, monthly views and Pin count. |
| daily metrics | Pinterest Analytics for the same **UTC** days: impressions, engagements, Pin clicks, outbound clicks, saves, engagement rate. Days Pinterest has not finalised yet are left out. |
| posts | Your newest Pins; "more pages" if there are more than 250. |
| post metrics | Lifetime impressions, clicks, saves, reactions and comments of those Pins. |
| audience | Empty: Pinterest offers audience insights for ad accounts only. |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
2. Disconnect, then check with Pinterest's Token Debugger (in the developer site) that the token no longer works.

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/pinterest.md`):

1. None beyond the comparisons above.

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
