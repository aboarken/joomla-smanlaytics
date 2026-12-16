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

Provider plugins (`src/plugins/smanlaytics/<platform>`) and the Task Scheduler plugin (`src/plugins/task/smanlaytics`) are added in Phases 3–5. Each is listed in `pkg_smanlaytics.xml` and is zipped separately by the build script.

## Conventions

These follow the Joomla manual (https://manual.joomla.org/) and, where the manual is silent, Joomla 6 core code:

- DI service provider with `MVCFactory` and `ComponentDispatcherFactory`. There is no site part.
- Installer scripts return a `ServiceProviderInterface` that registers an `InstallerScriptInterface` using `InstallerScriptTrait`. The trait declares `$minimumPhp` and `$minimumJoomla` without defaults, so they are set in a constructor (redeclaring them is a fatal error).
- The trait's `checkDowngrade()` does not detect downgrades when an extension is installed from a package. Our scripts override it and read the installed version from `#__extensions`.
- Database access always uses `createQuery()`, `quoteName()` and bound parameters.
- Output in templates is escaped with `$this->escape()`.
- Assets are registered in `media/com_smanlaytics/joomla.asset.json` and loaded with the Web Asset Manager.
- Language keys are prefixed `COM_SMANLAYTICS_`. com_config needs `COM_SMANLAYTICS_CONFIGURATION` for the Options title.
- `DATETIME` columns are UTC and `NULL` when empty.

## Versioning and schema updates

The package, component and every plugin manifest carry the same version, and `build/build.php` refuses to build if they differ. For a schema change, add `admin/sql/updates/mysql/<version>.sql` **and** `admin/sql/updates/postgresql/<version>.sql`, bump all manifest versions, and update the install SQL files to match.

## Build

```bash
php build/build.php
```

## Static analysis

The tools are declared in `composer.json` (`composer install`). PHPStan needs a Joomla 6 source tree:

```bash
vendor/bin/phpcs
```

```bash
JOOMLA_ROOT=/path/to/joomla6 vendor/bin/phpstan analyse --memory-limit=1G
```

Current status: PHPCS (PSR-12) reports no issues and PHPStan level 6 reports no errors against Joomla 6.2.2.

## Browser smoke test

The test needs Node.js and Playwright, and a Joomla 6 site with the package installed:

```bash
JOOMLA_URL=http://localhost:8080 JOOMLA_USER=admin JOOMLA_PASS='…' node tests/e2e/admin-smoke.cjs
```

It opens every component screen and Options. It fails on a non-200 response, a redirect, a missing component page title, a PHP warning/notice/deprecation in the output, an untranslated `COM_SMANLAYTICS_` key, an error message, or a browser console error. On a fresh Joomla 6 site, disable the *System - Guided Tours* plugin first: its welcome tour redirects the first admin page view.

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
