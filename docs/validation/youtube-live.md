# Live validation: YouTube

This guide runs the YouTube integration against the real YouTube APIs with your own channel. It takes about 30 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla site you can sign in to over HTTPS** (a staging copy is ideal). Google redirects your browser back to this site after you approve access, so the site must be reachable from your browser at an `https://` address.
- A **YouTube channel you own** with at least a few videos and some views in the last two weeks. More than 50 videos also tests paging.
- The **Google account that owns the channel**.
- The package of the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest).

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload the package. Then open **Components → Social Media Analytics → Platform Integrations** and choose **Configure** for the platform. The screen shows the setup steps and the **OAuth Redirect URI**.

## 2. Create the Google Cloud app

Follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/youtube.md](../providers/youtube.md#set-it-up-step-by-step).

## 3. Connect

1. **Platform Integrations → YouTube → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → YouTube**. Sign in with the channel owner's account. Google shows an "unverified app" warning for apps in Testing; continue. Approve the three permissions.
3. Choose the channel on the selection screen.

Checklist items 1–3 (see `docs/providers/youtube.md`): the consent screen listed the three permissions; the channel name and handle are right; **Test Connection** succeeds.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the channel, **Validate**. Every step should say *ok*:

| Step | Compare with |
|---|---|
| token refresh | A new access token was issued (checklist item 5). |
| connection | The channel name. |
| current values | Subscribers, video count and total views in YouTube Studio (subscribers are rounded to three significant figures by YouTube). |
| daily metrics | YouTube Studio → Analytics → Advanced mode, the same 7 days. **YouTube days are Pacific Time.** Views, watch time, likes, comments, shares, subscribers gained and lost. |
| posts | Your newest uploads, with dates; "more pages: yes" if you have more than 50 videos. |
| post metrics | Views, likes and comments of those videos in YouTube Studio → Content. |
| audience | Studio → Analytics → Audience: age/gender and country (YouTube hides small audiences; an empty breakdown can be correct for small channels). |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Reauthorise** the channel with the same Google account: it works. Reauthorise with a different Google account: it is refused.
2. **Synchronise**: **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
3. **Quota**: Google Cloud Console → APIs & Services → YouTube Data API v3 → Quotas. One sync should use only a few units (well under the 10,000 daily default).
4. **Disconnect** the channel, then check that the app is no longer listed under [Third-party apps with account access](https://myaccount.google.com/connections).

## 6. Report back

Send the text report from step 4 and a short note on each item of step 5: matches or not, and any differences you saw. If something did not match, say which figure, which day, and the value in YouTube Studio. The report contains IDs, figures and error messages but no tokens or secrets.
