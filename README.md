# Social Media Analytics for Joomla (`pkg_smanlaytics`)

A Joomla 5 and Joomla 6 administrator extension that collects analytics from social media platforms through their **official APIs** and shows them in one dashboard.

> **Status: 1.0.1.** The extension itself (accounts, synchronisation, dashboards, reports, exports, security) is complete and tested on Joomla 5.4 and Joomla 6.2 with MySQL 8.0 and PostgreSQL 16 (see [docs/testing-report.md](docs/testing-report.md)). **The platform integrations (YouTube, Facebook Pages, Instagram, Threads, LinkedIn Pages, Pinterest, TikTok, X and Snapchat Ads, paid data) are still Experimental**, and the extension labels them so: they follow each platform's official documentation and are tested against documented response formats, and all nine have been checked against the live platform APIs with invalid credentials (every endpoint exists, errors are handled; see [docs/live-probe/](docs/live-probe/)), but none has yet been run with a real account. Expect that the first live connection of a platform may need a fix. Run **Logs and Diagnostics → Validate Integration** and compare with the platform before relying on the figures; step-by-step guides are in [docs/validation/](docs/validation/). Each has a validation checklist in [docs/providers/](docs/providers/). **Reddit** is on hold because its current API documentation could not be read ([docs/providers/reddit.md](docs/providers/reddit.md)).

## Requirements

- **Joomla 5.3 or later, or Joomla 6** (tested: 5.3.4, 5.4.12 and 6.2.2). Joomla 5.0–5.2 lack an API the package uses, and the installer refuses them.
- **PHP 8.1 or later**, within what your Joomla version supports: Joomla 5 needs 8.1+, Joomla 6 needs 8.3+ (tested: 8.1 and 8.3 on Joomla 5; 8.3, 8.4 and 8.5 on Joomla 6). The sodium extension is recommended; Joomla's bundled `sodium_compat` is used otherwise.
- A database Joomla supports: MySQL 8.0.13+, MariaDB 10.4+ (Joomla 5) / 10.6+ (Joomla 6) or PostgreSQL (tested: MySQL 8.0 and PostgreSQL 16; MariaDB not yet tested).
- HTTPS for the administrator (platforms require HTTPS redirect URIs)

## Install

1. Use the released `pkg_smanlaytics.zip`, or build it: `php build/build.php` (writes `dist/pkg_smanlaytics.zip`).
2. In the Joomla administrator, go to **System → Install → Extensions** and upload `pkg_smanlaytics.zip`. Updating works the same way; older versions are upgraded in place, and installing an older version over a newer one is refused.
3. Open **Components → Social Media Analytics** and follow the setup checklist on the Overview: configure a platform (credentials from its developer portal, see [docs/providers/](docs/providers/)), connect accounts, and create the scheduled tasks (**System → Scheduled Tasks**, see the administrator guide).

By default only **Administrators** and **Super Users** can use the component, which is standard for third-party components. To give other groups access, use **Options → Permissions** (see [docs/administrator-guide.md](docs/administrator-guide.md)).

Uninstalling the package removes its component, plugins, tables (including all stored analytics history) and scheduled tasks.

## Documentation

| Document | Contents |
|---|---|
| [docs/phase1-architecture.md](docs/phase1-architecture.md) | Approved architecture, database schema, API feasibility matrix, roadmap |
| [docs/progress.md](docs/progress.md) | Development progress by phase |
| [docs/administrator-guide.md](docs/administrator-guide.md) | Installation, connecting accounts, synchronisation, reading the figures, reports and exports, permissions, options |
| [docs/troubleshooting.md](docs/troubleshooting.md) | Common problems and their fixes |
| [docs/validation/](docs/validation/) | Step-by-step live validation of each integration with a real account |
| [CHANGELOG.md](CHANGELOG.md) | Changes per version |
| [docs/releases/](docs/releases/) | Release notes per version (used by the release workflow) |
| [docs/press/](docs/press/) | Press releases |
| [docs/developer-guide.md](docs/developer-guide.md) | Repository layout, build, static analysis, tests |
| [docs/testing-report.md](docs/testing-report.md) | What was tested, how, and the results |
| [docs/providers/](docs/providers/) | Setup, metrics, limitations and validation checklist for each platform |

## License

GNU General Public License version 2 or later. Chart.js (bundled) is MIT licensed.
