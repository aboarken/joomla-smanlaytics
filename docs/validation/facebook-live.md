# Live validation: Facebook Pages

This guide runs the Facebook Pages integration against the real Meta Graph API (v27.0) with a Page you manage.

It takes about 30 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- A **Facebook Page** with **at least 100 likes** (Meta provides Page Insights only from 100 likes) on which your Facebook account has the **ANALYZE** task (for example as the Page's admin).

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload the package of the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest). Open **Components → Social Media Analytics → Platform Integrations** and choose **Configure** for the platform. The screen shows the setup steps and the **OAuth Redirect URI**.

## 2. Create the developer app

Follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/facebook.md](../providers/facebook.md#set-it-up-step-by-step).

## 3. Connect

1. **Platform Integrations → Facebook Pages → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → Facebook Pages**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

Only Pages where you have the ANALYZE task are offered.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *skipped*: Facebook issues no refresh tokens; the long-lived token lasts about 60 days. |
| connection | The Page's name. |
| current values | The Page's follower count. |
| daily metrics | Meta Business Suite → Insights for the same days (days are Pacific Time): post engagements, reactions by type, video views, views, viewers, Page views, follows and unfollows. |
| posts | The Page's newest posts; "more pages" if there are more than 100. |
| post metrics | Views, viewers, clicks, reactions and shares of those posts. |
| audience | Empty: no audience breakdown is collected for Facebook yet. |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. Reauthorise as the same Facebook user: it works. As another user: it is refused.
2. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
3. Note the Page token behaviour: run **Test Connection** again after 7 days (see open point 1).
4. Disconnect the last Page, then check in your Facebook settings (*Business integrations* or *Apps and websites*) that the app's permissions `pages_read_user_content` and `read_insights` were removed.

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/facebook.md`):

1. **Page token expiry**: Meta's guides disagree on whether Page tokens expire. Does Test Connection still work after 7 days?
2. **Metrics after the June 2026 deprecations**: does every daily metric in the report return data?
3. **Day boundaries**: does one day in the report match the same day in Meta Business Suite?

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
