# Administrator Guide

This guide covers version 1.1.12. Facebook Pages has been confirmed with a real Page; all other platform integrations are still *Experimental* (see the README). Setup instructions for each platform are in `docs/providers/`, and step-by-step live validation guides in `docs/validation/`.

## Installation

1. Upload `pkg_smanlaytics.zip` in **System → Install → Extensions**.
2. The package runs on **Joomla 5.3 or later and Joomla 6**, with **PHP 8.1 or later** (Joomla 6 itself needs PHP 8.3). The installer stops with a message on older Joomla or PHP versions.
3. Installing an older version over a newer one is refused.

**Updates.** From version 1.1.1 on, Joomla finds new versions itself: open **System → Update → Extensions**, choose **Check for Updates**, select *Social Media Analytics* and choose **Update**. Joomla reads the version information and the package from the project's GitHub releases, so the server must be able to reach `github.com` and GitHub's download servers (`*.githubusercontent.com`) over HTTPS. The package is checked against its published checksum before it is installed. Sites with 1.1.0 or older need one last manual update.

Re-uploading the same or a newer package also updates the extension. Your settings and stored data are kept.

## Uninstallation

Uninstall **Social Media Analytics Package** in **System → Manage → Extensions**. The component cannot be uninstalled separately from the package. Uninstalling deletes every `#__smanlaytics_*` table, including all collected history and stored credentials, all the package's plugins and its scheduled tasks.

Uninstalling does not withdraw the access you gave at the platforms. To do that, disconnect the accounts under **Social Accounts** first, or remove the app in the settings of each platform.

**Upgrading Joomla 5 to 6.** The package runs on both versions. Upgrading Joomla itself from 5.4 to 6.2 with the package installed is tested: the extension stays installed and enabled, and all its data and settings are kept. Install the latest package version before upgrading Joomla, and back up the site first, as for any Joomla upgrade.

## Screens

| Menu item | Purpose |
|---|---|
| Overview | Setup checklist, account health, sync status |
| Social Accounts | Connected accounts, their status, last successful sync, token expiry |
| Platform Integrations | Supported platforms, whether their plugin is installed, whether app credentials are entered |
| Organic and Paid | Free and paid results per platform, ad spend, ad accounts and campaigns |
| Analytics | Charts and comparisons (once data exists) |
| Content Performance | Posts, videos and other content with their metrics |
| Audience Insights | Demographic and geographic breakdowns, where a platform provides them |
| Reports | Saved reports and exports |
| Synchronization | Sync job queue and history |
| Settings | Component Options |
| Logs | Sanitized synchronisation and API log |
| Diagnostics | Checks of the whole site (PHP, encryption, HTTPS, scheduled tasks) and **Validate Integration**. Also reachable from Platform Integrations |

Every screen shows an explicit empty state until real data exists. The extension never displays sample or estimated figures.

## Connecting accounts

1. **Check the platform's provider plugin is enabled.** It belongs to the *Social Media Analytics* plugin group and is installed with the package. Platform setup guides are in `docs/providers/`, for example [YouTube](providers/youtube.md).
2. **Create a developer app on the platform.** Open **Platform Integrations → Configure**. The screen lists the setup steps for that platform, with links to the right pages, and the **OAuth Redirect URI** to register in the app. Most platforms require HTTPS for it. The address depends on the platform:
   - TikTok, TikTok (Ads), LinkedIn Pages and LinkedIn (Ads) don't accept an address with parameters: `https://www.example.com/media/com_smanlaytics/oauth/callback.html`
   - all others: `https://www.example.com/administrator/index.php?option=com_smanlaytics&task=oauth.callback`
3. **Enter the app credentials.** In **Platform Integrations → Configure**, enter the app's client ID and client secret and enable the platform. The secret is stored encrypted and never displayed again; leave the field empty to keep it.
4. **Connect.** In **Social Accounts → Connect Account**, choose the platform, sign in at the platform and approve the requested permissions.
5. **Choose accounts.** Back on the site, select the pages, channels or profiles to add. Any you don't select are not stored, and an unconfirmed selection expires after one hour.

