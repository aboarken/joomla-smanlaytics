# Social Media Analytics for Joomla (`pkg_smanlaytics`)

Social Media Analytics brings the statistics of your social media accounts and their advertising into the Joomla administrator. Connect your YouTube channel, Facebook Pages, Instagram, LinkedIn Pages and other accounts once. Add your ad accounts to see free (organic) and paid results of each platform side by side. The extension then collects their figures on a schedule, keeps the history in your own database, and shows everything on one dashboard with charts, reports and exports.

It uses only each platform's **official API**, with access you grant through the platform's own sign-in. It never scrapes websites, and it never shows sample or estimated figures: a figure a platform doesn't provide is shown as "not available", not as 0.

> **Status: 1.1.10.** The extension itself (accounts, synchronisation, dashboards, reports, exports, security) is complete and tested on Joomla 5.4 and Joomla 6.2 with MySQL 8.0, MariaDB 10.11 and 11.4, and PostgreSQL 16, including upgrading Joomla itself from 5 to 6 (see [docs/testing-report.md](docs/testing-report.md)).
>
> **Facebook Pages has been confirmed with a real Page** (connected, synchronised, figures compared with Meta Business Suite by a site owner). **The other 14 integrations (seven organic, seven advertising) are still labelled _Experimental_.** They follow each platform's official documentation, are tested against its documented response formats, and every API call has been sent to the live platform APIs with invalid credentials (every endpoint exists, errors are handled; see [docs/live-probe/](docs/live-probe/)). None of these has yet been run with a real account, so the first live connection of a platform may need a fix. Before relying on the figures, run **Diagnostics → Validate Integration** and compare them with the platform's own analytics; step-by-step guides are in [docs/validation/](docs/validation/).

![The Overview dashboard](docs/screenshots/dashboard-light.png)

*The Overview screen. The figures in this screenshot come from the test platform used by the automated tests ("Stub Platform (test)"), not from a real account.*

## Contents

