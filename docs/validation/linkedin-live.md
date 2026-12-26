# Live validation: LinkedIn Pages

This guide runs the LinkedIn Pages integration (Community Management API, version 202611) against the real API with a LinkedIn Page you administer.

It takes about 30 minutes. At the end you have a validation report that contains **no tokens or secrets** and can be shared.

## What you need

- A **Joomla site you can sign in to over HTTPS** (a staging copy is ideal). The platform redirects your browser back to this site after you approve access, so it must be reachable from your browser at an `https://` address.
- A **LinkedIn Page** on which your LinkedIn member has the **administrator** role.

Never send the client secret, tokens or passwords to anyone, and don't paste them into chat. The secret is entered only in the Joomla form, where it is stored encrypted.

## 1. Install

**System → Install → Extensions**, upload the package of the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest). Open **Components → Social Media Analytics → Platform Integrations** and choose **Configure** for the platform. The screen shows the setup steps and the **OAuth Redirect URI**.

## 2. Create the developer app

Follow the steps on the platform's **Configure** screen in Joomla, or the same steps in [docs/providers/linkedin.md](../providers/linkedin.md#set-it-up-step-by-step).

## 3. Connect

1. **Platform Integrations → LinkedIn Pages → Configure**: enter the client ID and secret, enable, save.
2. **Social Accounts → Connect Account → LinkedIn Pages**, sign in at the platform and approve the permissions.
3. Choose the accounts on the selection screen, then run **Test Connection**.

Only Pages you administer are offered.

## 4. Run the validation

**Logs and Diagnostics → Validate Integration**, choose the account, **Validate**. Each step should say *ok*. Where the table below says *skipped* or *Empty*, the platform offers nothing of that kind, and the step shows *skipped* or *warning*. Compare the rest with the platform:

| Step | Compare with |
|---|---|
| token refresh | *skipped* unless your app is an approved partner that receives refresh tokens; otherwise the token lasts 60 days and needs **Reauthorise** after that. |
| connection | The Page's name. |
| current values | The Page's follower count. |
| daily metrics | LinkedIn Page analytics for the same **UTC** days: impressions, unique impressions, clicks, reactions, comments, shares, engagement rate, organic and paid follower gains. Follower gains end 2 days before today. |
| posts | The Page's newest posts; "more pages" if there are more than 100. |
| post metrics | Statistics of those posts. |
| audience | Followers by country, job function, seniority, industry and company size (values are LinkedIn IDs such as `urn:li:geo:…`). |

Copy the text report at the bottom of the page.

## 5. Remaining checks

1. **Social Accounts → Sync Now**, then look at the Overview and Analytics screens.
2. Check in the Developer Portal how many API calls one sync used (daily limits are low at the Development tier).

## Open points to settle

These are things the platform's documentation left unclear (details in `docs/providers/linkedin.md`):

1. **Permission**: would `r_organization_admin` alone be enough instead of `rw_organization_admin`? (Optional: only if you can test with a second app.)
2. **Refresh tokens**: did the token refresh step find a refresh token?

## 6. Report back

Send the text report from step 4 and a short note on each check in step 5: matches or not. If a figure differs, say which figure, which day and the platform's value. Answer the open points too. The report contains IDs, figures and error messages but no tokens or secrets.
