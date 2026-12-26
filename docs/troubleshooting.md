# Troubleshooting

Start with **Diagnostics**: it checks PHP and Joomla versions, libsodium, the site secret, HTTPS, the HTTP transport, all database tables, the Task Scheduler and the task plugin, and which provider plugins are enabled. **Logs** shows synchronisation and API messages (tokens and secrets are removed before anything is logged). Each account shows its last error on the **Social Accounts** screen and in its edit form.

## Connecting

| Symptom | Cause and fix |
|---|---|
| A platform has no **Connect** button | Its credentials are missing or the platform is disabled. Enter the client ID and secret in **Platform Integrations → Configure** and enable it. If the platform is listed as "plugin not installed", enable its plugin in **System → Plugins** (group *Social Media Analytics*). |
| The platform says the redirect URI is invalid | Copy the redirect URI shown in **Platform Integrations → Configure** for that platform exactly (including `https://`) into the app settings at the platform. TikTok and LinkedIn use a different address from the other platforms since 1.1.2. |
| "The sign-in could not be verified" after returning from the platform | The sign-in took more than 10 minutes, was opened in another browser or session, or the page was reloaded after it finished. Start **Connect** again. |
| "… did not grant access" | Consent was declined at the platform, or the app lacks the permissions (scopes) the integration requests. Check the app's approved permissions against `docs/providers/<platform>.md`. |
| "Signed in as a different user" when reauthorising | Reauthorisation must use the same platform user as the original connection. Sign out at the platform first, or connect as a new authorisation. |
| No accounts are offered after signing in | The user has no account of the required kind or role (for example, ANALYZE on a Facebook Page, an administrator role on a LinkedIn page, an Instagram professional account linked to a Page, an ad-account role on Snapchat). See the provider documentation. |

## Synchronisation

| Symptom | Cause and fix |
|---|---|
| **Sync Now** is missing | It is in the toolbar of **Social Accounts** and of **Synchronization** (*Sync All Accounts Now*, since 1.1.6). It appears once an account is saved, and only with the *Run Synchronization* permission. In narrow windows, click the gear icon at the top right first. |
| **Sync Now** is greyed out | Tick the account in the list first. |
| "the first part is stored, but there is more to read" | Normal for the first synchronisation of an account with many posts. Click **Sync Now** again until it says *synchronised*, or let the scheduled task finish. |
| Nothing is collected | No scheduled task exists, or the scheduler does not run. Create the *Social Media Analytics - Synchronise accounts* task in **System → Scheduled Tasks** and run the scheduler from cron (`php cli/joomla.php scheduler:run`) or a web cron. **Sync Now** on the Social Accounts screen runs immediately. |
| Jobs stay **Queued** | A platform rate limit paused that platform (see **Logs**), a temporary error is waiting for its retry, or the scheduler is not running. Paused platforms resume by themselves. |
| Job **Partly done** | One part (for example audience data) was refused, usually for a missing permission; the other parts were stored. The account's last error names the part. |
| Account shows **Reauthorisation required** | The platform rejected the token (expired, revoked, password changed, permissions removed). Use **Reauthorise**. Accounts in this state are not synchronised. |
| "Stored token cannot be decrypted" / "The encryption key changed" | The site secret in `configuration.php` or the key file changed. Restore the old key, or reauthorise every account and enter every client secret again. |
| Figures for the last days change | Platforms revise recent days. The last **Re-fetch Recent Days** (default 3) are fetched again on every run; Snapchat days are stored only once Snap has finalised them (after 48 hours). |
| A metric shows "—" or is missing | The platform did not report it for that account or period. Missing values are never shown as 0. Some metrics need a minimum audience size (for example Facebook Pages with fewer than 100 likes have no insights). |
| Followers chart empty for the first days | Followers are snapshots taken at each synchronisation; history starts with the first one. TikTok and X offer no historical follower data. |

## Screens and exports

| Symptom | Cause and fix |
|---|---|
| Totals look lower than at the platform | Totals use only the selected period's complete days (up to yesterday) and only organic data unless **Include paid data** is ticked. Platform consoles often include today and use their own time zone. |
| Dashboard does not update right after a change | Results are cached for **Options → Dashboard Cache** minutes. The cache is cleared after every synchronisation; set the option to 0 to turn caching off. |
| An export stops on a very large range | Exports are streamed, but PHP's `max_execution_time` still applies. Choose a shorter period or a platform/account filter, or raise the limit. A year of daily data for 50 accounts (about 270,000 values) took under 2 seconds as CSV and under 10 seconds as Excel in testing. |
| A Manager cannot see the component, export or run Sync Now | Give the group the corresponding permission in **Options → Permissions** (*Access Administration Interface*, *Export Reports*, *Run Synchronization*, …). |

## Uninstalling

Uninstall **Social Media Analytics Package** in **System → Manage → Extensions**. It removes the component, all its plugins, all its tables (accounts, tokens, collected analytics), its scheduled tasks and its entry in the User Actions Log options. Tokens are deleted, not revoked at the platforms; disconnect accounts first if they should be revoked.
