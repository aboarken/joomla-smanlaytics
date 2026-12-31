# Development Progress

| Phase | Status | Notes |
|---|---|---|
| 1 Architecture & feasibility | ✅ Approved 2026-12-16 | [phase1-architecture.md](phase1-architecture.md). All decisions D1–D8 taken with the recommended defaults. The package is named `pkg_smanlaytics` (D1). |
| 2 Component foundation | ✅ Done, 0.2.0 | See below and [testing-report.md](testing-report.md) |
| 3 Accounts & security | ✅ Done, 0.3.0 | See below. Tested end to end against a local stub OAuth server; real-platform validation happens per platform in Phase 4 |
| 4 Platform integrations | ✅ 9 built | YouTube, Facebook Pages, Instagram, Threads, LinkedIn, Pinterest, TikTok, X and Snapchat (paid), *Experimental* until validated with real accounts. Reddit was dropped from the scope at the owner's decision (1.0.2) |
| 5 Analytics engine | ✅ Done, 0.9.0 | Synchronisation service, scheduled tasks, Sync Now, rate-limit pauses and retries, retention. Dashboard caching moves to Phase 6 with the dashboard queries it caches |
| 6 Visualization & reports | ✅ Done, 0.10.0 | Overview dashboard, Analytics explorer, Content Performance metrics and ranking, Audience Insights, saved reports, CSV/Excel export, printable reports (PDF through the browser, decision D3), caching |
| 7 Release | ✅ 1.0.0 | Security review and fixes, performance test, install/upgrade/uninstall test on both databases, documentation. Released as 1.0.0 at the owner's decision with every integration still *Experimental*; an integration loses the label when it passes its live validation |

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

## Phase 3 deliverables (0.3.0)

- **Provider contract**: `ProviderInterface`, `AbstractOAuth2Provider` (RFC 6749 authorization code + RFC 7636 PKCE + RFC 7009 revocation), DTOs, and `ProviderRegistry`, which collects providers from `smanlaytics` plugins through the `onSmanlayticsRegisterProviders` event.
- **Security services**:
  - `TokenVault`: XChaCha20-Poly1305, each value bound to its owner as associated data.
  - `KeyProvider`: the key comes from the site secret or from a key file outside the web root.
  - `OAuthStateManager`: single-use, user-bound state with a 10-minute lifetime, plus PKCE S256.
  - `LogSanitizer`, `ActivityLogger` and `AuditLogger`; the audit logger writes to Joomla's User Actions Log.
  - `ApiClient`: HTTPS only, a host allow list per provider, and no redirect following.
- **Account management**:
  - the Connect screen, followed by an account selection screen
  - reauthorisation, with the platform user verified to be the same as before
  - Test Connection, with automatic token refresh
  - disconnect, which deletes the account's data and revokes the authorisation at the platform where supported
  - publish/unpublish and per-account settings
- **Platform credentials**: an edit form for each platform. The client secret is write-only and stored encrypted. The OAuth redirect URI is shown so it can be registered with each platform.
- **Schema 0.3.0**:
  - new `#__smanlaytics_connections` table (one row per authorization grant)
  - tokens are owned by a connection or by an account
  - `accounts.connection_id`
  - the component is registered in `#__action_logs_extensions`
- **Installer**: on a new install, or the first update to 0.3.0, the component is added to the User Actions Log "Events To Log" option.
- **Diagnostics**: an encryption round-trip check and the source of the key.

## Decisions made in Phase 3

- **Connections table**: added to the Phase 1 schema. Several accounts often come from one authorization, for example several Facebook Pages under one login, and they share one refresh token. Some platforms rotate refresh tokens on every use. With a token copy per account, refreshing one account would invalidate the others.
- **No `plg_actionlog_smanlaytics` plugin**: the component writes to the User Actions Log through the core `Actionlog` model, following the `com_actionlogs` options.
- **One redirect URI for all platforms**: the platform is identified by the OAuth `state` value.
- **Test Connection permission**: it requires *Connect Accounts*, because it calls the platform API with the account's token.

## Phase 4: platform integrations

