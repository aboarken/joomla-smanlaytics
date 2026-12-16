# Administrator Guide

This guide covers version 0.2.0. Platform setup instructions are added with each integration (Phase 4).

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

## Permissions

Like every third-party component, Social Media Analytics is available only to **Administrator** and **Super User** groups after installation, because Joomla's global configuration grants *Access Administration Interface* (`core.manage`) only to Administrators. To give another group access, open **Options → Permissions**. Component-specific actions:

| Action | Allows |
|---|---|
| Access Administration Interface | Opening the component |
| Connect Accounts | Connecting and reauthorising accounts |
| Disconnect Accounts | Disconnecting accounts and deleting their data |
| Manage API Credentials | Entering or replacing platform client IDs and secrets |
| Run Synchronization | Starting manual syncs, retrying failed jobs |
| Manage Reports | Creating, editing and deleting saved reports |
| Export Reports | CSV, Excel and PDF export |
| View Logs and Diagnostics | The Logs and Diagnostics screens |

A Deny at any level overrides an Allow, so explicitly denying *Access Administration Interface* blocks the whole component, including Logs.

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
