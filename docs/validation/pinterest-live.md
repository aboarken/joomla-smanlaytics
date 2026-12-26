# Live validation: Pinterest

This guide runs the Pinterest integration (API v5) against the real API with your Pinterest business account.

It takes about 25 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- A **Pinterest business account** with some Pins and recent activity.
- **Two-factor authentication** on the Pinterest account that owns the app (Pinterest requires it for revoking tokens).

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload the package of the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest). Open **Components → Social Media Analytics → Platform Integrations** and choose **Configure** for the platform. The screen shows the setup steps and the **OAuth Redirect URI**.

## 2. Create the developer app

Follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/pinterest.md](../providers/pinterest.md#set-it-up-step-by-step).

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
