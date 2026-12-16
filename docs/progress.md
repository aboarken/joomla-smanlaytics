# Development Progress

| Phase | Status | Notes |
|---|---|---|
| 1 Architecture & feasibility | ✅ Approved 2026-12-16 | [phase1-architecture.md](phase1-architecture.md). All decisions D1–D8 taken with the recommended defaults. The package is named `pkg_smanlaytics` (D1). |
| 2 Component foundation | ✅ Done, 0.2.0 | See below and [testing-report.md](testing-report.md) |
| 3 Accounts & security | ⏳ Next | Provider contract and registry, TokenVault (sodium), OAuth service with state and PKCE, Platforms credentials form, account connect/disconnect, User Actions Log plugin, log sanitizer |
| 4 Platform integrations | Not started | YouTube → Facebook → Instagram → Threads → LinkedIn → Pinterest → TikTok → X → Reddit → Snapchat (paid) |
| 5 Analytics engine | Not started | |
| 6 Visualization & reports | Not started | |
| 7 Release | Not started | |

## Phase 2 deliverables

- `pkg_smanlaytics` package with a downgrade guard and PHP/Joomla minimum checks.
- `com_smanlaytics` component:
  - DI service provider, MVC
  - the full schema for MySQL and PostgreSQL (11 tables)
  - install, uninstall and update SQL
  - `access.xml` with 8 component-specific actions
  - Options (`config.xml`)
  - en-GB language files
- Administrator screens for all 10 sections:
  - Overview (setup checklist and health)
  - Accounts, Content, Reports, Synchronization and Logs lists with search, filters, sorting and empty states
  - Platforms overview
  - Analytics and Audience empty states
  - Diagnostics
- Web Asset Manager assets: admin CSS, a local copy of Chart.js 4.6.3, and a chart bootstrap script that only renders data passed from PHP.
- Tooling: `build/build.php`, PHPCS and PHPStan configuration, and the Playwright smoke test.

## Decisions made during implementation

- The component grants no permissions to non-Administrator groups on install. This follows Joomla's default for third-party components; access is granted in Options → Permissions.
- Chart.js is stored under `media/com_smanlaytics/js/vendor/` so the Web Asset Manager can resolve it with a relative `uri`.
