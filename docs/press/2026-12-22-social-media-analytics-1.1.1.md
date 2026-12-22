# Social Media Analytics for Joomla now shows organic and paid results side by side

**FOR IMMEDIATE RELEASE**

**22 December 2026.** The Smanlaytics Project today released **Social Media Analytics 1.1.1**, a free, open-source extension for Joomla 5 and Joomla 6. Website teams and agencies can see how their social media accounts perform, both the free posts and the paid advertising, in one place inside the Joomla administrator.

## Free and paid results in one view

The new **Organic and Paid** screen puts both kinds of results next to each other for each platform. It also shows advertising spend, click rate, cost per click, ad accounts and campaigns. Free and paid figures are not added together there, and spend in different currencies is never added up.

| Platform | Organic | Paid |
|---|---|---|
| YouTube | Yes | Through Google Ads |
| Facebook, Instagram, Threads | Yes | Through Meta Ads |
| LinkedIn, TikTok, Pinterest, X | Yes | Yes |
| Snapchat | No (restricted by Snapchat) | Yes |

All data comes from the platforms' **official APIs**. The extension doesn't scrape. Administrators connect accounts with the platforms' own sign-in (OAuth 2.0). Advertising accounts are connected separately, and some platforms must approve this access first.

## Highlights

- **One dashboard** for every connected account: followers, impressions, engagements, engagement rate, follower growth and top posts, with date, platform and account filters.
- **Honest figures.** Every total says how many accounts report it. A figure a platform doesn't report is shown as missing, never as zero.
- **Content Performance and Audience Insights**: posts ranked by views, reactions or other metrics, and audience breakdowns where the platform provides them.
- **Reports**: saved reports for organic and advertising results, with a printable view (save as PDF) and CSV and Excel export.
- **Automatic synchronisation** through Joomla's Task Scheduler, plus a *Sync Now* button.
- **Security**: access tokens and app secrets are encrypted at rest, sign-ins are protected against forgery and replay, and every action follows Joomla's permission system.
- **Updates in Joomla**: from version 1.1.1, new versions appear under *System → Update → Extensions*.

## Tested across Joomla versions

The extension runs on **Joomla 5.3 or later and Joomla 6**, with **PHP 8.1 or later** (PHP 8.3 or later on Joomla 6), on **MySQL, MariaDB and PostgreSQL**. Automated tests cover the extension's own code, every screen, synchronisation, reports, exports, updating, uninstalling, and upgrading Joomla itself from 5 to 6.

## Platform integrations: please validate before relying on them

Each integration follows the platform's official documentation. Its requests were sent to the live platform APIs with invalid credentials to check the addresses and the error handling. **No integration has yet been confirmed with a real account**, so the extension labels all of them *Experimental*.

The built-in **Validate Integration** page runs every API call of an integration against your own account and produces a report you can share. A step-by-step guide is included for each platform. Integrations lose the label as they pass.

## Availability

Social Media Analytics is available now, free of charge, under the GNU General Public License version 2 or later:

- **Download:** https://github.com/aboarken/joomla-smanlaytics/releases/latest
- **Source and documentation:** https://github.com/aboarken/joomla-smanlaytics

> **[Quote from the project lead: to be provided. For example, why the project was started and who it is for.]**

## About the Smanlaytics Project

The Smanlaytics Project develops open-source social media analytics for Joomla. *[Add a short description of the organisation or maintainers.]*

## Media contact

*[Name, role, email address and website: to be provided.]*

###
