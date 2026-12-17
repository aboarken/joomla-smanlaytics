# Live validation: Instagram

This guide runs the Instagram integration (Instagram API with Facebook Login, Graph API v27.0) against the real API with your professional account.

It takes about 30 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla 6 site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- An Instagram **Business or Creator** account **linked to a Facebook Page** you manage. At least 100 followers to check the audience breakdown.
- It can be the same Meta app as for Facebook Pages.

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload `pkg_smanlaytics-1.0.0-rc3.zip` (or newer). Open **Components → Social Media Analytics → Platform Integrations** and copy the **OAuth Redirect URI** shown there (it ends in `task=oauth.callback`). The platform must be given this exact address.

## 2. Create the developer app

1. In the [Meta App Dashboard](https://developers.facebook.com/apps/), create an app and add **Facebook Login**. Keep it in **development mode**: then the permissions below work for people who have a role on the app, without App Review.
2. Make sure your own Facebook account has a role on the app (as its creator you are an admin).
3. In the product's settings, add the redirect URI from step 1 to the allowed OAuth redirect URIs.
4. Request the permissions `instagram_basic`, `instagram_manage_insights`, `pages_show_list`, `pages_read_engagement` (all read-only).
5. Copy the **App ID** (the client ID) and the **App Secret** from the app's basic settings.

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