| Platform | Status | Details |
|---|---|---|
| YouTube | Built (0.4.0), **Experimental**: not yet validated against the live API | [providers/youtube.md](providers/youtube.md) |
| Facebook Pages | Built (0.5.0), **Experimental**: not yet validated against the live API | [providers/facebook.md](providers/facebook.md) |
| Instagram | Built (0.6.0), **Experimental**; uses Instagram API with Facebook Login (Page-linked accounts) | [providers/instagram.md](providers/instagram.md) |
| Threads | Built (0.6.0), **Experimental** | [providers/threads.md](providers/threads.md) |
| LinkedIn Pages | Built (0.7.0), **Experimental** | [providers/linkedin.md](providers/linkedin.md) |
| Pinterest | Built (0.7.0), **Experimental** | [providers/pinterest.md](providers/pinterest.md) |
| TikTok | Built (0.8.0), **Experimental** | [providers/tiktok.md](providers/tiktok.md) |
| X | Built (0.8.0), **Experimental**; X API is paid per request | [providers/x.md](providers/x.md) |
| Snapchat Ads (paid) | Built (0.9.0), **Experimental** | [providers/snapchat.md](providers/snapchat.md) |
| Reddit | **Dropped** from the scope (1.0.2) | |

### Shared work done in 0.4.0

- **Data contract:** `AnalyticsProviderInterface` with `MetricDefinition`, `MetricKind` (gauge / counter / unique / ratio), `MetricValue`, `DateRange`, `PostItem`, `PostPage`, `PostMetrics` and `AudienceValue`. A metric a platform does not report is left out, never returned as 0.
- **Experimental label:** `Capabilities::$experimental` shows an *Experimental* badge on the Platform Integrations and Connect screens until an integration has passed live validation.
- **Plugin enabling:** the package installer enables a bundled provider plugin the first time it is installed and keeps the administrator's choice afterwards.

### Shared work done in 0.5.0

- `ApiClient` supports DELETE, and keeps numeric platform error codes (for example Graph API `190`) so that providers can classify errors.
- The browser test `tests/e2e/provider-connect.cjs` checks every provider's authorization request from a per-platform table.

### Shared work done in 0.6.0

- **Token refresh timing:** providers declare how long before expiry a token is refreshed (`refreshLeadSeconds`), and whether the platform refreshes a still-valid access token without a refresh token (`refreshesWithAccessToken`). Meta's 60-day Threads tokens can only be refreshed while still valid. A failed refresh of a still-usable token no longer blocks the request.
- **Threads error format:** `ApiClient` reads the `error_type` / `code` / `error_message` error bodies Threads returns.
- **Shared Meta app:** Facebook Pages revokes only the permissions it alone uses (`pages_read_user_content`, `read_insights`). Before, disconnecting the last Facebook Page could have removed permissions an Instagram integration on the same Meta app depends on.

### Decision: Instagram API

Meta says newly created apps can't use "Instagram API with Instagram Login", and "Unified Login" works with business-portfolio system-user tokens. The integration therefore uses **Instagram API with Facebook Login**, which requires the Instagram account to be linked to a Facebook Page. Unified Login can be added later if needed.

### Shared work done in 0.7.0

- `build/new-provider.sh <key> <Class> "<name>" "<description>"` creates a provider plugin's skeleton and registers it in the package, in the installer's list of bundled plugins and in the test autoloader.
- **Pinterest documentation source:** Pinterest's documentation site renders only with JavaScript. Pinterest's official OpenAPI description (machine-readable) was used instead, and the guides were rendered in a headless browser.

### Notes for 0.8.0

- **TikTok:** the Display API has profile counts and lifetime video counts only, with no daily or audience analytics. Follower history therefore starts at connection and is built from daily snapshots.
- **X:** X API usage is billed per request. The plugin does nothing until credentials are entered (decision D5) and uses the largest page sizes to keep the number of billed requests low. X's per-post daily analytics (last 30 days only) are not used yet.

## Phase 5 deliverables (0.9.0)

- `Service/Sync`: `SyncService`, `MetricStore`, `RateLimitStore` (see the developer guide).
- `plg_task_smanlaytics` with three task types: *Synchronise accounts* (with a time limit), *Refresh access tokens*, *Delete old data*. Installed and enabled with the package; the administrator creates the tasks in System → Scheduled Tasks.
- **Sync Now** on the Social Accounts screen (permission *Run Synchronization*), limited to about 20 seconds per request.
- Job status **Partly done** replaces the unused "Deferred".
- `AccountContext` carries the account's time zone (used by Snapchat ad accounts).
- `AccountService` creates the OAuth state manager lazily, so it can be used from the CLI.
- Stub platform: fixture analytics and failure injection for the new end-to-end test.

### Notes for 0.9.0

- **Snapchat:** paid (advertising) data only. Organic Snapchat analytics need Snap's allowlist-only Public Profile API.
- **Reddit:** not built (later dropped from the scope).
- **Daily metrics** are requested up to yesterday in the platform's reporting time zone; today's partial figures are never stored.

## Phase 6 deliverables (0.10.0)

