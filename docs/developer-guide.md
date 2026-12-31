# Developer Guide

## Repository layout

```
src/
├── pkg_smanlaytics.xml          package manifest (lists child extensions)
├── script.php                   package installer script (PHP/Joomla minimums, downgrade guard)
├── language/en-GB/              package language file
└── com_smanlaytics/             the component
    ├── smanlaytics.xml          component manifest
    ├── script.php               component installer script
    ├── admin/                   installed to administrator/components/com_smanlaytics
    │   ├── access.xml           ACL actions
    │   ├── config.xml           Options (and the permissions field)
    │   ├── services/provider.php
    │   ├── forms/               list filter forms
    │   ├── language/en-GB/
    │   ├── sql/                 install, uninstall, updates/{mysql,postgresql}
    │   ├── src/                 namespace Smanlaytics\Component\Smanlaytics\Administrator
    │   └── tmpl/
    └── media/                   installed to media/com_smanlaytics (joomla.asset.json, css, js)
build/build.php                  builds dist/pkg_smanlaytics.zip
tests/e2e/admin-smoke.cjs        browser smoke test of every admin screen
```

Provider plugins live in `src/plugins/smanlaytics/<platform>` and the Task Scheduler plugin in `src/plugins/task/smanlaytics`. Each is listed in `pkg_smanlaytics.xml` and is zipped separately by the build script.

## Conventions

