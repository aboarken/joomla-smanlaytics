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