- `Service/Analytics`: `AnalyticsService` (kind-aware combination, coverage counts, caching), `AnalyticsFilter`, `DateRangePresets`, `ReportBuilder`.
- `Service/Export`: `CsvWriter`, `XlsxWriter` (no PHP extension beyond zlib needed).
- Screens: Overview (KPI tiles with coverage, followers and engagement charts, impressions by platform, top posts), Analytics (any stored metric per platform, per account or total, with the per-account table), Content Performance (latest metric columns, ranking), Audience Insights (per-account breakdowns), Reports (new/edit/delete, view and print, CSV and Excel).
- Shared layouts `layouts/filters.php` and `layouts/chart.php`; every chart has a table view.
- Chart colours validated for light and dark mode (see the developer guide).

### Notes for 0.10.0

- Server-side PDF generation (dompdf) was not added; reports print to PDF from the browser, as agreed (D3).
- A gauge (followers) has no value in a period without a snapshot. With daily synchronisation every day has one; a report for a period in which no synchronisation ran shows no follower value rather than an older one.

## Phase 7: release candidate (1.0.0-rc1)

- Independent security review of all controllers, models, templates, services and providers; findings fixed and covered by `tests/e2e/connect-security.cjs`.
- Performance test with 50 accounts and a year of data; exports made streaming.
- Lifecycle test on MySQL and PostgreSQL: uninstall leaves nothing behind, 0.2.0 → 1.0.0-rc1 gives the same schema as a fresh install, downgrades are refused.
- `docs/troubleshooting.md`, `CHANGELOG.md`, README installation steps.

### What is needed for 1.0.0

1. Run each integration's validation checklist (`docs/providers/<platform>.md`) with a real developer app and test account, and record the results in the testing report. Integrations that pass lose the *Experimental* label.
2. ~~Reddit~~: dropped from the scope in 1.0.2.
3. ~~Optionally: test on MariaDB, and upload the package through the browser installer once.~~ Done: browser installer (rc4), MariaDB and the Joomla 5 → 6 upgrade (1.0.2).

## Joomla 5 support (1.0.0-rc4)

Requested after the release candidate: the package now supports **Joomla 5.3+ and Joomla 6**, and **PHP 8.1+**. The only code change was in the installer scripts (Joomla 6's `InstallerScriptTrait` does not exist in Joomla 5). Joomla 5.0–5.2 are refused, because `Form::addControlField()` arrived in 5.3.

## 1.0.0

Released at the project owner's decision **before** live validation of the integrations (the original plan was to wait for it). The extension is complete and tested; every platform integration remains labelled *Experimental* in the extension and the documentation until it passes its live validation (`docs/validation/`). Expect that the first live run of a platform may need a fix, released as 1.0.x.

## 1.1.0

Advertising analytics at the project owner's request: organic and paid results per platform. Six new integrations, all *Experimental* until validated with a real ad account.

## 1.1.1

Joomla update server, a separate security review of the advertising code with its findings fixed, the Joomla 5 → 6 upgrade repeated, and the press release rewritten for organic and paid analytics.

## 1.1.2

Setup steps with links on every Configure screen and in the platform documents. Redirect address without parameters for TikTok and LinkedIn, and LinkedIn Pages works with an app that has only the Community Management API.

## 1.1.3

Each permission to choose is named and explained in the setup steps of every platform, with the ones to leave out.

## 1.1.4

Facebook Pages and Instagram accounts of a Meta business portfolio can be connected (`business_management`). Clear reasons when no account is offered. App Domains added to the Meta setup steps.

## 1.1.5

Administrator screens follow Joomla's own buttons, icons, headings and forms, and are readable in light and dark mode. Wide tables scroll in place.

## 1.1.6
- Manual synchronisation made reliable after a user could not run it: waiting and interrupted jobs start again with a click, long jobs continue in parts, and every outcome is explained. New button *Sync All Accounts Now*.

## 1.1.7
- Full audit: security findings fixed, Overview and Connect screens rebuilt in Joomla's dashboard style with platform icons, integration guide and developer walkthrough added.

## 1.1.8
- The open findings of the audit: post paging, Google quota errors, one job per account, time zone, search, check-in, chart and filter details.

## 1.1.9
- Facebook Pages confirmed with a real Page by a site owner; its Experimental label is removed.

## 1.1.10
- Immediate findings of the audit: Joomla 5.3 works, unreported ad figures are no longer stored as 0, tests run on GitHub for every push and before every release.

## 1.1.11
- Short-term findings of the audit: four low security findings, safe disconnects and token refreshes, faster clean-up, readable errors, unit tests for the core services, and an automated update and uninstall check.

## 1.1.12
- Remaining findings of the audit: key change without reauthorising, stricter reading of platform answers, exact IDs on MySQL, safer exports, translatable texts, accessibility, changelog in Joomla, and MariaDB and PHP 8.5 in the automated checks.
