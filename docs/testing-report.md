# Testing and Compatibility Report

## Phase 2: component foundation (version 0.2.0), 2026-12-16

### Environment

| Item | Version |
|---|---|
| Joomla | 6.2.2 (official Docker image `joomla:6-php8.3-apache`) |
| PHP | 8.3.37 (native sodium) |
| MySQL | 8.0.46 |
| PostgreSQL | 16 |
| Browser | Chromium (Playwright), headless |
| Joomla settings | Debug on, error reporting *Maximum* |

### Results

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| Install | Package installs through the Joomla CLI installer (same code path as Extension Manager) | Pass | Pass |
| Install | All 11 tables created, schema version recorded, package/component rows, admin menu and submenu created | Pass | Pass |
| Re-install | Same version installed over itself, data kept | Pass | Pass |
| Update | 0.2.0 → 0.2.1 build with an extra index in `updates/<db>/0.2.1.sql`: schema version 0.2.1, index created, existing rows kept | Pass | Pass |
| Downgrade | Installing 0.2.0 over 0.2.1 is refused | Pass (after fix, see below) | Pass |
| Uninstall | No tables, `#__extensions`, `#__menu`, `#__assets` or orphan `#__schemas` rows, and no files or media left | Pass | Pass |
| Screens | All 10 screens and Options: HTTP 200, correct page, no PHP messages, no untranslated keys, no console errors (empty and populated) | Pass | Pass |
| Lists | Each sortable column ascending and descending, with a search filter, on all 5 list screens (38 combinations) | Pass | Pass |
| Output escaping | Account name containing `<b>`, log message containing `<script>` shown as text | Pass | n/a |
| URL safety | A stored `javascript:` permalink is not rendered as a link (only `https://` links are) | Pass | n/a |
| ACL | Manager with default permissions is denied (Joomla default for third-party components) | Pass | n/a |
| ACL | Manager granted `core.manage`: main screens open, Logs and Diagnostics denied (403) | Pass | n/a |
| ACL | Manager also granted `smanlaytics.logs.view`: Logs and Diagnostics open | Pass | n/a |
| ACL | `core.manage` explicitly denied overrides `smanlaytics.logs.view` | Pass | n/a |
| Server logs | No PHP warnings, notices or deprecations from the component | Pass | Pass |
| Static analysis | PHPCS PSR-12: no issues. PHPStan level 6 against Joomla 6.2.2 sources: no errors. | Pass | |

The test rows used for the populated-screen tests were inserted directly into the test databases. They are not part of the extension and are never shipped.

### Defects found and fixed during Phase 2

1. **Installer scripts fatal on PHP 8.3**: redeclaring `$minimumPhp` and `$minimumJoomla` with default values conflicts with `InstallerScriptTrait`. Fixed by assigning them in a constructor.
2. **Downgrade not detected**: `InstallerScriptTrait::checkDowngrade()` did not find the installed manifest when the extension was installed from a package, so 0.2.0 replaced 0.2.1 and left a newer schema behind. Fixed by reading the installed version from `#__extensions` in both installer scripts.
3. **Dashboard and Platforms returned HTTP 500**: an unquoted asset name in two views. Fixed. A stricter smoke test now asserts the final URL and page title, because Joomla's welcome tour had masked a redirect.
4. **Options page title untranslated**: added `COM_SMANLAYTICS_CONFIGURATION`.
5. **Synchronization screen filters hidden**: Joomla's search tools only show the filter panel when there is a search field. Added a search field.

### Not yet tested (later phases)

- The Extension Manager upload form in the browser (the CLI installer uses the same `Installer` class).
- OAuth, token encryption, provider APIs, synchronization, exports. None of these exist yet.
- MariaDB and PHP 8.4.

## Phase 3: accounts, OAuth and security (version 0.3.0), 2026-12-17

Same environment as Phase 2: Joomla 6.2.2, PHP 8.3.37, MySQL 8.0.46, PostgreSQL 16, Chromium through Playwright, debug on and error reporting set to *Maximum*.

### How the OAuth flow was tested

No credentials for a real platform were available. The complete flow was therefore run against a **local stub OAuth 2.0 server**, `tests/fixtures/oauth-stub`, served over HTTPS with a test certificate authority that the Joomla containers trust. A **test-only provider plugin**, `tests/fixtures/plg_smanlaytics_stubprovider`, implements it on the component's real `AbstractOAuth2Provider`, so the code under test is the code that real providers will use. Neither fixture is part of `pkg_smanlaytics`.

The stub server enforces:
- the exact redirect URI
- PKCE S256
- single-use authorization codes
- client authentication
- bearer tokens with expiry
- refresh-token rotation
- RFC 7009 revocation

Each real platform will be validated against its own API in Phase 4.

### Results

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| Update | 0.2.0 → 0.3.0 with existing data: `connections` table created, `tokens` table rebuilt, `accounts.connection_id` added, rows kept, `com_smanlaytics` registered in the User Actions Log | Pass | n/a (fresh install) |
| Install | Fresh 0.3.0 install, including User Actions Log registration and "Events To Log" | Pass (re-install) | Pass |
| Uninstall | All 12 tables, the `#__action_logs_extensions` row, extension rows, menus and files removed | Pass (Phase 2) | Pass |
| Unit tests | 55 tests, 147 assertions (PHPUnit 12): TokenVault, KeyProvider, OAuth state and PKCE (including the RFC 7636 test vector), LogSanitizer, ApiClient URL policy and error classification, OAuth2 base provider, TokenSet | Pass | |
| End-to-end | 27 checks in `tests/e2e/oauth-flow.cjs` (list below) | 27/27 | 27/27 |
| Screens | All 12 screens and Options, with no PHP messages and no untranslated keys | Pass | Pass |
| Static analysis | PHPStan level 6 against Joomla 6.2.2: no errors. **Correction (0.4.0): PHPCS was reported clean, but it had 16 line-length warnings** (0 errors) that a truncated output hid. They were fixed in 0.4.0. | Pass / see correction | |

End-to-end checks:

1. The stub provider is listed as an installed integration.
2. Connecting is refused while the platform has no credentials.
3. Enabling a platform without a client secret is rejected.
4. Credentials are saved; the secret is encrypted at rest and never sent back to the browser.
5. Saving with an empty secret keeps the stored secret.
6. Connect requires a CSRF token.
7. Denying consent shows an error and stores nothing.
8. Consent, then PKCE code exchange, then the account selection page.
9. Pending accounts are not listed as connected.
10. Selecting one account connects it and discards the other.
11. Replaying the OAuth callback is rejected.
12. A forged `state` value is rejected.
13. Tokens are encrypted at rest (no plaintext token anywhere in the tokens table).
14. A second connect reuses the authorization and offers only new accounts.
15. Test Connection works with both the authorization's token and an account-specific token.
16. An expired access token is refreshed automatically and the rotated refresh token is stored.
17. A revoked authorization marks every account of that authorization "reauthorisation required".
18. Reauthorising as a different platform user is refused.
19. Reauthorising as the original user restores all of its accounts.
20. Account settings save; read-only fields cannot be changed by editing the form in the browser.
21. An edit form cannot be opened without going through its edit task.
22. Disconnect deletes accounts, tokens and the authorization, and calls revocation at the platform.
23. Connect, reauthorise, disconnect and credential changes appear, translated, in the Joomla User Actions Log.
24. Neither the client secret nor any token appeared in any admin HTML response or in the component's log table.
25. A Manager without *Connect Accounts* gets 403 on the Connect screen.
26. That Manager also gets 403 when starting a connection, even with a valid CSRF token.
27. A Manager without *Manage API Credentials* gets 403 on the platform credentials form.

### Key change (manual, MySQL)

After the site secret in `configuration.php` was changed:

1. **Client secret.** Test Connection and Connect reported that the stored client secret cannot be decrypted and asked for it to be entered again.
2. **Stored tokens.** After the secret was re-entered, the old tokens failed to decrypt. The message said the key changed, and the account status became `reauth_required`.
3. **Sessions.** Changing the secret also signs out every administrator, because Joomla derives the session name from the secret.

