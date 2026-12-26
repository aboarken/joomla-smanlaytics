# Live validation: Instagram

This guide runs the Instagram integration (Instagram API with Facebook Login, Graph API v27.0) against the real API with your professional account.

It takes about 30 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- An Instagram **Business or Creator** account **linked to a Facebook Page** you manage. At least 100 followers to check the audience breakdown.
- It can be the same Meta app as for Facebook Pages.

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload the package of the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest). Open **Components → Social Media Analytics → Platform Integrations** and choose **Configure** for the platform. The screen shows the setup steps and the **OAuth Redirect URI**.

## 2. Create the developer app

Follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/instagram.md](../providers/instagram.md#set-it-up-step-by-step).

## 3. Connect

1. **Platform Integrations → Instagram → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → Instagram**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

Every Instagram account linked to one of your Pages is offered; Pages without one are not.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *skipped*: the integration uses the Facebook user token, which has no refresh token. |
| connection | The account's username. |
| current values | Followers, following and number of posts in the Instagram app. |
| daily metrics | Instagram insights for the same days (Pacific Time): reach, views, likes, comments, shares, saves, total interactions, accounts engaged, profile link taps. Instagram may lag up to 48 hours. |
| posts | Your newest posts, reels and stories. |
| post metrics | Insights of those posts. Albums show likes and comments only. |
| audience | Follower demographics by country, city, age and gender (only with 100 or more followers). |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
2. When the Facebook user token expires (about 60 days), the account changes to *Reauthorisation required*, and **Reauthorise** restores it.

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/instagram.md`):

1. **Field access**: are followers, following and post count returned (current values step)?
2. **`comments`**: Meta marks it "in development". Does the daily metrics step show comments?
3. **Day boundaries**: does one day match Instagram's insights for that day?

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