These follow the Joomla manual (https://manual.joomla.org/) and, where the manual is silent, Joomla 6 core code:

- DI service provider with `MVCFactory` and `ComponentDispatcherFactory`. There is no site part.
- Installer scripts return a `ServiceProviderInterface` that registers an `InstallerScriptInterface` implementation. They implement the interface directly, not through Joomla 6's `InstallerScriptTrait` (see "Static analysis" below), and check the minimum PHP and Joomla versions and refuse downgrades themselves.
- The trait's `checkDowngrade()` does not detect downgrades when an extension is installed from a package. Our own check reads the installed version from `#__extensions`.
- Database access always uses `createQuery()`, `quoteName()` and bound parameters.
- Output in templates is escaped with `$this->escape()`.
- Assets are registered in `media/com_smanlaytics/joomla.asset.json` and loaded with the Web Asset Manager.
- Language keys are prefixed `COM_SMANLAYTICS_`. com_config needs `COM_SMANLAYTICS_CONFIGURATION` for the Options title.
- `DATETIME` columns are UTC and `NULL` when empty.

## Writing a provider plugin

A step-by-step walkthrough is in [adding-a-platform.md](adding-a-platform.md). In short:

A platform integration is a plugin in the `smanlaytics` group. It registers a `ProviderInterface` implementation:

```php
public static function getSubscribedEvents(): array
{
    return [RegisterProvidersEvent::NAME => 'onRegisterProviders'];
}

public function onRegisterProviders(RegisterProvidersEvent $event): void
{
    $event->addProvider(new MyPlatformProvider());
}
```

- Extend `Provider\AbstractOAuth2Provider` for standard OAuth 2.0 platforms and override only what differs: endpoints, scopes, client authentication method, extra authorization parameters, and token parsing.
- `getAllowedHosts()` must list every API host the provider calls. The `ApiClient` refuses any other host, any non-HTTPS URL and any redirect.
- Throw `Service\Http\ApiException`, using its categories, for API failures. The `ApiClient` already classifies HTTP errors.
- Return an account-specific `TokenSet` in `AccountDescriptor` when the platform issues one, for example a Facebook Page token.
- **Advertising providers:** return figures with the origin `paid`, use `ads.spend`, `ads.conversions` and `ads.conversion_value` for the common ad metrics, set `currency` and `network` (the social platform the ads run on) in `AccountDescriptor`, and return campaigns from `fetchPosts()` as items of type `campaign`. If campaign totals cover only recent days, set the account parameter `campaign_days`. Give the entry in `PlatformCatalog` an `ads` key.
- **Extra settings:** implement `SettingsFormInterface` when the platform needs more than a client ID and secret (example: TikTok Ads).
- **Setup steps:** implement `SetupGuideInterface` to show numbered steps with links on the Configure screen. The texts are language strings of the plugin `plg_smanlaytics_<provider key>`. After changing them, run `JOOMLA_ROOT=… php build/setup-docs.php` to update `docs/providers/`.
- **Redirect URI without parameters:** set `staticRedirectUri` in `Capabilities` when the platform refuses a query string. The static page `media/com_smanlaytics/oauth/callback.html` then passes the answer on to the normal callback.
- **Reading responses:** use `ResponseData::rows()`, `time()` and `unixTime()`, which leave out rows without an ID and unreadable dates instead of failing. Call `cutOff()` (`CollectsNoticesTrait`) when a list is longer than you read, so that *Logs* says so.
- **End of an API version:** set `apiSupportedUntil` in `Capabilities` if the platform names a date; Diagnostics warns 60 days before.
- **Secrets in error messages:** parameters that hold secrets carry `#[\SensitiveParameter]`. It hides them from stack traces from PHP 8.2 on and has no effect on PHP 8.1; the log sanitizer works on every version.
- **Limits on data:** `Capabilities::$refetchDays` for figures the platform revises later, `$maxStorageDays` where its terms limit how long data may be kept.
- `tests/fixtures/plg_smanlaytics_stubprovider` is a complete minimal example.

## Services

`services/provider.php` registers the component's services; `SmanlayticsComponent` exposes them through typed getters (`getAccountService()`, `getProviderRegistry()`, `getTokenVault()`, …). MVC classes reach the component with `Helper\ComponentTrait::smanlaytics()`.

Synchronisation (`Service/Sync`):

- `SyncService` queues jobs (`queueDue()`, `queueAccounts()`), runs them within a time budget (`runQueue()`), refreshes expiring tokens and applies retention (`purge()`). Jobs are claimed with a conditional `UPDATE … WHERE status = 'queued'`, so two scheduler runs never run the same job; a job left `running` for 30 minutes is queued again.
- `MetricStore` writes daily metrics, posts, post captures and audience rows. Rows are replaced by key (delete + insert in a transaction), which behaves the same on MySQL and PostgreSQL.
- `RateLimitStore` records when a platform asked to slow down; jobs for that platform wait until then.
- Error handling by `ApiException` category: `quota` pauses the platform, `temporary` retries with back-off, `auth` marks the connection's accounts "Reauthorisation required" (`AccountService::reportApiFailure()`), `permission` and `permanent` fail only the current step.

Analytics (`Service/Analytics`, `Service/Export`, `Helper`):

- `AnalyticsService` reads stored data for an `AnalyticsFilter` (dates, platforms, accounts, paid or not). It combines values by kind (counter: sum; gauge: latest, with growth; unique: daily average; ratio: never combined) and only totals `core.*` metrics, reporting how many accounts contributed. Results are cached through Joomla's cache (group `com_smanlaytics`, lifetime from *Dashboard Cache*), stored as JSON strings only; `flush()` clears the group and is called after a synchronisation that processed jobs and after a disconnect.
- `DateRangePresets` resolves the period presets in the administrator's time zone; `Helper\FilterState` reads the shared filter from the request and session.
- `ReportBuilder` turns a report type and filter into titled tables; the print view, CSV and Excel all use the same tables. `CsvWriter` (BOM, RFC 4180, formula neutralisation) and `XlsxWriter` (inline strings only, so no formulas; built with `Joomla\Archive\Zip`) write the files. `ExportController` checks the form token and the *Export Reports* permission.
- `Helper\ChartBuilder` produces the display data for `layouts/chart.php` (chart definition plus the same numbers as a table); `layouts/filters.php` is the shared filter bar. `media/js/charts.js` only draws what the page passes in `Joomla.getOptions('com_smanlaytics.charts')`.
- Chart colours are CSS custom properties in `media/css/admin.css`, one fixed slot per platform (`Helper\Presentation::PLATFORM_SLOTS`). The light and dark steps were checked with a palette validator (lightness band, chroma, colour-vision-deficiency separation of adjacent slots, contrast) against white and Atum's dark surfaces #212529 and #0f151d: all checks pass in dark mode; in light mode four slots are below 3:1 contrast against white, which is why every chart has a legend (two or more series) and a table view.
- A plugin in `pkg_smanlaytics.xml` is identified by its element in the `id` attribute (`<file type="plugin" id="youtube" group="smanlaytics">`); Joomla uses it to find the plugin when the package is uninstalled.
- Inside a subquery that is embedded as text, use inlined integer lists instead of `whereIn()`/`bind()`: bound values of a subquery object are lost when it is cast to a string.

`AccountService` creates the OAuth state manager lazily, because scheduled tasks can run from the CLI, which has no session.

## Versioning and schema updates

The package, component and every plugin manifest carry the same version, and `build/build.php` refuses to build if they differ. For a schema change, add `admin/sql/updates/mysql/<version>.sql` **and** `admin/sql/updates/postgresql/<version>.sql`, bump all manifest versions, and update the install SQL files to match.

## Build

```bash
php build/build.php
```

## Automated checks

`.github/workflows/tests.yml` runs on every push and pull request, and before every release. A release is not published unless all of it passes:

| Job | What it does |
|---|---|
| Unit tests | Syntax check and PHPUnit on PHP 8.1 (Joomla 5.3), 8.2 (Joomla 5.4), 8.3, 8.4 and 8.5 (Joomla 6) |
| Code style and static analysis | PHPCS, and PHPStan against Joomla 6.2, 5.4 and 5.3 |
| Install and open every screen | Installs the built package on fresh Joomla 5.3, 5.4 and 6 sites and opens every screen, including Joomla's Scheduled Tasks |

- **Bundled code:** `build/check-dependencies.sh` compares Chart.js with the published package and checks for security advisories (see [third-party code](third-party.md)).
- **Installation:** `build/ci-site.sh` also uninstalls the package, checks that nothing is left, and checks that an update from a published version (`UPGRADE_FROM`) ends with the same tables as a new installation.

**Unit tests with a database:** `tests/Support/TestDatabase.php` builds the component's tables in memory (SQLite) from the MySQL install script. `FakeTransport` fails on a request the test did not expect.

**Meta's access tokens in the address:** Meta documents the token of Graph API and Threads calls only as the `access_token` parameter, so these providers send it that way, over HTTPS only. The log sanitizer removes it. Don't move it to a header unless Meta documents that.

The same steps run locally. `build/ci-tools.sh` downloads the tools and Joomla sources, pinned by version and checksum; `build/ci-site.sh` needs Docker and Playwright (`npm install`):

```bash
build/ci-tools.sh .ci phpunit12 phpstan phpcs joomla53 joomla5 joomla6
```

```bash
php build/build.php && build/ci-site.sh joomla:5.3-php8.1-apache 5.3
```

The other browser suites (sign-in, synchronisation, security, analytics, ads, validation) need the test platform and are still run by hand before a release.

## Live API probe

`tests/live/api-probe.php` sends every request of each integration to the real platform API with invalid credentials. It shows that the endpoints exist, that the sign-in requests have the form the platform expects, and how platform errors are classified, without needing any account:

```bash
JOOMLA_ROOT=/path/to/joomla php tests/live/api-probe.php [youtube facebook …] [--ca=/path/to/ca-bundle.pem]
```

It prints a Markdown table (one row per call). Run it after changing an integration, and keep the output in `docs/live-probe/`.

## Releasing

`.github/workflows/release.yml` builds the package and publishes the GitHub release:

1. Set the version in every manifest (package, component, plugins) and `media/joomla.asset.json`, and add the schema update files `sql/updates/{mysql,postgresql}/<version>.sql`.
2. Write the release notes to `docs/releases/<version>.md` and update `CHANGELOG.md`.
3. Merge to `main`, then run **Actions → Release → Run workflow** on `main` (or push a tag `v<version>`).

The workflow runs `tests.yml` first and stops if a check fails. It releases only commits that are on `main`. It reads the version from `src/pkg_smanlaytics.xml`. It refuses to run if the release notes are missing or the tag doesn't match the version. The release is titled `pkg_smanlaytics-<version>` and gets `pkg_smanlaytics-<version>.zip`, its SHA-256 checksum, `update.xml` and `changelog.xml`. If a release for the version already exists, the workflow only sets its title to `pkg_smanlaytics-<version>` and leaves its files and notes as they are. To rename an older release, run the workflow with the **version** field set (for example `1.0.0`); that run only sets the title of release `v<version>` and builds nothing. Versions with a suffix such as `1.1.0-rc1` are published as pre-releases.

### Update server

`<updateservers>` in `src/pkg_smanlaytics.xml` points to `releases/latest/download/update.xml`. GitHub redirects that address to the file of the latest full release, so publishing a release offers it to all sites; pre-releases are not offered. The workflow writes the file with `build/update-xml.php`, which takes the version and checksums from the built package. `changelog.xml` is made from `CHANGELOG.md` by `build/changelog-xml.php` and shown by Joomla next to the version. **Never remove `update.xml` or `changelog.xml` from the latest release**, and keep the Joomla and PHP limits in `build/update-xml.php` equal to those in the installer scripts.

To test an update, build a package whose update address points to your own HTTPS server, install it, and offer the next version there.

## Static analysis

The tools are declared in `composer.json` (`composer install`). PHPStan needs a Joomla 6 source tree:

```bash
vendor/bin/phpcs
```

```bash
JOOMLA_ROOT=/path/to/joomla6 vendor/bin/phpstan analyse --memory-limit=1G
```

The package supports Joomla 5.3+ and Joomla 6, so check against both. `phpstan-joomla5.neon.dist` analyses against a Joomla 5 tree with PHP 8.1 rules:

```bash
JOOMLA_ROOT=/path/to/joomla5 vendor/bin/phpstan analyse -c phpstan-joomla5.neon.dist --memory-limit=1G
```

Level 6 is used on purpose: level 7 gives about 570 messages, nearly all from the wide types of Joomla's own API (`quoteName()` returns `array|string`, database rows are plain `object`).

Current status: PHPCS (PSR-12) reports no issues; PHPStan level 6 reports no errors against Joomla 6.2.2 and against Joomla 5.4.12 and 5.3.4 with PHP 8.1 rules.

Rules for keeping Joomla 5 compatibility:
- Don't use Joomla 6-only APIs. `InstallerScriptTrait` is one: the installer scripts implement `InstallerScriptInterface` directly, with their own minimum-version and downgrade checks.
- Don't use PHP functions or syntax newer than PHP 8.1 (the syntax check and the PHP 8.1 unit test run catch it).
- Don't use Joomla 5.4 APIs without a guard. `BaseModel::setUseExceptions()` and `Container::lazy()` are two; until 1.1.10 they broke the list screens and Joomla's Scheduled Tasks on 5.3. The static analysis against 5.3.4 and the site check find such calls.
- `Form::addControlField()` is why the minimum is Joomla 5.3; the empty-state layout of Joomla 5 ignores `controlFields` and writes the same hidden fields itself.

## Unit tests

PHPUnit 12, run against a Joomla 6 source tree:

```bash
JOOMLA_ROOT=/path/to/joomla6 vendor/bin/phpunit
```

## OAuth end-to-end test

`tests/e2e/oauth-flow.cjs` runs the full connect, refresh, reauthorise and disconnect cycle, including the security checks, against a stub OAuth server. Set-up, with the Docker test sites below:

1. Build the test-only stub provider plugin: `php tests/fixtures/build-fixtures.php`. It writes `dist/fixtures/plg_smanlaytics_stubprovider.zip`. Install that file on the test site and enable it.
2. Serve `tests/fixtures/oauth-stub` over HTTPS as `oauthstub.test`, for example in an Apache + PHP container on the same Docker network with network alias `oauthstub.test`.
3. Make the Joomla container trust the stub's certificate by adding its CA to the container's system store (`update-ca-certificates`). Joomla's HTTP client uses the system CA bundle.
4. Run the test:

```bash
DB_EXEC="docker exec jdb mysql -N -ujoomla -pjoomla joomla -e" DB_PREFIX=joom_ JOOMLA_URL=http://localhost:8080 JOOMLA_PASS='…' MANAGER_PASS='…' STUB_ADDR=127.0.0.1:8443 node tests/e2e/oauth-flow.cjs
```

`MANAGER_PASS` is the password of a user `manager1` in the Manager group. Never install the stub provider plugin on a real site.

## Synchronisation end-to-end test

`tests/e2e/sync-flow.cjs` connects a stub account and checks Sync Now, back-fill and incremental runs, missing values, posts and audience, rate-limit, temporary, permission and authorization failures, the scheduled tasks run from the CLI, the clean-up task and disconnect. The stub serves analytics computed from the date (fixture values) and can be told to fail one call: `control.php?op=fail&api=daily&status=429&retry_after=600`. Set-up as for the OAuth test, plus `CONTAINER` (the Joomla container name):

```bash
DB_EXEC="docker exec jdb mysql -N -ujoomla -pjoomla joomla -e" CONTAINER=j6 JOOMLA_URL=http://localhost:8080 JOOMLA_PASS='…' STUB_ADDR=127.0.0.1:8443 node tests/e2e/sync-flow.cjs
```

## Analytics end-to-end test

`tests/e2e/analytics-flow.cjs` connects two stub accounts, synchronises them, and checks the Overview totals, account counts, growth and engagement rate against the fixture formula, the chart definitions (gaps, carried-forward followers, colours), table views, filters and custom dates, the Analytics and Content Performance screens, CSV and Excel downloads (opened with openpyxl), the token check, formula neutralisation, saved reports and the print view, audience breakdowns, cache invalidation and dark mode. Same environment as the synchronisation test; `SHOTS=<dir>` saves screenshots, `KEEP=1` leaves the data in place.

## Security regression test

`tests/e2e/connect-security.cjs` covers the findings of the Phase 7 security review: account selections bound to the session that signed in, pending accounts, accounts of other authorizations not taken over, edit-layout bypass and non-routable helpers. Same environment as the OAuth test.

## Validation tool test

`tests/e2e/validate-flow.cjs` runs Validate Integration against the stub platform: a full green run with the expected values, the forced refresh made at the platform, no token or secret in the page or report, a refused call failing only its step, and a rejected refresh stopping the run. `Service/Validation/AccountValidator` uses `AccountService::getAccountContext($id, true)` to force the refresh.

## Browser smoke test

The test needs Node.js and Playwright, and a Joomla 6 site with the package installed:

```bash
JOOMLA_URL=http://localhost:8080 JOOMLA_USER=admin JOOMLA_PASS='…' node tests/e2e/admin-smoke.cjs
```

It opens every component screen and Options. It fails on a non-200 response, a redirect, a missing component page title, a PHP warning/notice/deprecation in the output, an untranslated `COM_SMANLAYTICS_` key, an error message, or a browser console error. On a fresh Joomla 6 site, disable the *System - Guided Tours* plugin first: its welcome tour redirects the first admin page view.

## Look of the screens

`tests/e2e/theme.cjs` opens every screen in light and dark mode and at four widths. It fails on text with too little contrast (WCAG AA: 4.5:1, large text 3:1) and on a page wider than the window. It needs the same variables as the smoke test. Run it on a site with data, because badges, tables and charts are only checked when they are shown. An optional argument is a folder for screenshots. `tests/Unit/AdminStyleTest.php` checks that every icon exists in Joomla.

Use Joomla's own classes: filled buttons (`btn btn-primary`, `btn btn-secondary`), `badge bg-info` without `text-dark`, `card-header` for headings, `fieldset.options-form` in forms. Atum's CSS variables have no `--bs-` prefix.

## Local Joomla test sites (Docker)

```bash
docker network create jnet
docker run -d --name jdb --network jnet -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=joomla -e MYSQL_USER=joomla -e MYSQL_PASSWORD=joomla mysql:8.0
docker run -d --name j6 --network jnet -p 8080:80 -e JOOMLA_DB_HOST=jdb -e JOOMLA_DB_USER=joomla -e JOOMLA_DB_PASSWORD=joomla -e JOOMLA_DB_NAME=joomla -e JOOMLA_SITE_NAME=Test -e JOOMLA_ADMIN_USER=Admin -e JOOMLA_ADMIN_USERNAME=admin -e JOOMLA_ADMIN_PASSWORD='choose-a-password' -e JOOMLA_ADMIN_EMAIL=admin@example.test joomla:6-php8.3-apache
```

```bash
docker cp dist/pkg_smanlaytics.zip j6:/tmp/pkg.zip
docker exec -u www-data j6 php cli/joomla.php extension:install --path=/tmp/pkg.zip
```

For PostgreSQL, use a `postgres:16` container and add `-e JOOMLA_DB_TYPE=pgsql` to the Joomla container.