Account actions:

| Action | What it does |
|---|---|
| **Test Connection** | Makes a lightweight API call with the stored token, refreshing the token first if it has expired. |
| **Reauthorise** | Signs in at the platform again when access expired or was revoked. You must sign in as the same platform user as before. |
| **Actions → Disconnect** | Deletes the account, its tokens and all analytics collected for it. If no other account uses the same authorisation, it is revoked at the platform (where the platform supports revocation) and deleted. |
| **Sync Now** | Tick one or more accounts first; the button is greyed out until then. Collects their analytics immediately and says for each account what happened. A run stops after about 20 seconds and keeps what it has read: click again to continue, or let the scheduled task finish. **Sync All Accounts Now** on the Synchronization screen does the same for every enabled account. In narrow windows Joomla shows the toolbar after a click on the gear icon at the top right. Needs the *Run Synchronization* permission. |
| **Actions → Disable** | Keeps the account and its data but excludes it from synchronisation. |

## Synchronisation

Analytics are collected by scheduled tasks. Create them once in **System → Scheduled Tasks → New**:

| Task type | Suggested schedule | What it does |
|---|---|---|
| *Social Media Analytics - Synchronise accounts* | every 15 minutes | Queues every account whose synchronisation interval has passed (set per account, default 6 hours) and runs queued jobs until its **Time Limit** (default 120 s) is used. It always ends 30 seconds before the *Task Timeout* in the options of Scheduled Tasks (default 300 s), because Joomla would then start the task a second time. |
| *Social Media Analytics - Refresh access tokens* | daily | Refreshes tokens that are close to expiry, so accounts keep working between synchronisations. |
| *Social Media Analytics - Delete old data* | daily | Applies the retention options (old jobs and log entries, old daily post snapshots) and removes temporary export files. |

For reliable timing, run the scheduler from the server's cron (`php cli/joomla.php scheduler:run`) or a web cron, rather than relying on visitor traffic (Joomla's "lazy scheduler").

What one synchronisation collects for an account:

1. **Current values** (followers and other totals), stored for today.
2. **Daily metrics** for the days not yet stored. The first run goes back **Initial History** days (default 90); later runs also fetch the last **Re-fetch Recent Days** (default 3) again, because platforms revise recent figures. Days a platform has not finalised yet are skipped and fetched later.
3. **Posts** (newest first, up to 5 pages per run; older posts inside the history period follow in the next runs) and the current totals of posts published within the initial-history period.
4. **Audience** breakdowns, where the platform provides them.

Each part is saved as soon as it arrives. When a platform rejects one part (for example a missing permission), the job ends as **Partly done**, the error is shown on the account, and the other parts are kept. When a platform reports a **rate limit**, every job for that platform waits until the platform's reset time. **Temporary** errors are retried after 5, 15, 45… minutes, up to **Maximum Retry Attempts**. If the platform rejects the authorisation, the account is marked **Reauthorisation required** and is not synchronised until you reauthorise it.

Figures a platform does not report are left empty, never stored as 0. See **Synchronization** for the job history and **Logs** for details.

## Reading the figures

**Filters.** Overview, Analytics and Audience Insights share one filter bar: period (today, yesterday, last 7, 30 or 90 days, this month, last month, or a custom range), platform, account, and whether paid (advertising) data is included. The selection is kept while you move between these screens. "Last N days" means the N complete days up to yesterday, because platforms report a day only after it has ended.

**How values are combined.** Each stored value has a kind, and is combined accordingly:

| Kind | Examples | Value for a period | Across accounts |
|---|---|---|---|
| Total | impressions, likes, views | sum of the days | added up |
| Latest | followers | the value on the last day of the period with a snapshot; "change" is last minus first | added up |
| Average per day | reach (unique people) | average of the daily values; daily unique counts cannot be added | added up (people following several accounts are counted more than once) |
| Rate | engagement rate, average view duration | as the platform reports it | never combined; shown per account |

