# Third-party code

The package contains one third-party file. Everything else it uses comes with Joomla.

| File | `media/js/vendor/chart.umd.min.js` |
|---|---|
| Project | [Chart.js](https://www.chartjs.org) 4.6.3, MIT licence (`media/js/vendor/chart.js.LICENSE.md`) |
| Source | `dist/chart.umd.min.js` of <https://registry.npmjs.org/chart.js/-/chart.js-4.6.3.tgz>, unchanged |
| SHA-256 | `aa7281a46b2bee72d57d87f710ff7d4e085b6c44681b0eb79556dd2513c96ea8` |

`build/check-dependencies.sh` downloads the published package, compares the file byte by byte and runs `npm audit`. GitHub runs it with every change and before every release.

**Updating Chart.js:** replace the file with the one from the new package, change the version in `package.json`, `media/joomla.asset.json` and this table, and run the script.

## Development tools

They are not part of the package. `build/ci-tools.sh` downloads them in a fixed version and checks their SHA-256.

| Tool | Version | Known advisories (packagist.org, 2026-12-31) |
|---|---|---|
| PHPUnit | 10.5.67 and 12.5.50 | None for these versions |
| PHP_CodeSniffer | 3.13.6 | None for this version; earlier 3.x versions are affected |
| PHPStan | 2.4.0 | None |
| Playwright | 1.63.0 | None (`npm audit`) |
