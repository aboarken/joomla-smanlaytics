# Changelog

Platform integrations are **Experimental** until they have been validated against the live platform APIs (see `docs/validation/`).

## 1.1.12 – remaining audit findings
Security and privacy:
- The encryption key can be changed without reauthorising accounts: *Diagnostics* offers *Encrypt Again*, and Options has a field for the previous key file.
- Temporary export files left behind by a cancelled download are deleted after a day.
- Uninstalling removes the component from *Events To Log* and clears its cache.

Integrations:
- **Fixed:** a malformed post, ad account or date in a platform's answer could end the synchronisation of an account. It is now left out.
- **Fixed:** Google Ads read only the first page of daily figures.
- **Fixed:** LinkedIn posts after a page that was not full could be missed.
- *Logs* says when a platform has more ad accounts, Pages or posts than are read at once.
- *Diagnostics* warns 60 days before Google Ads or LinkedIn may switch off the API version in use.

Data and speed:
- **Fixed:** on MySQL and MariaDB, IDs and audience values that differ only in upper and lower case were treated as the same. They are now compared exactly, as on PostgreSQL.
- **Fixed:** a scheduled synchronisation with a long time limit could be started a second time by Joomla while it was running.
- **Fixed:** an Excel export with more rows than Excel can open gave a damaged file. A message now suggests CSV or a shorter period.
- **Fixed:** a database error during a CSV export was hidden in an incomplete file.
- Custom date ranges no longer fill the cache, and each figure is read once per page.

Screens:
- Synchronisation and validation buttons show that they are working and take no second click.
- More texts can be translated (states, post types, units), and several headings, notices and links are clearer for screen readers.
- Platforms added by other developers' plugins appear in every list and filter.
- Joomla shows the changelog of an update.

## 1.1.11 – short-term audit findings
Security (all low; none can be used without a backend login):
- **Fixed:** tokens of a sign-in that nobody finished stayed stored until the next sign-in. The clean-up task now removes them.
- **Fixed:** an account another administrator had not chosen yet could be changed, enabled, reauthorised or disconnected by its ID.
- **Fixed:** the edit forms could be opened without the edit task through extra characters in the layout name.
- **Fixed:** the client secret stayed in the session after the form was reloaded.
- *Configure* is now sent as a form instead of a link.

Synchronisation and data:
- **Fixed:** disconnecting an account during a synchronisation left data without an account. The clean-up task also removes such data from earlier versions.
- **Fixed:** a synchronisation that another run had taken over could still change the job or the account.
- **Fixed:** a token was deleted and written again when it was refreshed; another process could find none and ask to reauthorise the account. It is now replaced in one step.
- **Fixed:** one deleted or refused post ended the post figures of all others (Instagram, Threads, Pinterest, Snapchat).
- **Fixed:** the Synchronization and Accounts lists could show a language key instead of an error text.
- Scheduled runs read the figures of a post once a day, and more often only in its first 48 hours. *Sync Now* reads them every time.
- What a platform leaves out or refuses is noted under *Logs* instead of being skipped silently.
- The waiting time a platform names after a rate limit is used (X, Meta, and dates in `Retry-After`).
- The first synchronisation of Instagram and Threads is read in steps of seven days.
- Two new database indexes; deleting old post figures is several times faster and no longer loads them into memory.

Other:
- Diagnostics warns when one of the three scheduled tasks is missing or disabled.
- Uninstalling also removes the empty plugin folder Joomla leaves behind.
- Every change is also tested for update, uninstall, the origin of Chart.js and known security advisories.

## 1.1.10 – Joomla 5.3, missing ad figures, automated checks
- **Fixed:** on Joomla 5.3, Social Accounts, Content Performance, Reports, Synchronization and Logs failed with an error.
- **Fixed:** on Joomla 5.3, the extension broke Joomla's *Scheduled Tasks* screen and all scheduled tasks of the site. Joomla 5.4 and 6 were not affected by either.
- **Fixed:** Pinterest Ads stored 0 for campaigns and figures that Pinterest did not report. Google Ads did the same for figures missing from a returned row. They are now left out, and the campaign list shows a dash. Zeros stored earlier are kept.
- **Fixed:** the campaign list no longer shows an old "last 90 days" total when the last synchronisation got none.
- X also understands the former field names `tweet_count` and `retweet_count`.
- Every push, pull request and release now runs the unit tests on PHP 8.1 to 8.5, the static checks, and an installation with all screens opened on Joomla 5.3, 5.4 and 6. A release is published only if all pass.