### Defects found and fixed during Phase 3

1. **PHPStan: readonly property bound by reference.** A readonly property was passed to `bind()`, which takes its value by reference. That fails at runtime. Fixed.
2. **Unformatted Test Connection message.** The message showed a raw `%s` instead of the platform name, because the message arguments were lost between the service and the controller. Fixed.
3. **Accounts list showed the raw provider key** for providers outside the built-in catalog. It now shows the provider's declared name.
4. **Token expiry was blank** for accounts that use their authorization's token; the list only joined account-level tokens. It now shows the effective token's expiry. A duplicate "Status" column heading was renamed "Connection".
5. **Test-suite issues, not component defects:**
   - an e2e request listener was used up by an earlier request
   - opcache revalidation (2 s) and the session reset after a secret change had to be accounted for in the key-change test

### Not yet tested

- **Real platform APIs.** Each is validated with its own developer app in Phase 4.
- **A key file instead of the site secret.** This is unit-tested only, not tried on a running site.
- **Scheduled refresh in the background.** That arrives with the Task Scheduler plugin in Phase 5; Phase 3 refreshes tokens on demand.

## Phase 4: YouTube integration (version 0.4.0), 2026-12-17

**No live YouTube or Google API was called.** No Google Cloud credentials were available. The integration is therefore marked *Experimental*.

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| API facts | Endpoints, scopes, metric names, rounding, time zone and quota checked on developers.google.com; sources in `docs/providers/youtube.md` | n/a | n/a |
| Unit tests | 14 YouTube tests on constructed responses in the documented format: authorization parameters, code exchange, identity, discovery, daily metric mapping and derived metrics, no invented impressions or reach, empty reports, snapshot, paging through the uploads playlist with a cursor, 50-ID chunking, hidden counts left out, audience breakdowns, revocation, 403 handling. The full suite is now 69 tests, 245 assertions. | Pass | |
| Update | 0.3.0 → 0.4.0: the YouTube plugin is installed and enabled; schema at 0.4.0 | Pass | Pass |
| Plugin choice kept | An administrator disables YouTube, the package is installed again, and the plugin stays disabled | Pass | Pass |
| Browser | `tests/e2e/youtube-connect.cjs`: Experimental badge, credentials form with redirect URI and scopes, Connect produces the correct Google authorization URL (read from the redirect, not followed), a Google "access denied" callback is handled and nothing is stored | 4/4 | 4/4 |
| Regression | Screen smoke test (12 screens and Options), the 27-check OAuth end-to-end test | Pass | Pass |
| Static analysis | PHPCS PSR-12 exit code 0 (no errors, no warnings); PHPStan level 6 exit code 0 | Pass | |

### Defects found and fixed

1. **PHPCS warnings misreported in Phase 3** (see the correction above). From now on, checks are judged by the tool's exit code.
2. **A YouTube plugin added by an update stayed disabled**, because Joomla installs plugins disabled. The package installer now enables a bundled provider plugin the first time it is installed.
3. **Readable account label.** With only the `openid` scope, Google's userinfo response has no name, so the authorization would have been labelled with a numeric Google ID. The channel title is used instead.
4. **Test issue.** The first version of the YouTube browser test let the browser follow the redirect to `accounts.google.com`. That one run may have opened Google's sign-in page with a fake client ID; no credentials or user data were involved. The test now reads the redirect without following it and blocks any browser request to Google.

### Pending: live validation

