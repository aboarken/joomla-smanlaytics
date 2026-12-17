# Live validation: Threads

This guide runs the Threads integration against the real Threads API with your Threads profile.

It takes about 25 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla 6 site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- A **Threads profile** (one sign-in covers one profile).

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload `pkg_smanlaytics-1.0.0-rc3.zip` (or newer). Open **Components → Social Media Analytics → Platform Integrations** and copy the **OAuth Redirect URI** shown there (it ends in `task=oauth.callback`). The platform must be given this exact address.

## 2. Create the developer app

1. In the [Meta App Dashboard](https://developers.facebook.com/apps/), create an app with the **Threads** use case. Keep it in development mode and make sure your Threads account has a role on the app (Threads may ask you to accept the invitation in its settings).
2. In the Threads use case settings, add the redirect URI from step 1 as an allowed redirect/callback URL.
3. Request the permissions `threads_basic` and `threads_manage_insights`.
4. Copy the Threads **App ID** and **App Secret**.

## 3. Connect

1. **Platform Integrations → Threads → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → Threads**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *ok*: Threads exchanges the token for a new one valid about 60 days (refreshable after the token is 24 hours old; run Validate again the next day if it fails on the first day). |
| connection | Your Threads username. |
| current values | Your follower count. |
| daily metrics | Threads insights for the same days: profile views, likes, replies, reposts, quotes and link clicks. |
| posts | Your newest threads; reposts of other people's posts are marked as reposts. |
| post metrics | Likes, replies, reposts and quotes of those threads. |
| audience | Empty: not collected for Threads yet. |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
2. Reauthorise works with the same account.

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/threads.md`):

1. **Day mapping**: do profile views per day match the Threads app?
2. **Daily totals**: do likes, replies, reposts, quotes and clicks per day match?
3. **Post views and shares**: does the post metrics step show `views` or `shares` (Meta marks them "in development")?

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
