# Administrator Guide

This guide covers version 0.4.0. Setup instructions for each platform are added with its integration (Phase 4).

## Installation

1. Upload `pkg_smanlaytics.zip` in **System → Install → Extensions**.
2. The installer stops with a message if PHP is older than 8.3 or Joomla is older than 6.0.
3. Installing an older version over a newer one is refused.

Re-uploading the same or a newer package updates the extension. Your settings and stored data are kept.

## Uninstallation

Uninstall **Social Media Analytics Package** in **System → Manage → Extensions**. The component cannot be uninstalled separately from the package. Uninstalling deletes every `#__smanlaytics_*` table, including all collected history and stored credentials.

## Screens

| Menu item | Purpose |
|---|---|
| Overview | Setup checklist, account health, sync status |
| Social Accounts | Connected accounts, their status, last successful sync, token expiry |
| Platform Integrations | Supported platforms, whether their plugin is installed, whether app credentials are entered |
| Analytics | Charts and comparisons (once data exists) |
| Content Performance | Posts, videos and other content with their metrics |
| Audience Insights | Demographic and geographic breakdowns, where a platform provides them |
| Reports | Saved reports and exports |
| Synchronization | Sync job queue and history |
| Settings | Component Options |
| Logs and Diagnostics | Sanitized sync/API log and environment checks |

Every screen shows an explicit empty state until real data exists. The extension never displays sample or estimated figures.

## Connecting accounts

1. **Check the platform's provider plugin is enabled.** It belongs to the *Social Media Analytics* plugin group and is installed with the package. Platform setup guides are in `docs/providers/`, for example [YouTube](providers/youtube.md).
2. **Create a developer app on the platform.** Register the **OAuth Redirect URI** shown under **Platform Integrations** as the app's redirect or callback URL. It is the same URL for every platform, for example:
   `https://www.example.com/administrator/index.php?option=com_smanlaytics&task=oauth.callback`
   Most platforms require HTTPS for this URL.
3. **Enter the app credentials.** In **Platform Integrations → Configure**, enter the app's client ID and client secret and enable the platform. The secret is stored encrypted and never displayed again; leave the field empty to keep it.
4. **Connect.** In **Social Accounts → Connect Account**, choose the platform, sign in at the platform and approve the requested permissions.
5. **Choose accounts.** Back on the site, select the pages, channels or profiles to add. Any you don't select are not stored, and an unconfirmed selection expires after one hour.

Account actions:

| Action | What it does |
|---|---|
| **Test Connection** | Makes a lightweight API call with the stored token, refreshing the token first if it has expired. |
| **Reauthorise** | Signs in at the platform again when access expired or was revoked. You must sign in as the same platform user as before. |
| **Disconnect** | Deletes the account, its tokens and all analytics collected for it. If no other account uses the same authorisation, it is revoked at the platform (where the platform supports revocation) and deleted. |
| **Unpublish** | Keeps the account and its data but excludes it from synchronisation. |

## Encryption keys

Tokens and client secrets are encrypted with a key derived from the **site secret** in `configuration.php`. You can use a key file instead:

1. Create the key file outside the web root, for example: `php -r "echo base64_encode(random_bytes(32));" > /var/lib/joomla-keys/smanlaytics.key`
2. Make the file readable by the web server only.
3. Enter its absolute path in **Options → Security → Encryption Key File**.

Changing the site secret or the key file makes every stored token and secret unreadable. After such a change:
- Diagnostics still passes, because it checks the new key.
- Each platform asks for its client secret again.
- Each account changes to "Reauthorisation required".

Changing the site secret also signs out every administrator.

## Permissions

Like every third-party component, Social Media Analytics is available only to **Administrator** and **Super User** groups after installation, because Joomla's global configuration grants *Access Administration Interface* (`core.manage`) only to Administrators. To give another group access, open **Options → Permissions**. Component-specific actions:

| Action | Allows |
|---|---|
| Access Administration Interface | Opening the component |
| Connect Accounts | Connecting, reauthorising and testing accounts |
| Disconnect Accounts | Disconnecting accounts and deleting their data |
| Manage API Credentials | Entering or replacing platform client IDs and secrets |
| Run Synchronization | Starting manual syncs, retrying failed jobs |
| Manage Reports | Creating, editing and deleting saved reports |
| Export Reports | CSV, Excel and PDF export |
| View Logs and Diagnostics | The Logs and Diagnostics screens |

A Deny at any level overrides an Allow, so explicitly denying *Access Administration Interface* blocks the whole component, including Logs.

## Audit trail

Connecting, reauthorising and disconnecting accounts, and changes to platform credentials, are recorded in **Users → User Actions Log**. *Social Media Analytics* is added to **User Actions Log → Options → Events To Log** on installation; remove it there to stop recording. The component's own **Logs** screen records synchronisation and API messages. Tokens and secrets are removed from these messages before they are stored.

## Options

| Option | Default | Notes |
|---|---|---|
| Default Date Range | Last 30 days | |
| Include Paid Data in Totals | No | Advertising data, such as Snapchat Ads, is always labelled paid. |
| Re-fetch Recent Days | 3 | Platforms revise recent figures. |
| Initial History (days) | 90 | Platforms may provide less. |
| Maximum Retry Attempts | 5 | |
| API Request Timeout | 30 s | |
| Keep Logs (days) | 90 | |
| Keep Daily Post Snapshots (days) | 365 | The latest value of every post is always kept. |
| Dashboard Cache (minutes) | 15 | |
| Encryption Key File | (empty) | If empty, the key is derived from the site secret in `configuration.php`. Changing this, or the site secret, makes stored tokens unreadable, and all accounts must be reauthorised. |
| Debug Logging | No | Tokens and secrets are never logged. |

## Diagnostics

**Logs and Diagnostics → Diagnostics** checks:
- PHP and Joomla versions
- libsodium
- the site secret
- HTTPS (needed for OAuth redirect URLs)
- an HTTP transport
- all database tables
- the Task Scheduler and its triggers
- the synchronization task plugin
- enabled provider plugins
