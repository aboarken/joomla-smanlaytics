# Live validation: X

This guide runs the X integration (X API v2) against the real API with your X account. **X bills API usage per request**: one Validate run makes about six billable requests.

It takes about 20 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- An **X account** with some posts.
- An X developer account with **API credits** (pay-per-use).

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload the package of the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest). Open **Components → Social Media Analytics → Platform Integrations** and choose **Configure** for the platform. The screen shows the setup steps and the **OAuth Redirect URI**.

## 2. Create the developer app

Follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/x.md](../providers/x.md#set-it-up-step-by-step).

## 3. Connect

1. **Platform Integrations → X → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → X**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *ok*: X access tokens last 2 hours and are refreshed with the refresh token. |
| connection | Your @username. |
| current values | Followers, following, post count and listed count on your profile. |
| daily metrics | Empty: X API v2 has no account-level daily analytics. |
| posts | Your newest posts; "more pages" if there are more than 100. |
| post metrics | Impressions, likes, replies, reposts, quotes and bookmarks in each post's analytics view. |
| audience | Empty: not offered by X API v2. |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
2. Note the credits used by the Validate run and by one sync in the developer console.
3. Disconnect, then check that the app is gone from *Connected apps* in your X settings.

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/x.md`):

1. **Refresh token rotation**: does the token refresh step say the refresh token was kept or replaced?

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
