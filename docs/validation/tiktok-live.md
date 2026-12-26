# Live validation: TikTok

This guide runs the TikTok integration (Login Kit for Web and Display API) against the real API with your TikTok account.

It takes about 25 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- A **TikTok account** with some public videos.

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload the package of the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest). Open **Components → Social Media Analytics → Platform Integrations** and choose **Configure** for the platform. The screen shows the setup steps and the **OAuth Redirect URI**.

## 2. Create the developer app

Follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/tiktok.md](../providers/tiktok.md#set-it-up-step-by-step).

## 3. Connect

1. **Platform Integrations → TikTok → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → TikTok**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *ok*: a new access token (and possibly a new refresh token) is issued. |
| connection | Your display name. |
| current values | Followers, following, total likes received and number of videos in the TikTok app. |
| daily metrics | Empty: TikTok's Display API has no daily figures. History is built from daily snapshots after connecting. |
| posts | Your newest public videos; "more pages" if there are more than 20. |
| post metrics | Views, likes, comments and shares of those videos in the app. |
| audience | Empty: not offered by the Display API. |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
2. Disconnect, then check that the app is gone from the account's app permissions in TikTok's settings.

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/tiktok.md`):

1. **Private videos**: does the video list contain only public videos?
2. **Links**: does every video in the posts step say "link ok"?
3. **Rate limits**: did any step fail with a rate-limit error?

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
