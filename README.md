# Social Media Analytics for Joomla (`pkg_smanlaytics`)

A Joomla 6 administrator extension that collects analytics from social media platforms through their **official APIs** and shows them in one dashboard.

> **Status: development build 0.3.0 (Phase 3 of 7).** Account management, the OAuth connect flow and encrypted token storage are in place and tested on Joomla 6.2.2 with MySQL 8 and PostgreSQL 16. **No platform integrations are included yet**, so no real platform can be connected and no data is collected. See [docs/progress.md](docs/progress.md).

## Requirements

- Joomla 6.0 or later
- PHP 8.3 or later (the sodium extension is recommended; Joomla's bundled `sodium_compat` is used otherwise)
- MySQL 8.0.13+, MariaDB 10.6+ or PostgreSQL 14+

## Install

1. Build the package: `php build/build.php` (writes `dist/pkg_smanlaytics.zip`).
2. In the Joomla administrator, go to **System → Install → Extensions** and upload `pkg_smanlaytics.zip`.
3. Open **Components → Social Media Analytics**.

By default only **Administrators** and **Super Users** can use the component, which is standard for third-party components. To give other groups access, use **Options → Permissions** (see [docs/administrator-guide.md](docs/administrator-guide.md)).

Uninstalling the package removes all of its tables, including all stored analytics history.

## Documentation

| Document | Contents |
|---|---|
| [docs/phase1-architecture.md](docs/phase1-architecture.md) | Approved architecture, database schema, API feasibility matrix, roadmap |
| [docs/progress.md](docs/progress.md) | Development progress by phase |
| [docs/administrator-guide.md](docs/administrator-guide.md) | Installation, permissions, options |
| [docs/developer-guide.md](docs/developer-guide.md) | Repository layout, build, static analysis, tests |
| [docs/testing-report.md](docs/testing-report.md) | What was tested, how, and the results |

## License

GNU General Public License version 2 or later. Chart.js (bundled) is MIT licensed.