## 1.1.9 – Facebook Pages confirmed
- **Facebook Pages is no longer labelled *Experimental*.** A site owner connected a real Page, synchronised it and reported that the figures match Meta Business Suite. The other 14 integrations keep the label.

## 1.1.8 – open findings of the audit
- **Fixed:** only the first five pages of an account's posts were ever read. Older posts inside the history period are now read over the following runs.
- **Fixed:** Google reports an exhausted quota and a rate limit with HTTP 403. YouTube and Google Ads treated that as a missing permission and skipped the data; synchronisation now pauses and continues later.
- **Fixed:** two runs at the same moment could synchronise one account twice.
- **Fixed:** changing an account's time zone moved the day boundaries of platforms that report in UTC. The setting now applies to ad accounts only, which report in their own time zone.
- **Fixed:** a quiet account, for which the platform leaves out days without activity, asked for its whole history again on every run.
- **Fixed:** search was case-sensitive on PostgreSQL, and `%` or `_` in a search term matched anything.
- **Fixed:** *Top posts* cut its period in UTC instead of the administrator's time zone.
- **Fixed:** the follower chart jumped on the day a second account of a platform started reporting. A line now starts when every account has a value.
- **Fixed:** "accounts updated" after a sign-in counted accounts that were skipped. The item count of a continued job counted only its last run.
- Accounts and reports left open by another user can be checked in from the list.
- The Logs filter lists the advertising integrations. Social Accounts can be sorted by status and token expiry in the sort list.
- Diagnostics warns when neither the lazy scheduler nor the web cron is enabled.

## 1.1.7 – audit: security fixes, Joomla dashboard style, integration guide
Security (found by an independent review; none can be used without a backend login):
- **Fixed:** the Logs, Diagnostics and Validate screens and the report form could be opened without their permission, through the `display` task of another controller. Every screen now checks its own permission.
- **Fixed:** an account that an administrator had not chosen yet after signing in could be validated or opened by another administrator.
- **Fixed:** a sign-in that offered no account left its token stored. It is now removed, and revoked where the platform allows.
- **Fixed:** after a failed save of the Configure form, the client secret stayed in the session in plain text.
- **Fixed:** *Sync Now* created jobs for IDs that are not accounts.
- Error texts from platforms are cleaned of secrets before they are stored, not only before they are logged.

Synchronisation and lists (found by a code review):
- **Fixed:** a first synchronisation read in steps (X Ads) could start again for ever when early periods had no figures.
- **Fixed:** a long job that still made progress could be taken over by a second run after 30 minutes.
- **Fixed:** two requests refreshing the same token at once could set a working account to "Reauthorisation required".
- **Fixed:** an account whose synchronisations keep failing stayed "Active". It now shows "Error" and counts under *Need Attention*.
- **Fixed:** post views of YouTube and Threads were ignored for *Top posts* and *Rank by*.
- **Fixed:** filter options that could never match (job type, account status "Disabled", report type "Content"), a filter left on a disconnected account that emptied every screen, the downgrade message showing "%s", and a hidden table heading.
- The Overview no longer counts every stored row on each load. Cached figures are cleared after connecting, reauthorising, editing, enabling or disabling an account.
- The note for *Include paid data* says that paid figures are added to the organic ones and that totals can then be too high.

Look:
- The Overview uses Joomla's own dashboard tiles with icons, and each figure links to its chart.
- Platforms have their brand icons. *Connect an Account* is grouped into pages and advertising accounts.
- The Configure screen shows the setup as numbered steps, with a Copy button for the redirect URI.

Guides:
- *Platform Integrations* starts with "How to connect a platform" in four steps.
- New [integration guide](docs/integration-guide.md) with the steps of all platforms in one document, and [adding a platform](docs/adding-a-platform.md) for developers.

## 1.1.6 – Sync Now always does something
- **Fixed:** *Sync Now* did nothing, and still showed a green message, while an earlier synchronisation of the account waited for a retry or had been cut off by the server (up to 30 minutes).
- **Fixed:** a long synchronisation could be cut off by the server, for example the first one of a Facebook Page with many posts. It now stops after about 20 seconds, keeps what it has read and continues with the next click or the scheduled task.
- **Fixed:** an unexpected program error left the synchronisation "running". It is now reported and does not block the account.
- After *Sync Now*, Joomla says for each account what happened and why, instead of only counting jobs.
- New button **Sync All Accounts Now** on the Synchronization screen.
- An interrupted synchronisation no longer reads the same data again when it continues.

