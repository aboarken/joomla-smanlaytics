# Social Media Analytics for Joomla (`pkg_smanlaytics`)

A Joomla 6 administrator extension that collects analytics from social media platforms through their **official APIs** and shows them in one dashboard.

> **Status: development build 0.8.0 (Phase 4 of 7, in progress).** Account management, the OAuth connect flow and encrypted token storage are in place. **YouTube**, **Facebook Pages**, **Instagram**, **Threads**, **LinkedIn Pages**, **Pinterest**, **TikTok** and **X** are included but **Experimental**: it has not yet been validated against the live API. Analytics are not collected and stored until the synchronisation engine is added in Phase 5. See [docs/progress.md](docs/progress.md).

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
| [docs/providers/](docs/providers/) | Setup, metrics, limitations and validation checklist for each platform |

## License

GNU General Public License version 2 or later. Chart.js (bundled) is MIT licensed.