- [Supported platforms](#supported-platforms)
- [How it works](#how-it-works)
- [The screens](#the-screens)
- [Getting started](#getting-started)
- [How the figures are calculated](#how-the-figures-are-calculated)
- [Reports and exports](#reports-and-exports)
- [Security and privacy](#security-and-privacy)
- [Requirements](#requirements)
- [Installing, updating and uninstalling](#installing-updating-and-uninstalling)
- [Adding a platform](#adding-a-platform)
- [Documentation](#documentation)

## Supported platforms

Each platform is a separate plugin in the package. What the extension can show depends entirely on what each platform's API offers, so the platforms differ:

| Platform | What it collects | What you need |
|---|---|---|
| **YouTube** | Subscribers; daily views, watch time, average view duration, likes, comments, shares, subscribers gained and lost; per-video views, likes and comments; age, gender and country breakdowns | A Google Cloud project with the YouTube Data API v3 and YouTube Analytics API, and a channel |
| **Facebook Pages** | Followers; daily post engagements, reactions by type, video views, media views, page views, follows and unfollows; post metrics | A Meta app with Facebook Login; a Page you can analyse. Meta reports insights only for Pages with 100 or more likes, for the last 2 years |
| **Instagram** | Followers; daily reach, views, likes, comments, shares, saves, interactions, accounts engaged; post and reel metrics; audience breakdowns where Meta allows | An Instagram Business or Creator account linked to a Facebook Page; a Meta app |
| **Threads** | Followers; profile views, likes, replies, reposts, quotes, link clicks; post metrics | A Meta app with the Threads use case and a Threads profile |
| **LinkedIn Pages** | Followers and follower gains; impressions, unique impressions, clicks, reactions, comments, shares, engagement rate; post metrics | A LinkedIn app with the Community Management API (approval by LinkedIn), and the administrator role on the Page |
| **Pinterest** | Followers, monthly views, Pin count; daily impressions, engagements, Pin clicks, outbound clicks, saves, engagement rate; Pin metrics | A Pinterest app with Trial or Standard access |
| **TikTok** | Followers, likes and video count (snapshots from the day you connect); lifetime views, likes, comments and shares per video. TikTok's API for this kind of app has **no** daily, reach, watch-time or audience data | A TikTok for Developers app with Login Kit, approved by TikTok |
| **X** | Followers, posts and lists counts (snapshots); per-post impressions, likes, replies, reposts, quotes and bookmarks | An X developer app. **X charges per API request**, so the plugin does nothing until you enter app credentials |

**Advertising (paid)** comes from separate APIs that need their own access, so each platform's ads are a separate connection. They are shown under the same platform:

| Ads connection | What it collects per day and campaign | What you need |
|---|---|---|
| **YouTube (Google Ads)** | Impressions, clicks, video views, spend, conversions and their value, for ads on YouTube only | A Google Cloud project with the Google Ads API, and access to the Google Ads account |
| **Facebook and Instagram (Meta Ads)** | Impressions, clicks, engagements, video views, spend, purchases, leads; separately for Facebook, Instagram and Threads | A Meta app with the Marketing API, and a role on the ad account |
| **LinkedIn (Ads)** | Impressions, clicks, engagements, video views, spend, conversions and their value, leads | A LinkedIn app with the Advertising API (approval by LinkedIn), and a role on the ad account |
| **TikTok (Ads)** | Impressions, clicks, engagements, video views, spend, conversions | A TikTok for Business app (reviewed by TikTok) |
| **Pinterest (Ads)** | Impressions, outbound clicks, engagements, video views, spend, conversions; last 90 days | A Pinterest app, and access to the ad account |
| **X (Ads)** | Impressions, link clicks, engagements, video views, spend | An X app approved for the Ads API |
| **Snapchat Ads** | Impressions, swipe-ups, video views, spend and screen time. Snapchat's organic figures are not available to normal apps | A Snap Business Manager account (Organization Admin) and a role on each ad account |

Each platform's full metric list, permissions, limits and known gaps are in [docs/providers/](docs/providers/).

## How it works

```mermaid
flowchart LR
    A["Platform APIs<br/>(YouTube, Meta, LinkedIn…)"] -- "official API, HTTPS,<br/>your account's access" --> B["Provider plugin<br/>one per platform"]
    B -- "values in a common format" --> C["Synchronisation<br/>(Joomla scheduled tasks<br/>or Sync Now)"]
    C --> D[("Your Joomla database<br/>daily history, posts,<br/>audience")]
    D --> E["Dashboard, Analytics,<br/>Content, Audience"]
    D --> F["Reports<br/>CSV · Excel · PDF"]
```

1. **You connect an account.** You enter your own developer app's credentials for a platform (created in that platform's developer portal), then sign in at the platform and approve read access. The platform sends you back to Joomla, where you pick which pages, channels or profiles to add. The access tokens the platform issues are encrypted and stored in your database.
2. **Joomla collects the figures.** Joomla's Task Scheduler runs the extension's synchronisation regularly (you can also click **Sync Now**). For each account it fetches:
   - current values, such as followers, saved as a snapshot for the day;
   - daily metrics for every day not yet stored: on the first run, up to 90 days back (configurable, and limited by what the platform allows), then only new days, plus the last 3 days again because platforms revise recent figures;
   - recent posts and videos with their current totals;
   - audience breakdowns, where the platform offers them.
3. **The history stays with you.** Everything is stored in your Joomla database, so screens and reports load from local data and don't call the platforms. History keeps growing even where a platform itself only reports a limited period.
4. **Problems are handled per account.** If a platform rejects one part (for example a missing permission), the rest is still saved and the job is marked "Partly done". A platform's rate limit pauses only that platform until its reset time. Temporary errors are retried later. Expired or revoked access marks the account "Reauthorisation required" until you sign in again. Tokens are refreshed automatically where the platform supports it.

Each platform plugin translates its platform's metrics into a common set (followers, impressions, reach, engagements, reactions, comments, shares, video views …), which the dashboard combines. Metrics that only one platform has (such as YouTube watch time or Pinterest outbound clicks) are kept separately and shown on the Analytics screen.

## The screens

All screens are under **Components → Social Media Analytics**:

| Screen | What it shows |
|---|---|
| **Overview** | A setup checklist, account health, synchronisation status, combined totals (followers, impressions, engagements, engagement rate) and charts for the chosen period |
| **Social Accounts** | Every connected account with its status, last successful synchronisation and token expiry. Connect, reauthorise, test, sync or disconnect accounts here |
| **Platform Integrations** | The supported platforms, whether each plugin is installed, and its app credentials. Shows the redirect address to register in each developer app |
| **Organic and Paid** | Free and paid results per platform side by side; spend, click rate, cost per click and per 1,000 impressions; ad accounts and campaigns |
| **Analytics** | Charts per metric, platform comparisons, platform-specific metrics, CSV and Excel export |
| **Content Performance** | Posts and videos with their latest metrics, rankable by any metric |
| **Audience Insights** | Country, age, gender and other breakdowns, per account |
| **Reports** | Saved reports: view, print or save as PDF, export to CSV or Excel |
| **Synchronization** | The queue and history of synchronisation jobs |
| **Logs** | Synchronisation and API messages (with secrets removed) |
| **Diagnostics** | Environment checks and **Validate Integration** |

Overview, Analytics and Audience Insights share one filter bar: period (today, yesterday, last 7, 30 or 90 days, this month, last month or a custom range), platform, account, and whether paid data is included. Every chart has a **Show data as a table** link with the same numbers, and the screens follow Joomla's light and dark themes.

## Getting started

1. **Install** the package (see [below](#installing-updating-and-uninstalling)).
2. **Create a developer app** at each platform you want, following the numbered steps and links on **Platform Integrations → Configure** (also in the [integration guide](docs/integration-guide.md)). Register the **OAuth Redirect URI** shown there in the app. It must use HTTPS.
3. **Enter the app's client ID and secret** in **Platform Integrations → Configure**, and enable the platform.
4. **Connect accounts** in **Social Accounts → Connect Account**: sign in at the platform, approve access, and choose the accounts to add.
5. **Create the scheduled tasks** once in **System → Scheduled Tasks → New**:

   | Task type | Suggested schedule |
   |---|---|
   | *Social Media Analytics - Synchronise accounts* | every 15 minutes |
   | *Social Media Analytics - Refresh access tokens* | daily |
   | *Social Media Analytics - Delete old data* | daily |

   For reliable timing, run Joomla's scheduler from the server's cron (`php cli/joomla.php scheduler:run`) rather than relying on visitor traffic.
6. **Check the figures:** run **Diagnostics → Validate Integration** for a connected account and compare the results with the platform's own analytics. The guides in [docs/validation/](docs/validation/) say what to compare.

The full walkthrough, including all options, is in the [administrator guide](docs/administrator-guide.md).

## How the figures are calculated

Platforms count things differently, so the extension is careful about what it adds together:

- **Totals** (impressions, likes, views) are added up over days and across accounts.
- **Followers** are snapshots: a period shows the latest value, and "change" is the last minus the first. Between two synchronisations a chart shows the last known value.
- **Unique counts** (reach) can't be added over days, so a period shows the daily average.
- **Rates** (engagement rate, average view duration) are never combined; they're shown per account as the platform reports them.
- **Missing isn't zero.** A platform that doesn't report a metric is left out of a total, and each total says how many of the selected accounts report it.
- **Engagement rate** on the Overview is engagements divided by impressions, over the accounts that report both.
- **Paid data** (advertising) is kept out of organic totals unless you include it in the filter or in Options.
- **Organic and paid can overlap:** some platforms include results of ads in the organic figures of a post or page. That is why the two are shown next to each other and never added on the Organic and Paid screen.
- **Money is never mixed:** spend is shown per currency and not converted.
- **Complete days only:** "last 7 days" means the 7 complete days up to yesterday, because platforms report a day only after it has ended.

Even so, each platform defines metrics such as "engagement" in its own way, so compare trends rather than absolute numbers across platforms.

## Reports and exports

- **Exports:** Analytics exports every stored daily value for the current filter to CSV or Excel. The Excel file also has summary sheets.
- **Saved reports:** a report has a type (overview, platform comparison, account, engagement, follower growth or advertising), a period (daily, weekly, monthly, last 30 or 90 days, or a custom range) and optional filters. Opening it always covers its period counted back from today.
- **Report output:** each report has charts and tables, a print view (choose "Save as PDF" in the browser's print dialog for a PDF) and CSV and Excel downloads.

## Security and privacy

- **Official sign-in:** accounts are connected through each platform's OAuth sign-in. The extension checks a one-time state value and uses PKCE where the platform supports it. It asks only for read permissions, except for Snapchat and Google Ads, which offer no read-only permission; the extension still only reads.
- **Encrypted secrets:** access tokens, refresh tokens and app secrets are encrypted in the database with libsodium. The key is derived from your site's secret in `configuration.php`, or from a separate key file outside the web root, so a database dump alone can't decrypt them.
- **Secrets never shown:** tokens and secrets never appear in pages, browser responses, logs or exports. App secrets can be replaced, but never displayed.
- **Permissions:** Joomla access control has separate actions for connecting and disconnecting accounts, managing API credentials, running synchronisation, managing and exporting reports, and viewing logs. As with any third-party component, only Administrators and Super Users have access after installation; you can grant others access in **Options → Permissions**.
- **Audit trail:** connecting, reauthorising and disconnecting accounts, and credential changes, are recorded in Joomla's **User Actions Log**.
- **Restricted connections:** platform requests go over HTTPS only, and only to that platform's own API addresses.
- **Removing data:** disconnecting an account deletes it and all its collected data. When no other connected account uses the same sign-in, its tokens are deleted too and the access is revoked at the platform, where the platform supports that.

## Requirements

- **Joomla 5.3 or later, or Joomla 6** (tested on running sites with 5.3.4, 5.4.12 and 6.2.2). Joomla 5.0–5.2 lack an API the package uses, and the installer refuses them.
- **PHP 8.1 or later**, within what your Joomla version supports: Joomla 5 needs 8.1+, Joomla 6 needs 8.3+ (tested: 8.1, 8.2 and 8.3 on Joomla 5; 8.3, 8.4 and 8.5 on Joomla 6). The sodium extension is recommended; Joomla's bundled `sodium_compat` is used otherwise.
- **A database Joomla supports:** MySQL 8.0.13+, MariaDB 10.4+ (Joomla 5) / 10.6+ (Joomla 6) or PostgreSQL (tested: MySQL 8.0, MariaDB 10.11 and 11.4, PostgreSQL 16).
- **HTTPS** for the administrator, because platforms require HTTPS redirect addresses.
- **Outgoing HTTPS** from the server to the platforms' APIs.

## Installing, updating and uninstalling

1. Download `pkg_smanlaytics-<version>.zip` from the [latest release](https://github.com/aboarken/joomla-smanlaytics/releases/latest), or build it yourself with `php build/build.php` (writes `dist/pkg_smanlaytics.zip`).
2. In the Joomla administrator, go to **System → Install → Extensions** and upload the zip.
3. Open **Components → Social Media Analytics** and follow the setup checklist on the Overview.

- **Updating:** from version 1.1.1 on, Joomla shows new versions under **System → Update → Extensions** (use **Check for Updates** to look right away). Older versions need one last manual update: upload the newer zip as above. Settings and collected data are kept. Installing an older version over a newer one is refused.
- **Upgrading Joomla from 5 to 6:** tested with the extension installed; its data and settings are kept. Install the latest extension version first, and back up the site, as for any Joomla upgrade.
- **Uninstalling:** uninstall **Social Media Analytics Package** in **System → Manage → Extensions**. This removes the component, its plugins, its scheduled tasks and all its tables, **including the collected history and stored credentials**.

## Adding a platform

Platforms are plugins in the `smanlaytics` plugin group. A new platform is a new plugin that implements the provider interface (sign-in, account discovery, analytics, posts, token refresh, connection test); the core component needs no change. The [developer guide](docs/developer-guide.md) describes the interfaces, the build, the tests and the release process, and [docs/phase1-architecture.md](docs/phase1-architecture.md) the architecture and database design.

## Documentation

| Document | Contents |
|---|---|
| [docs/administrator-guide.md](docs/administrator-guide.md) | Installation, connecting accounts, synchronisation, reading the figures, reports and exports, permissions, options |
| [docs/integration-guide.md](docs/integration-guide.md) | How to connect each platform, step by step, with the permissions to choose |
| [docs/providers/](docs/providers/) | Setup, metrics, limitations and validation checklist for each platform |
| [docs/validation/](docs/validation/) | Step-by-step live validation of each integration with a real account |
| [docs/adding-a-platform.md](docs/adding-a-platform.md) | For developers: how to build the plugin for a new platform |
| [docs/troubleshooting.md](docs/troubleshooting.md) | Common problems and their fixes |
| [docs/developer-guide.md](docs/developer-guide.md) | Repository layout, build, static analysis, tests, releasing |
| [docs/phase1-architecture.md](docs/phase1-architecture.md) | Architecture, database schema, API feasibility matrix |
| [docs/testing-report.md](docs/testing-report.md) | What was tested, how, and the results |
| [docs/live-probe/](docs/live-probe/) | Results of the test against the live platform APIs |
| [docs/progress.md](docs/progress.md) | Development progress by phase |
| [CHANGELOG.md](CHANGELOG.md) | Changes per version |
| [docs/releases/](docs/releases/) | Release notes per version (used by the release workflow) |
| [docs/press/](docs/press/) | Press releases |

## License

GNU General Public License version 2 or later. Chart.js (bundled) is MIT licensed.