## 1.1.5 – Joomla look, light and dark
- **Fixed:** in dark mode the *Configure*, report and export buttons, the *Organic*, *Queued* and *info* labels and the small texts on the Overview were hard to read. The stylesheet used variable names that Joomla's template does not define.
- **Fixed:** the *Diagnostics* button had no icon, because Joomla does not include it.
- **Fixed:** wide tables stretched the page. They scroll in place now, also on phones.
- Buttons, icons, card headings, messages and the Configure form follow Joomla's own administrator style.
- *Logs* and *Diagnostics* are separate menu items. *Validate Integration* is on the Diagnostics screen, which also has a button on Platform Integrations.
- *Enable*, *Disable* and *Disconnect* moved into the *Actions* menu of Social Accounts, as in Joomla's lists. *Publish* and *Unpublish* are now called *Enable* and *Disable*.
- New tests: icons must exist in Joomla, and every screen must be readable and fit the window in both modes (`tests/e2e/theme.cjs`).

## 1.1.4 – Facebook Pages of a business portfolio
- **Fixed:** Facebook Pages (and Instagram accounts linked to Pages) that belong to a Meta business portfolio were not offered when connecting. Since Graph API v17.0 Meta lists them only with the permission `business_management`, which is now requested. The app needs this permission, see the Configure screen.
- **Fixed:** a permission declined once was never asked for again on Facebook and Instagram.
- **Fixed:** the Overview screen showed the title and text of the setup steps (since 1.1.2).
- When a sign-in offers no account, the message names the reason if the platform tells it: missing permissions, no access to the statistics, or no linked Instagram account.
- The Facebook, Instagram and Meta Ads steps include the App Domains setting. Without it, or with a different redirect address, Meta answers “The domain of this URL isn't included in the app's domains”.
- The help on every Configure screen explains that the redirect address must match exactly, including `https` and `www`, and follows the address Joomla was opened with.

## 1.1.3 – which permissions to choose
- The setup steps of all 15 integrations name every permission to choose, say what it is for and which ones to leave out. The same tables are in `docs/providers/`.
- The steps also name the role you need on the account, the clicks to add and check the permissions, and what to approve at the sign-in, with help for common problems.
- The Configure screen says that the extension only views statistics, and explains permissions whose name sounds like more (`rw_organization_admin`, `adwords`, `snapchat-marketing-api`, `instagram_manage_insights`, `threads_manage_insights`).
- A unit test checks that the explained permissions are exactly the ones requested at sign-in.

## 1.1.2 – setup steps for every platform
- **Platform Integrations → Configure** shows numbered setup steps with links for each of the 15 integrations. The same steps are in `docs/providers/`, written by `build/setup-docs.php`.
- TikTok and LinkedIn (organic and ads): new redirect address without parameters, `/media/com_smanlaytics/oauth/callback.html`. TikTok refuses addresses with parameters, and LinkedIn ignores the parameters. The old address keeps answering, but LinkedIn and TikTok apps must have the new one registered before an account is connected or reauthorised.
- LinkedIn Pages: the sign-in uses `r_basicprofile` instead of OpenID Connect, because LinkedIn allows no other product on an app with the Community Management API.
- The redirect address moved from the platform list to each platform's Configure screen.
- For developers: `SetupGuideInterface`, `SetupStep` and `Capabilities::$staticRedirectUri`.

## 1.1.1 – updates through Joomla, security review of the ads code
- **Update server**: new versions appear under *System → Update → Extensions*. Every release carries `update.xml` with the SHA-256 and SHA-512 checksums, which Joomla checks before installing.
- Security: the TikTok (Ads) authorization URL accepts plain TikTok host names only. An address with a backslash passed the check and could send administrators to another site with a valid sign-in state. It could only be entered by users with the permission to manage credentials.
- Log and error texts: `auth_code` and tokens quoted in prose are also removed.
- X (Ads): daily figures are read and stored in steps of 7 days, with constant memory use; an interrupted job continues where it stopped.
- Synchronisation jobs that crash repeatedly are failed after *Maximum Retry Attempts*.
- The printed advertising report no longer says "Organic data only".
- Lists of ad accounts are read up to a fixed number of pages.

## 1.1.0 – organic and paid analytics side by side
- Six advertising integrations: YouTube (Google Ads), Facebook/Instagram/Threads (Meta Ads), LinkedIn, TikTok, Pinterest and X. All *Experimental*.
- New screen **Organic and Paid**: free and paid results per platform, spend per currency, click rate, cost per click and per 1,000 impressions, ad accounts and campaigns. New report type *Advertising*.
- Ads are grouped under their social platform in all filters and charts. Snapchat spend is now stored as `ads.spend` (converted on update).
- LinkedIn figures older than one year are deleted by the *Delete old data* task, because LinkedIn does not allow longer storage.
- Platforms can have their own settings on the credentials form (TikTok Ads: authorization URL).
- The parameter name `secret` is now also removed from logged addresses.

