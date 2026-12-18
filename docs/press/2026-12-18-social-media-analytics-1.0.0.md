# Social Media Analytics 1.0.0 for Joomla: one dashboard for nine social platforms, inside the Joomla administrator

**FOR IMMEDIATE RELEASE**

**18 December 2026.** The Smanlaytics Project today released **Social Media Analytics 1.0.0**, a free, open-source extension for Joomla 5 and Joomla 6. Website teams and agencies can now see the performance of their social media accounts in one dashboard inside the Joomla administrator, without signing in to each platform separately.

## One place for social media figures

Social Media Analytics connects to **YouTube, Facebook Pages, Instagram, Threads, LinkedIn Pages, Pinterest, TikTok, X and Snapchat Ads** through each platform's **official API**. It doesn't scrape. Administrators connect accounts with the platforms' own sign-in (OAuth 2.0). The extension then collects followers, impressions, reach, engagement, video views and post performance on a schedule.

Highlights:

- **One dashboard** for every connected account: followers, impressions, engagements, engagement rate, follower growth and top posts, with date, platform and account filters.
- **Honest figures.** Values are combined according to what they measure (totals, latest values, daily averages), and every total says how many accounts report it. A figure a platform doesn't report is shown as missing, never as zero. Advertising data, such as Snapchat Ads, is labelled *paid* and kept out of organic totals unless you include it.
- **Content Performance and Audience Insights**: posts ranked by views, reactions or other metrics, plus audience breakdowns by country, age, gender and more, where the platform provides them.
- **Reports**: saved daily, weekly, monthly or custom reports with charts, a printable view (save as PDF), and CSV and Excel export.
- **Automatic synchronisation** through Joomla's Task Scheduler, with rate-limit handling and retries, plus a *Sync Now* button.
- **Security**:
  - Access tokens and app secrets are encrypted at rest.
  - Sign-ins are protected against forgery and replay.
  - Every action follows Joomla's permission system and is recorded in Joomla's User Actions Log.
  - Tokens never appear in pages, logs or exports.

## Built for Joomla, tested across versions

Social Media Analytics is a standard Joomla package. It installs, updates and uninstalls cleanly through Joomla's Extension Manager. It runs on **Joomla 5.3 or later and Joomla 6**, with **PHP 8.1 or later** (PHP 8.3+ on Joomla 6), on **MySQL and PostgreSQL**.

The release was tested on Joomla 5.3, 5.4 and 6.2 and on PHP 8.1 to 8.5:
- **Unit tests:** 176 tests of the extension's own code
- **Static analysis** of all source code
- **Browser tests** of every screen, synchronisation, reports and exports
- **An independent security review**
- **A performance test:** a year of data for 50 accounts, about 270,000 values

## Platform integrations: please validate before relying on them

Each platform integration follows that platform's official documentation and is tested against responses in the documented format. **None of the nine integrations has yet been run against the live platform APIs.** The extension therefore labels them *Experimental*.

The release includes **Validate Integration**, which runs every API call of an integration against your own connected account and produces a report you can share. It also includes step-by-step validation guides for each platform. Integrations lose the *Experimental* label as they pass live validation, and any fixes found then will be released as 1.0.x updates.

Reddit support is planned once its current API documentation is available.

## Availability

Social Media Analytics 1.0.0 is available now, free of charge, under the GNU General Public License version 2 or later:

- **Download and source:** https://github.com/aboarken/joomla-smanlaytics
- **Documentation:** installation, administration, troubleshooting, per-platform setup and validation guides are included in the repository's `docs/` folder.

> **[Quote from the project lead: to be provided. For example, why the project was started and who it is for.]**

## About the Smanlaytics Project

The Smanlaytics Project develops open-source social media analytics for Joomla. *[Add a short description of the organisation or maintainers.]*

## Media contact

*[Name, role, email address and website: to be provided.]*

###