See the [validation checklist](providers/youtube.md#validation-checklist). It needs a Google Cloud OAuth client and a channel you own.

## Phase 4: Facebook Pages integration (version 0.5.0), 2026-12-17

**No live Meta API was called.** No Meta app credentials were available. The integration is marked *Experimental*. Open points from contradictions in Meta's documentation are listed in `docs/providers/facebook.md`.

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| API facts | Graph API v27.0 endpoints, permissions, active and deprecated metrics, limits and error codes checked on developers.facebook.com | n/a | n/a |
| Unit tests | 17 Facebook tests on constructed responses in the documented format, covering: authorization URL, the two-step exchange to a long-lived token, no refresh, app-scoped identity, ANALYZE filter and paging in Page discovery, Pacific-day mapping of `end_time`, reactions by type, derived follower change, deprecated metrics not requested, 90-day windows, a withdrawn metric skipped without losing the others, error 190 → reauthorise, error 4 → quota, snapshot, post paging, post metrics with and without insights, per-permission revocation, no audience requests. Full suite: 86 tests, 312 assertions. | Pass | |
| Update | 0.4.0 → 0.5.0: the Facebook plugin is installed and enabled; YouTube and the stub keep their state | Pass | Pass |
| Browser | `tests/e2e/provider-connect.cjs` for YouTube and Facebook: Experimental badge, credentials form, correct authorization URL (redirect not followed), "access denied" handled | 8/8 | 8/8 |
| Regression | All 12 screens and Options; the 27-check OAuth test; no PHP warnings in the server logs | Pass | Pass |
| Static analysis | PHPCS exit code 0, PHPStan level 6 exit code 0 | Pass | |

### Pending: live validation

See the [validation checklist](providers/facebook.md#validation-checklist). It needs a Meta app and a Page with at least 100 likes on which you have the ANALYZE task.

## Phase 4: Instagram and Threads integrations (version 0.6.0), 2026-12-17

**No live Meta API was called.** Both integrations are marked *Experimental*.

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| API facts | Instagram (all three login options, permissions, current and deprecated metrics, limits) and Threads (OAuth, tokens, insights, limits) checked on developers.facebook.com; sources in `docs/providers/` | n/a | n/a |
| Unit tests | Instagram (12): Facebook Login scopes, Page → Instagram account discovery, per-day totals, `reach` as unique, optional metrics rejected without losing the rest, 90-day history limit, snapshot, media paging, metrics per media type, albums, stories with too few viewers, demographics breakdown format, error mapping. Threads (11): two-step token, refresh with the access token, 7-day refresh window, string user ID, profile-view series plus per-day totals at Pacific midnight, clicks summed, 2024-04-13 floor, followers, reposts marked, in-development post metrics optional, both error formats. Facebook revocation test updated. Full suite: 109 tests, 427 assertions. | Pass | |
| Update | 0.5.0 → 0.6.0: Instagram and Threads plugins installed and enabled | Pass | Pass |
| Browser | `provider-connect.cjs` for YouTube, Facebook, Instagram and Threads | 16/16 | 16/16 |
| Regression | All 12 screens and Options. The 27-check OAuth test passes, including the rewritten refresh decision (refresh, revoked-token and reauthorisation paths). No PHP warnings in the server logs. | Pass | Pass |
| Static analysis | PHPCS exit code 0, PHPStan level 6 exit code 0 | Pass | |

### Defects found and fixed

1. **Revocation across shared Meta apps.** Disconnecting the last Facebook Page revoked `pages_show_list` and `pages_read_engagement`, which an Instagram integration on the same Meta app also needs. Facebook now revokes only the permissions it alone uses.
2. **Refresh timing.** Tokens that can only be refreshed while still valid (Threads) would have been refreshed too late (within 2 minutes of expiry). Providers now declare a refresh window.

## Phase 4: LinkedIn and Pinterest integrations (version 0.7.0), 2026-12-17

**No live LinkedIn or Pinterest API was called.** Both integrations are marked *Experimental*.

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| API facts | LinkedIn: learn.microsoft.com (OAuth, Community Management API, versioning, statistics, posts, limits). Pinterest: official OpenAPI v5.32.0 plus the rendered authentication and rate-limit guides. | n/a | n/a |
| Unit tests | LinkedIn (9): scopes, tokens with and without a refresh token, version headers, administered organizations via `organizationTarget`, Rest.li day intervals (organic share statistics, organic and paid follower gains), the 2-day follower lag, follower count, demographic facets, posts and per-post statistics for shares and ugcPosts, 401 and 426. Pinterest (9): scopes, Basic auth with `continuous_refresh`, refresh-token rotation, revoking both tokens, discovery, READY-only daily analytics with `content_type=ORGANIC`, 90-day clamp, Pins with lifetime metrics, snapshot, 401 and 429. Full suite: 127 tests, 497 assertions. | Pass | |
| Update | 0.6.0 → 0.7.0: LinkedIn and Pinterest plugins installed and enabled | Pass | Pass |
| Browser | `provider-connect.cjs` for 6 platforms | 24/24 | 24/24 |
| Regression | 12 screens and Options, 27-check OAuth test, no PHP warnings | Pass | Pass |
| Static analysis | PHPCS and PHPStan level 6 exit code 0 | Pass | |

One Pinterest unit test had a wrong expectation: a range clamped to 90 days fits in one request. The test was corrected; the code was right.

## Phase 4: TikTok and X integrations (version 0.8.0), 2026-12-17

**No live TikTok or X API was called.** Both integrations are marked *Experimental*.

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| API facts | TikTok: developers.tiktok.com (Login Kit for Web, token management, scopes, Display API user info, video list and query, error handling). X: docs.x.com Markdown sources (OAuth 2.0 with PKCE, users/me, user posts, posts by IDs, post analytics, pricing, rate limits). | n/a | n/a |
| Unit tests | TikTok (13): `client_key` and comma scopes, form client authentication, refresh-token lifetime from `refresh_expires_in`, refresh-token replacement, a token error inside a 200 response, revoke, discovery, profile-count snapshot, missing counts left out, video list cursor, video query in chunks of 20, `access_token_invalid` and an error inside a 200 API response. X (10): PKCE S256, Basic auth, revoke, discovery, snapshot from `public_metrics`, post paging with `next_token`, post metrics in chunks of 100, 401 and 429. Full suite: 150 tests, 583 assertions. | Pass | |
| Update | 0.7.0 → 0.8.0: TikTok and X plugins installed and enabled, schema 0.8.0 | Pass | Pass |
| Browser | `provider-connect.cjs` for 8 platforms (TikTok sends `client_key`; X sends a PKCE challenge) | 32/32 | 32/32 |
| Regression | 12 screens and Options, 27-check OAuth test, no PHP warnings | Pass | Pass |
| Static analysis | PHPCS and PHPStan level 6 exit code 0 | Pass | |

### Defects found and fixed

- **TikTok refresh-token lifetime was lost.** TikTok names it `refresh_expires_in`, which the shared token parser did not read, so the expiry of the refresh token was never stored. The TikTok provider now maps it, and also maps a token error returned with HTTP 200 (`invalid_grant`) to "Reauthorisation required".
- **Browser test matched the wrong platform.** Filtering rows by the text "X" matched every platform with an X in its row. Rows and cards are now matched by a heading that starts with the platform name.

## Phase 4 Snapchat and Phase 5 analytics engine (version 0.9.0), 2026-12-17

**No live Snapchat API was called.** Snapchat is marked *Experimental*. Reddit was not built (documentation not readable).

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| API facts | developers.snap.com: authentication, organizations, ad accounts, measurement, API patterns, errors, rate limits, Public Profile API. Reddit: only the archived 2015–2016 wiki was readable. | n/a | n/a |
| Unit tests | Snapchat (11): scope, form client authentication, ad-account discovery skipping test accounts, email not kept, day boundaries in the account's time zone, finalised days only, micro-currency and milliseconds conversion, 7-day windows across a daylight-saving change, campaign paging with `next_link`, a foreign `next_link` ignored, lifetime campaign stats, an error in a 200 response, 401. Full suite: 161 tests, 631 assertions. | Pass | |
| Update | 0.8.0 → 0.9.0: Snapchat and task plugins installed and enabled | Pass | Pass |
| Synchronisation | `sync-flow.cjs` (15 checks): Sync Now, 90-day back-fill, values checked against the fixture formula, a missing value not stored as 0, posts over two pages, post metrics, audience, incremental run rewriting only the 3 trailing days, rate limit pausing the platform with no further calls, temporary failure retried after more than 4 minutes, permission failure giving "Partly done" with other data kept, platform text escaped, the three task types offered, scheduled sync created in the UI and run by `cli/joomla.php scheduler:run`, an account not due not queued, clean-up task, authorization failure marking the account and stopping scheduled runs, disconnect deleting all data | 15/15 | 15/15 |
| Browser | `provider-connect.cjs` for 9 platforms | 36/36 | 36/36 |
| Regression | 12 screens and Options, 27-check OAuth test, no PHP warnings | Pass | Pass |
| Static analysis | PHPCS and PHPStan level 6 exit code 0 | Pass | |

### Defects found and fixed

- **Scheduled tasks could not use the account service from the CLI.** `AccountService` created the OAuth state manager, which needs a web session, as soon as it was built. It is now created on first use, so the scheduled sync task works from `cli/joomla.php`.
- **Account time zones were not passed to providers.** The time zone was stored per account but not given to providers; Snapchat needs it to request whole days in each ad account's time zone.
- **PHPStan could not load core scheduler classes** used by the task plugin; the test bootstrap now autoloads the core component namespaces it needs.
- Test-side: the scheduler's task form requires an interval, the stub's user IDs are `stubuser1…`, and a date `LIKE` query in the test did not work on PostgreSQL.

## Phase 6: visualisation, reports and exports (version 0.10.0), 2026-12-17

| Area | Test | MySQL | PostgreSQL |
|---|---|---|---|
| Unit tests | Date presets in the administrator's time zone (all presets, time-zone day boundary, custom ranges ordered, capped and validated, fallback), report periods, filter cache keys, CSV quoting and formula neutralisation, XLSX structure (well-formed XML, typed numbers, no formulas, escaped text, sheet names). Full suite: 176 tests, 670 assertions. The XLSX output was also opened with openpyxl and LibreOffice. | Pass | |
| Update | 0.9.0 → 0.10.0 | Pass | Pass |
| Analytics | `analytics-flow.cjs` (19 checks): totals equal to the fixture formula for 30 days, 7 days, one account and a custom range; "N of M accounts" coverage; latest-value and change for followers; engagement rate; chart data with gaps for missing days and carried-forward followers; table views; two accounts of one platform in different colours; top posts escaped and ranked; CSV and Excel exports (contents checked, opened with openpyxl); export refused without token; saved report created, viewed with charts, exported as CSV (formula neutralised) and Excel (three sheets, no formulas); Content Performance metric columns and ranking; Audience per account; cached results cleared by a synchronisation; dark mode redraw; no console errors | 19/19 | 19/19 |
| Regression | Sync 15/15, OAuth 27/27, connect 36/36, smoke (all screens), no PHP warnings | Pass | Pass |
| Visual check | Overview, Analytics, Audience and a report in light and dark mode (screenshots reviewed) | Pass | |
| Static analysis | PHPCS and PHPStan level 6 exit code 0 | Pass | |

### Defects found and fixed

- **Audience and Content Performance failed with SQL errors** when they had data: a subquery used `whereIn()`, whose bound values are lost when the subquery is embedded as text. Integer lists in subqueries are now inlined.
- **Audience breakdowns did not show for periods ending yesterday**: a breakdown captured on day D covers data up to D - 1; periods now include captures up to the day after their end.
- **The account list of the report form raised PHP warnings**: the SQL field needed explicit key and value columns.
- **An ORDER BY was built from an array**, producing invalid SQL on the Audience screen.
- **Ratios were all shown as percentages**: average view duration (seconds), Instagram Reels watch time (milliseconds) and YouTube view percentage (already ×100) are now shown in their own units; only fractional rates are shown as percentages.
- **Chart readability** (found in the screenshot review): duplicate axis labels from compact notation (8.4k, 8.4k); a single day between two gaps was invisible; line charts were forced to start at zero, flattening follower changes.
- **Overview account counts** used all accounts instead of the accounts selected by the filter.

## Phase 7: release candidate (version 1.0.0-rc1), 2026-12-17

### Security

An independent review read every controller, model, view, template, layout, service and provider, compared against the Joomla 6.2.2 source. It found no issue exploitable without a logged-in administrator. Findings and outcome:

| # | Finding | Outcome |
|---|---|---|
| 1 | The account selection after signing in was addressed by a sequential number: another administrator with the Connect permission could view, confirm or discard it (and so remove and revoke that sign-in), activate pending accounts through Test Connection, or take over accounts of another working authorization by connecting with their own platform login | Fixed: the selection is bound to the session that signed in; Test Connection refuses pending accounts; accounts of a working authorization are not moved (only those of a broken one are). Tested in `connect-security.cjs` |
| 2 | The account form let a user with *Edit* but not *Edit State* change the published state | Fixed: the field is disabled and filtered, as in core components |
| 3 | The check that edit forms are opened through their edit task could be bypassed with `layout=_:edit` (the same pattern exists in core) | Fixed: the layout is normalised like the view does it, and the platform and account edit views check permissions themselves. Tested |
| 4 | A public helper of the export controller was routable as a task (no effect beyond an error) | Fixed: made private. Tested |
| 5 | Platform error texts are shown to all component users, while the log needs *View Logs* | Accepted: the texts are escaped and pass through the log sanitiser; they are needed to act on account errors |
| 6 | Meta (Facebook, Instagram) and Threads requests carry the access token as a query parameter | Kept: this is how Meta's and Threads' documentation specify it. Requests are HTTPS-only, URLs are never logged, and the log sanitiser removes `access_token=` values |

Areas the review found without issue: CSRF and permission checks on every task, SQL (all values bound or quoted, ordering whitelisted), output escaping (including links and chart data), secret handling (write-only client secret, encrypted tokens bound to their account, sanitised logs), outgoing requests (HTTPS, per-platform host allowlist, no redirects followed, provider paging links checked), export file names and formula neutralisation, OAuth state and PKCE, installer scripts.

### Performance

Synthetic data (removed afterwards): 50 accounts, 365 days × 15 metrics (273,750 daily values), 25,000 posts, 375,000 post captures; MySQL 8.0, PHP 8.3 with `memory_limit` 128 MB, Docker on a shared machine.

| Screen or action | Without cache | Cached |
|---|---|---|
| Overview, last 30 days | 0.56 s | 0.19 s |
| Overview, last 90 days | 0.60–0.79 s | 0.18 s |
| Overview, 365 days | 1.0 s | 0.21 s |
| Analytics, 365 days per platform | 1.1 s | 0.16 s |
| Analytics, 90 days per account (50 accounts) | 0.48 s | 0.20 s |
| Content Performance, ranked (25,000 posts) | 0.36 s | 0.39 s |
| CSV export, 365 days (273,750 rows, 24 MB) | 1.5 s | |
| Excel export, 365 days (273,751 rows, 7.2 MB) | 8.7 s | |

Daily metric queries use the primary key (`account_id, metric_key, metric_date`) as a range scan. **Defect found:** the first export of this data ran out of memory (128 MB), because all rows were collected in arrays; exports now stream (CSV row by row, Excel sheets written to temporary files), and the full workbook was verified to contain all rows. **Readability:** a chart with 50 accounts now shows the seven largest and "Other"; its table lists all 50.

### Install, upgrade and uninstall

On both databases (Joomla 6.2.2 CLI installer, the same installer code as the browser upload):

| Step | MySQL 8.0 | PostgreSQL 16 |
|---|---|---|
| Uninstall: no tables, extension records, menu items, assets, action-log entry or files left (the test-only stub plugin excepted) | Pass | Pass |
| Install 0.2.0, then upgrade directly to 1.0.0-rc1: all update scripts run, schema 1.0.0-rc1, all plugins enabled | Pass | Pass |
| Upgraded schema identical to a fresh install (129 columns; indexes 51 / 28 entries) | Pass | Pass |
| Installing 0.2.0 over 1.0.0-rc1 refused | Pass | Pass |
| Scheduled tasks of the package removed on uninstall, core tasks kept | Pass | |

**Defect found:** uninstalling the package left all plugins installed, because the package manifest named plugins `plg_smanlaytics_<name>`, while Joomla identifies a plugin in a package by its element (`<name>`). Fixed; existing installations are fixed by updating, because the uninstall reads the installed copy of the manifest.

### Final regression (1.0.0-rc1)

| Suite | MySQL | PostgreSQL |
|---|---|---|
| Unit tests (176 tests, 670 assertions), PHPCS, PHPStan level 6 | Pass | |
| `connect-security.cjs` | 9/9 | 9/9 |
| `analytics-flow.cjs` | 19/19 | 19/19 |
| `sync-flow.cjs` | 15/15 | 15/15 |
| `oauth-flow.cjs` | 27/27 | 27/27 |
| `provider-connect.cjs` (9 platforms) | 36/36 | 36/36 |
| `admin-smoke.cjs` (all screens and Options) | Pass | Pass |
| PHP warnings, notices or errors in the server log during the runs | none | none |

### Compatibility

| Item | Status |
|---|---|
| Joomla 6.2.2 | Tested |
| PHP 8.3 | Tested |
| MySQL 8.0 / PostgreSQL 16 | Tested |
| PHP 8.4 and 8.5 | Tested (see "PHP versions 8.1 to 8.5" below) |
| MariaDB 10.11 and 11.4 | Tested (see "MariaDB and Joomla 5 → 6 upgrade (1.0.2)" below) |
| Upgrading Joomla 5.4 → 6.2 with the package installed | Tested (same section) |
| Other Joomla 6.x | Not tested |
| Upload through the browser installer | Tested (see "Joomla 5 support" below) |
| Joomla 5.3 / 5.4 | 5.4 tested. 5.3: only the installation was tested; the screens failed until 1.1.10 (see there) |
| Live platform APIs | **Not tested** for any integration; see each provider's validation checklist |

## Validation tool (after 1.0.0-rc1), 2026-12-17

| Test | MySQL | PostgreSQL |
|---|---|---|
| `validate-flow.cjs` (6 checks) | 6/6 | 6/6 |
| Regression: OAuth 27/27, sync 15/15, security 9/9, smoke | Pass | Pass |
| Unit tests, PHPCS, PHPStan level 6 | Pass | |

The live YouTube validation itself is pending: it needs a Joomla site reachable from the channel owner's browser over HTTPS and the owner's Google sign-in (see `docs/validation/youtube-live.md`).

## PHP versions 8.1 to 8.5, 2026-12-17

Joomla 6 requires PHP 8.3 (`JOOMLA_MINIMUM_PHP = 8.3.0` in Joomla 6.2.2); the package declares the same minimum. On PHP 8.1 and 8.2 Joomla 6 itself stops with "unsupported PHP version" before any extension code runs, so only the syntax could be checked there.

| Check | 8.1.34 | 8.2.37 | 8.3.38 | 8.4.29 | 8.5.14 |
|---|---|---|---|---|---|
| Syntax of all 188 PHP files (`php -l`) | Pass | Pass | Pass | Pass | Pass |
| Joomla 6 runs | No (Joomla refuses) | No (Joomla refuses) | Yes | Yes | Yes |
| Unit tests (176 tests, 670 assertions), with deprecations, warnings and notices shown | n/a | n/a | Pass, none | Pass, none | Pass, none |
| PHPStan level 6 with that version's rules (`phpVersion`) | n/a | n/a | Pass | Pass | Pass |
| Joomla 6.2.2 site (official `joomla:6-php<version>-apache` images, MySQL 8.0), debug on, error reporting maximum | n/a | n/a | 8.3.37 | 8.4.29 | 8.5.14 |
| `provider-connect.cjs` | | | 36/36 | 36/36 | 36/36 |
| `oauth-flow.cjs` | | | 27/27 | 27/27 | 27/27 |
| `connect-security.cjs` | | | 9/9 | 9/9 | 9/9 |
| `sync-flow.cjs` (including scheduled tasks run by the CLI on that PHP version) | | | 15/15 | 15/15 | 15/15 |
| `analytics-flow.cjs` | | | 19/19 | 19/19 | 19/19 |
| `validate-flow.cjs` | | | 6/6 | 6/6 | 6/6 |
| `admin-smoke.cjs` (12 screens) | | | Pass | Pass | Pass |
| PHP deprecations, warnings, notices or errors in the server log | | | none (6,147 requests) | none (3,914) | none (3,979) |

The 8.4 and 8.5 sites ran on the same Joomla files and database as the 8.3 site, so exactly the same installation was tested on each version.

## Joomla 5 support (version 1.0.0-rc4), 2026-12-17

The package now supports Joomla 5.3+ and Joomla 6 with PHP 8.1+. Joomla 5 sites were created from the official `joomla:5.x` images; debug mode and maximum error reporting were on.

### Static analysis and unit tests

| Check | Result |
|---|---|
| PHPStan level 6 against Joomla 6.2.2 | No errors |
| PHPStan level 6 against Joomla 5.3.4 with PHP 8.1 rules (`phpstan-joomla5.neon.dist`) | No errors. Before the change: `InstallerScriptTrait` missing (installer scripts, fixed) and `createQuery()` not declared on Joomla 5's `DatabaseInterface` (82 calls; the method exists on `DatabaseDriver`, which the database object always is, so it works) |
| Search for PHP functions and classes newer than 8.1 | None used |
| Unit tests (176 tests, 670 assertions) on PHP 8.1 and 8.2 (PHPUnit 10.5) and 8.3 (PHPUnit 12) against Joomla 5.3.4, and on 8.3 against Joomla 6.2.2 | Pass, no deprecations, warnings or notices |

Which Joomla 5 releases have the APIs the package uses (checked in the 5.0.3, 5.1.4, 5.2.6, 5.3.4 and 5.4.12 sources): `DatabaseDriver::createQuery()`, `InstallerScriptInterface`, the scheduler's `TaskPluginTrait` and `getDocument()` exist in all of them; `Form::addControlField()` only from 5.3. Hence the minimum of Joomla 5.3.

### Browser suites

| Site | provider-connect | oauth-flow | connect-security | sync-flow | analytics-flow | validate-flow | smoke | PHP messages in the server log |
|---|---|---|---|---|---|---|---|---|
| Joomla 5.4.12, PHP 8.1.33, MySQL 8.0 | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12 screens | none (3,383 requests) |
| Joomla 5.4.12, PHP 8.3, PostgreSQL 16 | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12 screens | none (3,452 requests) |
| Joomla 6.2.2, PHP 8.3, MySQL 8.0 (after the installer change) | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12 screens | none (3,776 requests) |
| Joomla 6.2.2, PHP 8.3, PostgreSQL 16 (after the installer change) | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12 screens | none (3,843 requests) |
| Joomla 6.2.2, PHP 8.4, PostgreSQL 16 (before the installer change) | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12 screens | none (3,814 requests) |

### Installation

| Step | Result |
|---|---|
| Install with the browser installer (*Upload Package File*) on Joomla 5.3.4, PHP 8.1 | "Installation of the package was successful." |
| Same on Joomla 5.2.6 | Refused: "You don't have the minimum Joomla version requirement of J5.3.0"; nothing left behind |
| Update to rc4 with the browser installer on Joomla 6.2.2 (MySQL, PostgreSQL) and Joomla 5.4.12 (PHP 8.1 MySQL, PostgreSQL) | Successful on all four |
| Uninstall on Joomla 5.4.12 (MySQL with PHP 8.1, PostgreSQL): tables, extension records, action-log entry, scheduled tasks and files removed; reinstall works | Pass |

This also closes the earlier open item "upload through the browser installer".

### Not tested

- ~~Upgrading Joomla core from 5 to 6 with the package installed.~~ Tested in 1.0.2.
- ~~PHP 8.2 on a running Joomla 5 site~~ Tested in 1.0.2 (MariaDB site); PHP 8.4 on Joomla 5.
- ~~MariaDB.~~ Tested in 1.0.2.

## 1.0.0, 2026-12-17

Version change only (1.0.0-rc4 → 1.0.0, no code change); checked with an install-as-update and the smoke test on Joomla 5 and Joomla 6 (below). Live platform validation: **not yet done for any integration**.

## Live API probe (version 1.0.1), 2026-12-18

`tests/live/api-probe.php` sends every request of each integration to the **real platform API** with deliberately invalid credentials: the consent page with a fake app ID; the token exchange, refresh and revocation with fake app credentials; and every data method with a fake access token. 108 calls across the nine integrations. The complete output is in `docs/live-probe/2026-12-18.md`.

| What it shows | Result |
|---|---|
| Every endpoint the integrations call exists | Yes: no call answered 404 |
| The consent pages accept our parameters | Yes: each platform rejected the fake app ID itself (error page, login redirect or "invalid client" message) |
| The token endpoints accept the form of our requests | Yes: fake app credentials or codes were rejected with each platform's documented OAuth errors (`invalid_client`, `invalid_grant`, Meta code 101, Pinterest code 2) |
| An invalid access token leads to "Reauthorisation required" | Yes on all nine, after the X fix below (74 calls classified as authorization failures) |

**Defects found and fixed (1.0.1):**
- **X revocation:** the live API answered "Missing required parameter [token_type_hint]", which X's documentation examples leave out. Fixed; the live API now answers `{"revoked":true}`.
- **X unknown token:** `/2/users/me` answers a token it does not recognise with HTTP 403 "Authenticating with OAuth 2.0 Application-Only is forbidden", which was classified as a permission problem. Fixed: it now means reauthorisation.
- **TikTok revocation:** failures come with HTTP 200 and `{"error":"invalid_grant",…}`, which was ignored. Fixed: reported as an error.
- **Threads consent page:** `threads.com/oauth/authorize` redirects permanently to `www.threads.com/oauth/authorize`. Now the canonical address is used.
- **Error messages:** Google's descriptions contained HTML entities (`&#39;`), and the log sanitiser hid "OAuth 2.0" as `[redacted]`. Both fixed.

**Confirmed open points:**
- **Threads invalid token:** answered with error code 190, as the integration assumed.
- **Meta (Facebook, Instagram, Threads):** invalid tokens are answered with HTTP 400 and code 190, not 401. The integrations already map 190 to reauthorisation.

**Not shown by this test:** that real data is read correctly. That needs a real account per platform (`docs/validation/`). The integrations stay *Experimental*.

Unit tests after the fixes: 180 tests, 679 assertions. Browser suites `provider-connect`, `oauth-flow` and `validate-flow` pass on Joomla 6.2.2 (MySQL) and Joomla 5.4.12 (PHP 8.1, MySQL). PHPCS and PHPStan (Joomla 6, and Joomla 5 with PHP 8.1 rules) report nothing.

## MariaDB and Joomla 5 → 6 upgrade (1.0.2), 2026-12-18

### MariaDB

Each site was set up from scratch with debug mode and maximum error reporting, the package installed, and every browser suite run.

| Site | provider-connect | oauth-flow | connect-security | sync-flow | analytics-flow | validate-flow | Screens | PHP messages |
|---|---|---|---|---|---|---|---|---|
| Joomla 6.2.2, PHP 8.3, MariaDB 10.11.20 | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12/12 | 0 in 3,827 requests |
| Joomla 6.2.2, PHP 8.4, MariaDB 11.4.14 | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12/12 | 0 in 3,859 requests |
| Joomla 5.4.12, PHP 8.2, MariaDB 11.4.14 | 36/36 | 27/27 | 9/9 | 15/15 | 19/19 | 6/6 | 12/12 | 0 in 3,426 requests |

On the MariaDB 10.11 site, validate-flow first failed one check: the test expected the report to say "Package: 1.0.0". The test now accepts any version; rerun, 6/6.

### Upgrading Joomla 5 to 6 with the package installed

1. A Joomla 5.4.12 site (PHP 8.3, MySQL 8.0) with the package installed, an account connected and synchronised: 2 accounts, 360 daily metric rows, 6 posts, 4 synchronisation jobs, a saved report. All 12 `#__smanlaytics_*` tables were checksummed.
2. Joomla's own **System → Update → Joomla → Upload & Update**, with the official `Joomla_6-2-2-Stable-Update_Package.zip` (its SHA-512 matches Joomla's signed update metadata at `update.joomla.org/cms/targets.json`). Joomla answered "Your site has been updated. Your Joomla version is now 6.2.2."
3. After the upgrade: **all 12 tables identical** (same checksums and row counts), all 11 extension records still installed and enabled at their versions, files in place.
4. All six browser suites, the screen check (12/12) and the server log (0 PHP messages in 3,818 requests) pass on the upgraded site, after installing 1.0.2 over itself on Joomla 6.

**Defect found:** the screen check on the upgraded site, which still had synchronisation history, showed the raw key `COM_SMANLAYTICS_JOB_TYPE_FULL` on the Synchronisation screen. The suites clean up their data, so the screen had never been checked with a finished job before. The missing label, and the one for accounts waiting for selection after sign-in (`pending`), are added, and the new unit test `LanguageLabelsTest` checks that every stored status and job type has a label.

Unit tests: 190 tests, 699 assertions. PHPCS and PHPStan (Joomla 6, and Joomla 5 with PHP 8.1 rules) report nothing.

## 1.1.0: organic and paid analytics, 2026-12-22

| Test | Result |
|---|---|
| All 8 browser suites on Joomla 6.2.2 (PHP 8.3) with MySQL and with PostgreSQL | Pass, no PHP messages |
| All 8 browser suites on Joomla 5.4.12: PHP 8.1 with MySQL, and PostgreSQL | Pass, no PHP messages |
| Unit tests (221), PHPCS, PHPStan against Joomla 5 and Joomla 6 | Pass |
| Update 1.0.2 → 1.1.0 on MySQL and PostgreSQL: data kept, Snapchat spend converted, new plugins enabled, same schema as a fresh install | Pass |
| Uninstall on MySQL and PostgreSQL: no tables, records, tasks or files left | Pass |
| Live API probe of the six new integrations with invalid credentials ([results](live-probe/2026-12-22.md)): every endpoint exists, an invalid token becomes "Reauthorisation required" on all six | Pass |
| **Real ad accounts** | **Not tested** |

New suite: `tests/e2e/ads-flow.cjs`. Not repeated for 1.1.0: the Joomla 5 → 6 upgrade (last run with 1.0.2).

Defect found and fixed before release: the TikTok authorization URL was dropped when the credentials form was saved, because Joomla builds the form without a record ID at that point.

### MariaDB, PHP 8.4 and PHP 8.5

Run on 2026-12-22 with the published `pkg_smanlaytics-1.1.0.zip`. Each site passed all 8 browser suites with no PHP message in the server log (debug on, error reporting *Maximum*).

| Joomla | PHP | Database |
|---|---|---|
| 6.2.2 | 8.3 | MariaDB 10.11 |
| 6.2.2 | 8.4 | MariaDB 11.4 |
| 6.2.2 (new site, package uploaded in the browser) | 8.5 | MariaDB 11.4 |
| 6.2.2 | 8.4 | MySQL 8.0 |
| 6.2.2 | 8.5 | MySQL 8.0 |
| 6.2.2 | 8.4 | PostgreSQL 16 |
| 6.2.2 | 8.5 | PostgreSQL 16 |
| 5.4.12 | 8.2 | MariaDB 11.4 |

The 221 unit tests and PHPStan with each version's rules also pass for PHP 8.4 and 8.5.

### Platform sandboxes

No platform offers a sandbox that answers without a registered app and a sign-in. Checked with invalid tokens on 2026-12-22:

- **Pinterest** (`api-sandbox.pinterest.com`): recognises every call of the ads integration. Organic daily analytics answer "This endpoint does not support sandbox requests"; Pin analytics are marked as unavailable in Pinterest's API description.
- **TikTok for Business** (`sandbox-ads.tiktok.com`): recognises the calls of the ads integration that were tried (user, advertiser, campaigns, report).
- **X Ads** (`ads-api-sandbox.x.com`): documented, but not reachable from the test environment.

## 1.1.1: update server and security review of the ads code, 2026-12-22

### Security review

The code added between 1.0.2 and 1.1.0 was reviewed separately from its development, by an AI reviewer that did not write it. No high-severity finding, two medium, three low; all fixed.

| Severity | Finding | Fix | Test |
|---|---|---|---|
| Medium | TikTok (Ads): an authorization URL with a backslash in the host passed the check and led to another site, with a valid sign-in state. Needs the permission to manage credentials | Plain TikTok host names only, no port or user name | Unit |
| Medium | X (Ads): requests and memory grew with the number of campaigns, and a rate limit discarded all progress. Jobs that crash were restarted without limit | Steps of 7 days, resuming, constant memory; crashed jobs count as attempts | Unit, `sync-flow.cjs` (with the test platform) |
| Low | Printed advertising report said "Organic data only" | Heading follows the report | `ads-flow.cjs` |
| Low | Four account lists were read without a page limit | Limit of 100 pages, stop on a repeated cursor | Unit (X) |
| Low | `auth_code` in JSON and tokens quoted in prose were not removed from texts | Patterns added | Unit |

### Updating through Joomla

A build marked 1.1.0 with its update address on a local HTTPS server was updated on *System → Update → Extensions*, on Joomla 6.2.2 (PHP 8.3) and Joomla 5.4.12 (PHP 8.1):

- Joomla finds 1.1.1 and shows it with its release link.
- A changed package is refused ("The checksum verification failed"), and 1.1.0 stays installed.
- The correct package is installed, and the update address changes to the one of 1.1.1.

### Regression

| Test | Result |
|---|---|
| All 8 browser suites on Joomla 6.2.2 (PHP 8.3) with MySQL and with PostgreSQL | Pass, no PHP messages |
| All 8 browser suites on Joomla 5.4.12: PHP 8.1 with MySQL, and PostgreSQL | Pass, no PHP messages |
| Joomla 5.4 → 6.2.2 with 1.1.1 installed: all 12 tables, the extension records and the update address identical before and after; then all 8 browser suites on the upgraded site | Pass, no PHP messages |
| Update 1.0.2 → 1.1.1 on MySQL and PostgreSQL: data kept, same schema as a fresh install | Pass |
| Uninstall on MySQL and PostgreSQL: no tables, records, tasks, update address or files left | Pass |
| Unit tests (225), PHPCS, PHPStan against Joomla 5 and 6 and for PHP 8.5 | Pass |

The analytics suite first failed on two sites because several sites were tested at once and shared one test OAuth server, which another site had reset. It passed when the sites took turns.

**Real accounts: not tested.**

### MariaDB, PHP 8.4 and PHP 8.5

Run with the published `pkg_smanlaytics-1.1.1.zip`. Each site passed all 8 browser suites (161 checks) with no PHP message in the server log (debug on, error reporting *Maximum*).

| Joomla | PHP | Database |
|---|---|---|
| 6.2.2 | 8.3 | MariaDB 10.11 |
| 6.2.2 | 8.4 | MariaDB 11.4 |
| 6.2.2 | 8.5 | MariaDB 11.4 |
| 6.2.2 | 8.4 | MySQL 8.0 |
| 6.2.2 | 8.5 | MySQL 8.0 |
| 6.2.2 | 8.4 | PostgreSQL 16 |
| 6.2.2 | 8.5 | PostgreSQL 16 |
| 5.4.12 | 8.2 | MariaDB 11.4 |

The 225 unit tests and PHPStan with each version's rules also pass for PHP 8.4 and 8.5.

## 1.1.2: setup steps, redirect address without parameters, 2026-12-26

The setup steps were written from the platforms' own setup pages, read on 2026-12-26. Every link (48 addresses) was opened in a browser. Meta's app dashboard answers "Page Not Found" until you sign in, so those steps say to sign in first; pages behind a sign-in were only checked up to the sign-in form.

Two setup problems were found while writing the steps, and fixed:

- **TikTok** refuses redirect addresses with parameters, and **LinkedIn** ignores the parameters. Both now use a static page that passes the answer on to Joomla.
- **LinkedIn** allows no second product on an app with the *Community Management API*, but the integration also needed *Sign In with LinkedIn*. It now identifies the member with `r_basicprofile` (`/v2/me`). The live address answered an invalid token with `INVALID_ACCESS_TOKEN`, as documented.

| Test | Result |
|---|---|
| All 8 browser suites on Joomla 6.2.2 with MySQL and PostgreSQL and on Joomla 5.4.12 (PHP 8.1) with MySQL, updated from the published 1.1.1 | Pass, no PHP messages |
| Connection suite, now 79 checks: all 15 Configure screens show the steps with HTTPS links; the redirect page passes on only `state`, `code`, `auth_code` and `error` | Pass |
| Update 1.0.2 → 1.1.2 on MySQL and PostgreSQL: data kept, same schema as a fresh install; uninstall leaves nothing | Pass |
| Unit tests (257), PHPCS, PHPStan against Joomla 5 and 6 | Pass |

Not repeated for this version: MariaDB, PHP 8.4 and PHP 8.5. **Real accounts: not tested**, so no app has been created at a platform by following the steps.

## 1.1.3 – permissions named and explained (2026-12-26)

Only the setup instructions changed; the requested permissions and the calls to the platforms are the same as in 1.1.2.

- **Unit tests:** 272 pass. A new one compares, for every platform, the explained permissions with the ones requested at sign-in. (TikTok Ads has no permissions at sign-in: they are chosen in the app.)
- **PHPCS, and PHPStan for Joomla 5 and 6:** clean.
- **Browser suites:** all 8 on Joomla 6.2 with MySQL and PostgreSQL, and on Joomla 5.4 with PHP 8.1. `provider-connect` now also checks that every Configure screen shows the permission table.
- **Wording:** permission names and purposes come from the platforms' official permission pages. Pages behind a developer login could not be seen.
- **Not repeated:** MariaDB, PHP 8.4 and 8.5. **Never tested:** real accounts.

## 1.1.4 – Facebook Pages of a business portfolio (2026-12-26)

The first problems found with a real Facebook account. Two were reported by a user:

1. **“The domain of this URL isn't included in the app's domains.”** Solved in the Meta app settings. The setup steps now include App Domains and the exact-match rule. Which setting solved it was not recorded.
2. **“Access was granted, but Facebook Pages returned no accounts you can manage.”** Since Graph API v17.0, `GET /me/accounts` leaves out Pages linked to a business portfolio unless `business_management` is granted ([changelog](https://developers.facebook.com/docs/graph-api/changelog/version17.0)). The extension did not request it. Fixture tests could not show this, because the fixture always returned Pages.

- **Unit tests:** 277 pass, with new ones for the requested permission, for asking again after a refusal, for each explanation of an empty result, and for language keys defined twice.
- **PHPCS, and PHPStan for Joomla 5 and 6:** clean.
- **Browser suites:** all 8 on Joomla 6.2 (MySQL, PostgreSQL) and Joomla 5.4 (PHP 8.1).
- **Not confirmed yet:** that the user's Page is offered with 1.1.4. No figures were compared, so the integrations stay *Experimental*.
- **Not repeated:** MariaDB, PHP 8.4 and 8.5.

## 1.1.5 – Joomla look, light and dark (2026-12-26)

- **What was measured:** every screen in light and dark mode at 1400 px, and in light mode at 1200, 1100 and 390 px, filled with test data. Text contrast against WCAG AA, and page width against window width.
- **Found and fixed:** outline buttons (1.36:1 in dark mode), *Organic*, *Queued* and *info* badges (1.57:1), small texts on the Overview (3.91:1), a missing icon on *Diagnostics*, and pages stretched by wide tables or the page title.
- **After the fix:** `tests/e2e/theme.cjs` passes 65 of 65 checks on Joomla 6.2 (PHP 8.3, MySQL) and on Joomla 5.4 (PHP 8.2, MariaDB 11.4). The Configure, Edit Account, New Report, Options and print screens have no contrast findings in either mode on Joomla 6.2.
- **Actions menu:** *Enable*, *Disable* and *Disconnect* clicked in the browser on Joomla 6.2, including the confirmation.
- **Unit tests:** 363 pass, also against Joomla 5. New: every icon must exist in Joomla. **PHPCS, and PHPStan for Joomla 5 and 6:** clean.
- **Browser suites:** all 8 on Joomla 6.2 (MySQL, PostgreSQL) and Joomla 5.4 (PHP 8.1).
- **Not repeated:** the other suites on MariaDB, PHP 8.4 and 8.5.
- **Menu:** *Logs*, *Diagnostics* and the *Diagnostics* button on Platform Integrations opened on Joomla 6.2 and 5.4 after an update.

## 1.1.6 – manual synchronisation (2026-12-26)

- **Reported by a user:** "I can't run a manual sync", and the *Sync Now* button could not be found. The exact cause on that site is not known.
- **Reproduced on a test site:** with a job waiting for a retry, and with a job that was cut off, *Sync Now* ran 0 jobs and showed a green message.
- **Found in the code:** the time limit was only checked between accounts, although Facebook needs two requests per post (up to 500 posts), so a server could cut the first run off.
- **New browser tests** (`tests/e2e/sync-flow.cjs`): a waiting job, PHP stopped in the middle, a killed process, a program error containing a secret, a platform slower than the time limit, a disabled account, and *Sync All Accounts Now* with a filled and an empty list.
- **Button visibility:** *Sync Now* is visible for an administrator at 800 px and wider. At 575 px and narrower Joomla puts the toolbar behind the gear icon.
- **Unit tests:** 363 pass. **PHPCS, and PHPStan for Joomla 5 and 6:** clean.
- **Browser suites:** all 8 on Joomla 6.2 (MySQL, PostgreSQL) and Joomla 5.4 (PHP 8.1).
- **Not repeated:** MariaDB, PHP 8.4 and 8.5. **Not tested:** the synchronisation of a real account.

## 1.1.7 – full audit (2026-12-26)

Two independent reviews by separate AI reviewers that did not write the code, one for security and one for correctness and packaging, plus a comparison of every screen with Joomla's own Home Dashboard, System Dashboard and list screens.

**Security review:** no critical or high finding. One medium and five low findings, none usable without a backend login:

| Finding | Result |
|---|---|
| Logs, Diagnostics, Validate and the report form opened without their permission through another controller's `display` task | Fixed, test added |
| Accounts not chosen yet could be validated or opened by another administrator | Fixed, test added |
| A sign-in that offered no account left its token stored | Fixed, test added |
| The client secret stayed in the session after a failed save | Fixed, test added |
| *Sync Now* created jobs for invented IDs | Fixed, test added |
| Meta access tokens are sent in the request address | Not changed: this is how Meta documents it. The address is now hidden from stack traces |

Each new test in `tests/e2e/connect-security.cjs` fails on 1.1.6 and passes on 1.1.7.

**Code review:** packaging, SQL on both databases and language files were found sound. Fixed: the items in the changelog. The fixes for the endless stepped backfill, the stale-job takeover, the token refresh race and the "Error" status have no test of their own; they are covered only by the existing synchronisation suite.

**Known and not fixed in this version:**
- YouTube may report an exhausted quota as HTTP 403, which would be treated as a missing permission for that run. Not confirmed against the live API.
- Two scheduled runs at the same moment can queue two jobs for one account.
- Only the first five pages of posts of an account are ever read.
- Changing an account's time zone also moves the day boundaries of platforms that report in UTC.
- Accounts and reports that were left open by another user have no check-in button in the list (use *Global Check-in*).
- Search is case-sensitive on PostgreSQL. *Top posts* cuts its period in UTC. The follower chart jumps when a second account starts reporting.
- Database columns that are no longer used are still present.
- Suggested hardening not done: PKCE for Google, key rotation for stored tokens, revoking tokens on uninstall.

**Checks:** 378 unit tests (Joomla 5 and 6 source), PHPCS, PHPStan for Joomla 5 and 6: clean. `tests/e2e/theme.cjs`: 65 of 65 on Joomla 6.2 (MySQL) and Joomla 5.4 (PHP 8.2, MariaDB 11.4), light and dark. Browser suites: all 8 on Joomla 6.2 (MySQL, PostgreSQL) and Joomla 5.4 (PHP 8.1).

**Not repeated:** the browser suites on MariaDB, PHP 8.4 and 8.5. **Not tested:** figures of a real account; the setup steps were not followed with real platform accounts.

## 1.1.8 – open findings of the audit (2026-12-26)

- **Fixed and tested in the browser** (`tests/e2e/sync-flow.cjs`, 29 checks): older posts read over several runs, the account time zone on a UTC platform, one job per account, case-insensitive search with a literal `%`, and check-in from the list. These new checks were not run against 1.1.7, so that they fail there is not shown.
- **Fixed, unit test only:** Google's quota errors (HTTP 403 with `quotaExceeded` or `rateLimitExceeded`, as listed on developers.google.com/youtube/v3/docs/errors). The position of the reason in the response body is not documented there, so it is looked for anywhere in the body. Not seen from the live API.
- **Fixed, no test of its own:** the "last day read" for quiet accounts, the period of *Top posts*, the start of the follower lines, the count of updated accounts, the Logs filter, the sort options, the Diagnostics warning.
- **Checks:** 380 unit tests, PHPCS, PHPStan for Joomla 5 and 6: clean. Browser suites: all 8 on Joomla 6.2 (MySQL, PostgreSQL) and Joomla 5.4 (PHP 8.1).

**Still open, on purpose:**
- Database columns that are no longer used stay. Removing them changes the schema of every installed site for no visible gain.
- PKCE for Google: Google's guide for web server applications does not mention it, so it is not sent.
- Tokens are not revoked at the platforms when the extension is uninstalled, and stored tokens have no key rotation.
- Without JavaScript, changing the dates while a preset period is selected has no effect.
- Posts and campaigns without a date sort first on PostgreSQL and last on MySQL.

**Not repeated:** the browser suites on MariaDB, PHP 8.4 and 8.5, and the look test. **Not tested:** figures of a real account.

## 1.1.9 – Facebook Pages confirmed with a real account (2026-12-26)

- **What happened:** a site owner connected a real Facebook Page with version 1.1.5, synchronised it with 1.1.6 ("synchronised") and, after 1.1.8 was released, reported that the figures match Meta Business Suite. Which version was installed at that moment is not known.
- **What is not known:** which figures and which days were compared, and whether **Diagnostics → Validate Integration** was run. No report was received. The open points in `docs/providers/facebook.md` (Page token expiry, day boundaries, deprecated metrics) are therefore not settled one by one.
- **Result:** the *Experimental* label is removed from Facebook Pages only. Instagram, Threads and Meta Ads use the same Meta app but were not part of this run and keep the label.
- **Checks for this version:** unit tests, PHPCS, PHPStan for Joomla 5 and 6, and the connect and smoke suites on Joomla 6.2 (MySQL, PostgreSQL) and Joomla 5.4. The other suites were not repeated: only the label changed.

## 1.1.10 – immediate audit findings (2026-12-30)

- **Joomla 5.3 reproduced first:** on a fresh Joomla 5.3.4 site (PHP 8.1, MySQL) with 1.1.9, five list screens and Joomla's *Scheduled Tasks* screens returned HTTP 500. Earlier reports counted 5.3 as tested although only the installation had been; the test site meant for 5.3 held 5.4.12.
- **After the fix:** all 8 browser suites pass on Joomla 5.3.4, for the first time, and on Joomla 5.4.12 (PHP 8.1), 6.2.2 with MySQL and 6.2.2 with PostgreSQL. No PHP messages in the server logs. The new campaign check first failed because of its own test data; the ads suite was repeated on all four sites with the final package.
- **New automated check** (`build/ci-site.sh`): installs the package on a fresh site, checks that the site has the Joomla version it should, and opens every screen. It fails with 1.1.9 on Joomla 5.3.4 and passes with 1.1.10 on 5.3.4, 5.4.12 and 6.2.2.
- **Advertising figures:** unit tests for what Pinterest Ads and Google Ads leave out, and a browser test that an outdated "last 90 days" total is shown as a dash. No real ad account was used.
- **X field names:** compared with X's API description 2.175 (`https://api.x.com/2/openapi.json`). Not confirmed with a real account.
- **Checks:** 381 unit tests; PHPCS; PHPStan against Joomla 6.2.2, 5.4.12 and 5.3.4. The same run on GitHub for every push.
- **Not repeated:** the full browser suites on MariaDB, PHP 8.4 and 8.5 (the new check opens all screens on PHP 8.4), and the look test.

## 1.1.11 – short-term audit findings (2026-12-31)

- **Browser suites:** all 8 on Joomla 5.3.4 and 5.4.12 (PHP 8.1, MySQL), 6.2.2 with MySQL and 6.2.2 with PostgreSQL. No PHP messages in the server logs. One new check failed on all four sites: after a reload of the Configure form, the client secret was still in the session, because Joomla ends that request before our clean-up ran. After the fix, the security, sign-in and screen suites were repeated on all four sites and pass; the other five ran before that one-method change.
- **Look test:** 65 checks, light and dark, on Joomla 6.2.2.
- **Install, update, uninstall** (`build/ci-site.sh`, now automated): on Joomla 5.3.4, 5.4.12 and 6.2.2 with MySQL. An update from 1.1.10 ends with the same tables as a new installation, and uninstalling leaves nothing. The check first found the empty folder `plugins/smanlaytics`, which Joomla leaves behind.
- **Database, one year of data** (50 accounts, 5,000 posts, 1.8 million post figures, 273,750 daily figures; MySQL 8.0, one run each, while other tests were running):

| Operation | 1.1.10 | 1.1.11 |
|---|---|---|
| Delete 180,000 old post figures | 51 s, 24 MB | 9 s, 1 MB |
| Top posts | 0.17 s | 0.05 s |
| Campaign list | 0.07 s | 0.01 s |
| Daily figures of one account for a year | 0.02 s | 0.02 s |

  The first version of the new campaign query took 2 s and was rewritten because of this measurement. The same operations on PostgreSQL 16: at most 0.6 s.
- **Unit tests:** 411, among them the synchronisation, storage, token and analytics services on an in-memory SQLite database. Row locks (`SELECT … FOR UPDATE`) don't exist there; a disconnect at the very moment of a write was not tested on MySQL or PostgreSQL.
- **Dependencies:** Chart.js 4.6.3 is identical to the published package; no known advisories.
- **Checks:** PHPCS; PHPStan against Joomla 6.2.2, 5.4.12 and 5.3.4.
- **Not repeated:** the full browser suites on MariaDB, PHP 8.4 and 8.5. **Not tested:** the changed error and rate-limit handling against the live platforms.

## 1.1.12 – remaining audit findings (2026-12-31)

- **Browser suites:** all 8 on twelve combinations: Joomla 5.3.4 and 5.4.12 (PHP 8.1, MySQL 8.0), Joomla 5.4 (PHP 8.2, MariaDB 11.4), and Joomla 6.2.2 on PHP 8.3 (MySQL, PostgreSQL 16, MariaDB 10.11), PHP 8.4 and PHP 8.5 (each with MySQL, PostgreSQL and MariaDB 11.4). No PHP messages in the server logs. Two of the 96 suites failed at first and were repeated successfully:
  - The connect suite on the MariaDB 11.4 site with Joomla 5.4 found sample accounts left by an earlier test. It passes on the empty database.
  - The new check of the busy button stopped once on PostgreSQL, because the browser tool cannot always read a page while its navigation is held back. The check was rewritten; the button showed its busy state in 126 of 126 clicks.
- **New checks:** changing the key to a key file and back with *Encrypt Again*, and the busy state of the synchronisation button.
- **Look test:** 65 checks, light and dark, on Joomla 6.2.2.
- **Install, update, uninstall** (GitHub): Joomla 5.3 and 6 with MySQL 8.0, Joomla 5.4 with MariaDB 10.11, Joomla 6 on PHP 8.5 with MariaDB 11.4. An update from 1.1.11 ends with the same tables and collations as a new installation, and uninstalling also clears *Events To Log*.
- **Unit tests:** 418, on PHP 8.1 to 8.5. **Checks:** PHPCS; PHPStan level 6 against Joomla 6.2.2, 5.4.12 and 5.3.4.
- **Not tested:** the integrations against live accounts. The busy state of the Validate button and the message for an oversized Excel export were not checked in a browser (the row limit has a unit test).