The Overview only combines **normalised metrics** (followers, impressions, engagements …), and every figure says how many of the selected accounts report it. A platform that does not report a metric is left out, never counted as 0. Platforms define metrics differently (for example, what counts as an engagement); compare trends rather than absolute numbers across platforms. Platform-specific metrics are on the **Analytics** screen.

**Engagement rate** on the Overview is engagements divided by impressions, over the accounts that report both.

**Followers** are snapshots taken at each synchronisation. Between two snapshots the chart shows the last known value; before the first snapshot in the period there is no value.

**Charts.** Every chart has a **Show data as a table** link with the same numbers. Colours stay with a platform whatever else is shown; platforms without a fixed colour are grey. Charts follow the administrator's light or dark colour scheme.

**Content Performance** lists posts with their latest stored lifetime metrics, and can rank them by one metric (**Rank by**). **Audience Insights** shows each account's latest breakdown (country, age, gender, job function …) separately; breakdowns are never added up across accounts.

**Organic and Paid** shows the two kinds of results of each platform next to each other. They are not added up, because some platforms count results of ads in the organic figures as well. Spend is grouped by currency and never converted. Click rate, cost per click and cost per 1,000 impressions are calculated from the totals of the ad accounts that report both figures. The campaign list shows each campaign's own totals: since its start, or the last 90 days (Pinterest) or 28 days (X), which are the longest periods those platforms can report.

To see paid results, connect the platform's *(Ads)* entry under **Platform Integrations**. It is a separate sign-in with its own permissions, and for Google, LinkedIn, TikTok and X it should be a separate developer app.

**LinkedIn data is kept for one year.** LinkedIn does not allow its statistics to be stored longer, so the *Delete old data* task deletes LinkedIn figures older than 365 days, for Pages and for ads. Export them first if you may keep them for another reason.

**Follower change on LinkedIn.** LinkedIn reports only the followers gained per day, not the ones lost. Its *Follower change* is therefore never negative and can be higher than the difference between two follower totals. Other platforms report or allow the net change.

**Caching.** Results are cached for **Options → Dashboard Cache** minutes (0 turns caching off). Custom date ranges are always read fresh. The cache is cleared whenever a synchronisation stores data or an account is disconnected.

## Validating an integration

**Diagnostics → Validate Integration** runs every API call of an integration with a connected account and shows what the platform returned: a forced token refresh, the connection check, current values, the last 7 complete days of daily metrics, the first page of posts, the metrics of 5 posts and the audience breakdown. Compare the figures with the platform's own analytics. Only the refreshed token is stored. The report below the result contains no tokens or secrets and can be shared. It needs the *View Logs* and *Run Synchronization* permissions. A step-by-step guide for YouTube is in `docs/validation/youtube-live.md`.

## Reports and exports

- **Export CSV / Export Excel** on the Analytics screen downloads every stored daily value for the current filter (date, platform, account, metric, value, kind, origin). Excel also gets summary sheets. Excel can open at most 1,048,576 rows per sheet; for more, use CSV, a shorter period or a single account.
- **Reports → New** saves a report definition: type (overview, platform comparison, account, engagement, follower growth, advertising), period (daily = yesterday, weekly = last 7 days, monthly = last calendar month, last 30 or 90 days, or a custom range), and optional platform, account and paid-data filters. A saved report always covers its period counted back from the day you open it.
- **View** shows the report with charts and tables. **Print / Save as PDF** uses the browser's print dialog; choose "Save as PDF" as the printer to create a PDF.
- **CSV** downloads the report's tables one after another; **Excel** puts each table on its own sheet.

Text from platforms (post titles, account names) that a spreadsheet would run as a formula is written as plain text. Exports need the *Export Reports* permission; creating and editing reports needs *Manage Reports*.

## Encryption keys

Tokens and client secrets are encrypted with a key derived from the **site secret** in `configuration.php`. You can use a key file instead:

1. Create the key file outside the web root, for example: `php -r "echo base64_encode(random_bytes(32));" > /var/lib/joomla-keys/smanlaytics.key`
2. Make the file readable by the web server only.
3. Enter its absolute path in **Options → Security → Encryption Key File**.

**Changing the key.** Values stored with an earlier key stay readable as long as that key is available:

| Change | What to do |
|---|---|
| Site secret → key file | Enter the key file, open **Diagnostics** and choose **Encrypt Again**. |
| Key file → another key file | Enter the new file as *Encryption Key File* and the old one as *Previous Encryption Key File*. Choose **Encrypt Again** in Diagnostics, then clear the previous file. |
| Key file → site secret | Clear *Encryption Key File* and enter the file as *Previous Encryption Key File*. Choose **Encrypt Again**, then clear it. |
| New site secret | Change to a key file first (first row), then change the site secret. This also signs out every administrator. |

Keep the old key until Diagnostics no longer mentions stored values with an earlier key. **Encrypt Again** needs the permission *Manage API Credentials*. If the old key is lost, enter the client secrets again and reauthorise the accounts.

## Permissions

Like every third-party component, Social Media Analytics is available only to **Administrator** and **Super User** groups after installation, because Joomla's global configuration grants *Access Administration Interface* (`core.manage`) only to Administrators. To give another group access, open **Options → Permissions**. Component-specific actions:

| Action | Allows |
|---|---|
| Access Administration Interface | Opening the component |
| Connect Accounts | Connecting, reauthorising and testing accounts |
| Disconnect Accounts | Disconnecting accounts and deleting their data |
| Manage API Credentials | Entering or replacing platform client IDs and secrets |
| Run Synchronization | Starting manual syncs and Validate Integration |
| Manage Reports | Creating, editing and deleting saved reports |
| Export Reports | CSV, Excel and PDF export |
| View Logs and Diagnostics | The Logs, Diagnostics and Validate Integration screens |

A Deny at any level overrides an Allow, so explicitly denying *Access Administration Interface* blocks the whole component, including Logs.

## Audit trail

Connecting, reauthorising and disconnecting accounts, and changes to platform credentials, are recorded in **Users → User Actions Log**. *Social Media Analytics* is added to **User Actions Log → Options → Events To Log** on installation; remove it there to stop recording. The component's own **Logs** screen records synchronisation and API messages. Tokens and secrets are removed from these messages before they are stored.

## Options

| Option | Default | Notes |
|---|---|---|
| Default Date Range | Last 30 days | |
| Include Paid Data in Totals | No | Advertising data is always labelled paid. |
| Re-fetch Recent Days | 3 | Platforms revise recent figures. |
| Initial History (days) | 90 | Platforms may provide less. |
| Maximum Retry Attempts | 5 | |
| API Request Timeout | 30 s | |
| Keep Logs (days) | 90 | |
| Keep Daily Post Snapshots (days) | 365 | The latest value of every post is always kept. |
| Dashboard Cache (minutes) | 15 | |
| Encryption Key File | (empty) | If empty, the key is derived from the site secret in `configuration.php`. See [Encryption keys](#encryption-keys) before changing it. |
| Previous Encryption Key File | (empty) | Only while changing from one key to another. |
| Debug Logging | No | Tokens and secrets are never logged. |

## Diagnostics

**Diagnostics** checks:
- PHP and Joomla versions
- libsodium
- the site secret
- HTTPS (needed for OAuth redirect URLs)
- an HTTP transport
- all database tables
- the Task Scheduler and its triggers
- the synchronization task plugin
- the three scheduled tasks (synchronise, refresh tokens, delete old data): a warning names each one that is missing or disabled
- stored secrets and tokens that are still encrypted with an earlier key
- whether a platform is about to switch off the API version in use (Google Ads and LinkedIn name such a date; Meta moves requests to the next version, and X publishes no date)
- enabled provider plugins
