# Social Media Analytics 1.1.12: organic and paid social media results inside Joomla

**FOR IMMEDIATE RELEASE**

**31 December 2026.** The Smanlaytics Project today released **Social Media Analytics 1.1.12**, a free, open-source extension for Joomla 5 and Joomla 6. Website teams and agencies can see how their social media accounts perform, both the free posts and the paid advertising, in one place inside the Joomla administrator.

## Free and paid results in one view

The **Organic and Paid** screen puts both kinds of results next to each other for each platform. It also shows advertising spend, click rate, cost per click, ad accounts and campaigns. Free and paid figures are not added together there, and spend in different currencies is never added up.

| Platform | Organic | Paid |
|---|---|---|
| YouTube | Yes | Through Google Ads |
| Facebook, Instagram, Threads | Yes | Through Meta Ads |
| LinkedIn, TikTok, Pinterest, X | Yes | Yes |
| Snapchat | No (Snapchat limits this to approved apps) | Yes |

All data comes from the platforms' **official APIs**. The extension doesn't scrape. Administrators connect accounts with the platforms' own sign-in (OAuth 2.0). Advertising accounts are connected separately, and some platforms must approve this access first.

## What's new since 1.1.1

- **Setup steps for every platform**, inside Joomla: where to create the app, which permissions to choose and which to leave out, and what to copy back.
- **A backend that looks like Joomla**: Joomla's own buttons, icons and dashboard tiles, readable in light and dark mode.
- **Facebook Pages confirmed**: a site owner connected a real Page and reported that the figures match Meta Business Suite. It is the first integration without the *Experimental* label.
- **More reliable synchronisation**: long synchronisations continue where they stopped, and every result is explained. *Sync All Accounts Now* updates everything at once.
- **Audit findings fixed**: an internal technical audit of the whole extension led to fixes in security, data handling and speed. The [audit report](https://github.com/aboarken/joomla-smanlaytics/blob/main/docs/audit-2026-12-30.md) is public, including the points left unchanged and why.
- **Encryption key can be changed** without connecting the accounts again.

## Highlights

- **One dashboard** for every connected account: followers, impressions, engagements, engagement rate, follower growth and top posts, with date, platform and account filters.
- **Honest figures.** Every total says how many accounts report it. A figure a platform doesn't report is shown as missing, never as zero.
- **Content Performance and Audience Insights**: posts ranked by views, reactions or other metrics, and audience breakdowns where the platform provides them.
- **Reports**: saved reports for organic and advertising results, with a printable view (save as PDF) and CSV and Excel export.
- **Automatic synchronisation** through Joomla's Task Scheduler, or at the click of a button.
- **Security**: access tokens and app secrets are encrypted at rest, sign-ins are protected against forgery and replay, and every action follows Joomla's permission system.
- **Updates in Joomla**: new versions appear under *System → Update → Extensions*.

## Tested across Joomla versions

The extension runs on **Joomla 5.3 or later and Joomla 6**, with **PHP 8.1 or later** (PHP 8.3 or later on Joomla 6), on **MySQL, MariaDB and PostgreSQL**. Version 1.1.12 passed its browser tests on twelve combinations of Joomla 5.3, 5.4 and 6.2, PHP 8.1 to 8.5 and the three databases. Automated checks also cover installing, updating and uninstalling, and run before every release. Upgrading Joomla itself from 5 to 6 was tested with an earlier version.

## Platform integrations: please validate before relying on them

The extension has 15 integrations, each built from the platform's official documentation. **Facebook Pages is the only one confirmed with a real account so far.** The other 14 are labelled *Experimental*: compare their figures with the platform's own statistics before relying on them.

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