## 1.0.2 – MariaDB and Joomla 5 → 6 upgrade tested
- Reddit removed: its API documentation for current use could not be confirmed, so it is no longer listed as a planned platform.
- Tested on MariaDB 10.11 and 11.4 (Joomla 6.2 and Joomla 5.4), and upgrading Joomla itself from 5.4 to 6.2 with the package installed: data and settings are kept.
- The Synchronisation screen showed a raw language key for full synchronisation jobs, and accounts waiting for selection after sign-in had no status label. Both fixed, with a unit test for every stored status and job type.

## 1.0.1 – fixes from a live API test
- All nine integrations tested against the live platform APIs with invalid credentials (108 calls, no unknown endpoint): `tests/live/api-probe.php`, results in `docs/live-probe/`.
- X: revoking requires `token_type_hint` (live API); both tokens are now revoked. A token X does not recognise (HTTP 403 "Application-Only is forbidden") now means "Reauthorisation required".
- TikTok: a revocation error returned with HTTP 200 is now reported.
- Threads: sign-in at `www.threads.com` (the old address redirected there).
- Error messages: HTML entities decoded; "OAuth 2.0" no longer redacted.

## 1.0.0
- First release. Same code as 1.0.0-rc4.
- **All platform integrations are still Experimental**: none has been run against its live API yet. They lose the label one by one as they pass live validation; fixes found then are released as 1.0.x.

## 1.0.0-rc4 – Joomla 5 support
- Runs on **Joomla 5.3 or later** as well as Joomla 6, and on **PHP 8.1 or later** (within your Joomla version's own requirements). The installer refuses older Joomla and PHP versions with a clear message.
- The installer scripts no longer use Joomla 6's `InstallerScriptTrait`, which Joomla 5 doesn't have.
- `phpstan-joomla5.neon.dist` for static analysis against Joomla 5.

## 1.0.0-rc3 – live validation guides
- Live validation guides for Facebook Pages, Instagram, Threads, LinkedIn Pages, Pinterest, TikTok, X and Snapchat Ads (`docs/validation/`).
- Validate Integration also checks the token renewal of platforms without refresh tokens (Threads).

## 1.0.0-rc2 – validation tool
- **Validate Integration** (Logs and Diagnostics): runs every API call of an integration against the live platform with a connected account and produces a shareable report without secrets.
- Live validation guide for YouTube (`docs/validation/youtube-live.md`).

## 1.0.0-rc1 – release candidate
- Security review findings fixed: account selections after signing in are tied to the session that signed in; pending accounts cannot be activated through Test Connection; connecting no longer takes over (and possibly revokes) accounts of another working authorization; edit forms check permissions in the view and cannot be opened with layout `_:edit`; the published state of accounts needs *Edit State*; an internal export helper is no longer routable.
- Exports stream rows (a year of data for 50 accounts in under 2 s as CSV, under 10 s as Excel, within 128 MB).
- Charts with more than eight series fold the rest into "Other"; the table lists all.
- Uninstall removes all plugins and the package's scheduled tasks.
- Troubleshooting guide.

## 0.10.0 – visualisation, reports and exports
- Overview dashboard, Analytics explorer, Content Performance metrics and ranking, Audience Insights.
- Saved reports with print view (PDF through the browser), CSV and Excel export; streamed exports.
- Kind-aware aggregation with account coverage; cached results; light/dark chart palette.
- Fixed: package uninstall left the plugins installed; scheduled tasks are now removed on uninstall.

## 0.9.0 – synchronisation engine, Snapchat Ads
- Scheduled synchronisation, token refresh and clean-up tasks; Sync Now; rate-limit pauses; retries.
- Snapchat Ads (paid data) provider. Reddit on hold (documentation not readable).

## 0.8.0 – TikTok and X providers

## 0.7.0 – LinkedIn Pages and Pinterest providers

## 0.6.0 – Instagram and Threads providers

## 0.5.0 – Facebook Pages provider

## 0.4.0 – analytics data contract and YouTube provider

## 0.3.0 – account management
- OAuth 2.0 connect, reauthorise and disconnect with state and PKCE; encrypted token storage; audit logging.

## 0.2.0 – component foundation
- Installable package, database schema for MySQL and PostgreSQL, administrator screens, ACL.
