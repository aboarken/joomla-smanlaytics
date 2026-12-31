# Adding a platform integration

A platform integration is one Joomla plugin in the group `smanlaytics`. The core component needs no change to collect, store and show its data. This guide builds a plugin for a made-up platform called "Example" with the key `example`. For how to *connect* the existing platforms, see the [integration guide](integration-guide.md).

`tests/fixtures/plg_smanlaytics_stubprovider` is a complete, minimal plugin that the browser tests use. `src/plugins/smanlaytics/threads` is the smallest real one. Copy from either.

## Before you write code

1. **Read the platform's official API documentation** and write down, with links: the OAuth endpoints, the permissions (scopes), how tokens expire and refresh, the request limits, the time zone of daily figures, how many days back figures are available, and what its terms say about storing data. Use official APIs only; no scraping.
2. **Decide what cannot be offered.** A figure the platform does not provide is left out. It is never estimated and never stored as 0.
3. **Start the platform's document** `docs/providers/example.md` with these facts and their sources. Mark every point the documentation leaves open.

## 1. Create the plugin

```
src/plugins/smanlaytics/example/
├── example.xml                                  manifest
├── services/provider.php                        creates the plugin
├── src/Extension/Example.php                    registers the provider
├── src/Provider/ExampleProvider.php             all platform logic
└── language/en-GB/plg_smanlaytics_example.ini   texts (and .sys.ini)
```

- **Manifest:** copy `threads/threads.xml` and replace the names. The namespace is `Smanlaytics\Plugin\Smanlaytics\Example`, and the version must equal the package version.
- **`services/provider.php`** and **`src/Extension/Example.php`:** copy from Threads and rename. The extension class only subscribes to one event:

```php
public static function getSubscribedEvents(): array
{
    return [RegisterProvidersEvent::NAME => 'onRegisterProviders'];
}

public function onRegisterProviders(RegisterProvidersEvent $event): void
{
    $event->addProvider(new ExampleProvider());
}
```

## 2. Sign-in: extend `AbstractOAuth2Provider`

The base class in `admin/src/Provider/` handles the authorization URL, state, PKCE, the code exchange, refresh and revoke. Override only what differs.

| Method | What to return |
|---|---|
| `getKey()` | `'example'`: lower case, the plugin's folder name |
| `getName()` | The name shown to administrators |
| `getAuthorizeEndpoint()`, `getTokenEndpoint()` | The platform's HTTPS endpoints |
| `getRevokeEndpoint()` | Only if the platform can revoke tokens |
| `getAllowedHosts()` | Every API host the provider calls. `ApiClient` refuses any other host, any non-HTTPS address and any redirect |
| `getCapabilities()` | A `Capabilities` object, see below |
| `usesPkce()`, `getScopeSeparator()`, `getTokenEndpointAuthMethod()`, `getExtraAuthorizationParams()`, `parseTokenResponse()` | Only where the platform differs from standard OAuth 2.0 |
| `getIdentity()` | The signed-in platform user (ID and name). Reauthorising with a different user is refused |
| `discoverAccounts()` | The pages, channels or ad accounts the user may analyse, as `AccountDescriptor` objects |
| `validateConnection()` | One cheap API call that proves the token still works (*Test Connection*) |

`Capabilities` (`admin/src/Provider/Dto/Capabilities.php`) declares what the core must know:

- `dataOrigin`: `organic` or `paid`. `scopes`: the permissions to request, and nothing beyond viewing.
- `supportsRefresh`, `supportsRevoke`, `refreshLeadSeconds`, `refreshesWithAccessToken`: how tokens are renewed.
- `experimental`: `true` until the integration has passed a run against the live API with a real account.
- `refetchDays`: recent days the platform still revises. `maxStorageDays`: how long its terms allow figures to be kept. `maxRangeDays`: read daily figures in steps of this many days, if a day needs many requests.
- `staticRedirectUri`: `true` if the platform refuses a redirect URI with a query string.

Rules that keep tokens safe:

- Make every request through `$this->api()`. Never build your own HTTP client, and never put a token in a log or exception message.
- For API failures, throw `Service\Http\ApiException` with its category: `AUTH` leads to "Reauthorisation required", `QUOTA` pauses the platform until its reset time, `TEMPORARY` is retried, `PERMISSION` and `PERMANENT` skip one part of the synchronisation. `ApiClient` already classifies HTTP status codes; map the platform's own error codes where they say more.
- Return an account-specific `TokenSet` in `AccountDescriptor` only when the platform issues one, as Facebook does for Pages.

## 3. Data: implement `AnalyticsProviderInterface`

| Method | What to return |
|---|---|
| `getMetricDefinitions()` | Every metric the provider can deliver, with its kind |
| `getReportingTimezone()` | The time zone in which the platform cuts its days |
| `getDataLatencyDays()` | How many days the platform needs before a day's figures are complete |
| `fetchAccountSnapshot()` | Current values such as followers, as `MetricValue` objects dated today |
| `fetchAccountMetrics()` | Daily figures for a date range |
| `fetchPosts()` | One page of posts, newest first, with a cursor for the next page |
| `fetchPostMetrics()` | Lifetime figures of the given posts |
| `fetchAudience()` | Breakdowns such as country or age, where the platform offers them |

- **Metric keys:** use the common keys (`core.followers`, `core.impressions`, `core.reach`, `core.engagements`, `core.reactions`, `core.comments`, `core.shares`, `core.saves`, `core.video_views`, `core.watch_time_minutes`, `core.clicks`) only where the platform's figure means the same. Everything else gets a platform key such as `example.profile_visits`; it is shown on the Analytics screen and never added to totals.
- **Kind:** `MetricKind::Counter` for figures that add up over days, `MetricKind::Gauge` for a level such as followers. The dashboards add counters and take the latest gauge.
- **Missing values:** leave them out of the result. Do not return 0 for "not reported".
- **`sourceMetric`:** the platform's own name of the figure, so that a value can be traced back.
- **Long periods:** if a history of 90 days needs a request per day, set `maxRangeDays` in `Capabilities`. The first synchronisation is then read in steps of that length and can continue in the next run.
- **Error codes of Meta's APIs:** pass exceptions through `MetaErrors::classify()`.
- **Advertising providers** return figures with the origin `paid`, use `ads.spend`, `ads.conversions` and `ads.conversion_value`, set `currency` and `network` in `AccountDescriptor`, and return campaigns from `fetchPosts()` as items of type `campaign`.

## 4. Setup steps for administrators

Implement `SetupGuideInterface::getSetupSteps()`. Each `SetupStep` has a language key for its text, links to the platform's own pages (HTTPS only), and, for the step in which permissions are chosen, a list of permission => language key of what it is for. A unit test fails if a requested permission is not explained.

Write the steps from the platform's own setup pages, in the order a first-time user meets them: what is needed, where to create the app, which product or use case to choose, which permissions to add and which to leave out, where the redirect URI goes, how to get test access, and which values to copy back.

Optional interfaces:

- `SettingsFormInterface`: extra fields on the Configure screen, if the platform needs more than a client ID and secret.
- `ProviderNoticesInterface` with `CollectsNoticesTrait`: records what the platform left out. Read posts one by one through `readPosts()`, so that one deleted post does not lose the others, and call `leftOut()` where a refused figure is skipped. The notices appear under **Logs**.
- `DiscoveryDiagnosticsInterface`: explains why a sign-in offered no account, for example a missing permission.

## 5. Tell the package about the plugin

| File | Change |
|---|---|
| `src/pkg_smanlaytics.xml` | Add `<file type="plugin" id="example" group="smanlaytics">plg_smanlaytics_example.zip</file>` |
| `src/script.php` | Add `'example'` to the list of plugins that are enabled on install |
| `admin/src/Helper/PlatformCatalog.php` | Add the entry (label, API name, origin, documentation link; `ads` for advertising) and a brand icon in `ICONS`. The icon must be one that Joomla ships; a unit test checks this |
| `admin/src/Helper/Presentation.php` | Give an organic platform a chart colour slot in `PLATFORM_SLOTS`, if one is free |
| `tests/phpstan-bootstrap.php` | Add the namespace |

`build/build.php` packs every folder under `src/plugins/` by itself.

## 6. Tests

1. **Fixtures:** save responses in the platform's documented format under `tests/fixtures/example/`. They are constructed examples, not real data; say so in the test.
2. **Unit test** `tests/Unit/ExampleProviderTest.php`: the authorization URL and scopes, token parsing, account discovery, each metric mapping, missing values, pagination, and each error category. Copy the structure of `ThreadsProviderTest.php`.
3. **Connect test:** add the platform to the list in `tests/e2e/provider-connect.cjs`, which checks the sign-in address and parameters in a real browser.
4. **Live probe:** add the provider's calls to `tests/live/api-probe.php`. It sends each call to the real API with invalid credentials and checks that every address exists and that an invalid token is reported as such.
5. Run everything in the [developer guide](developer-guide.md): unit tests, PHPCS, PHPStan for Joomla 5 and 6, and the browser suites.

## 7. Documents

1. Finish `docs/providers/example.md`: status, requirements, metrics table, limits, what is not collected, open points, sources.
2. Run `JOOMLA_ROOT=… php build/setup-docs.php`. It writes the setup steps into the provider document and into the [integration guide](integration-guide.md).
3. Add `docs/validation/example-live.md`: what to compare with the platform's own statistics in a run with a real account.
4. Add the platform to the README table and the changelog.

## 8. Before the *Experimental* label comes off

An integration is complete only after a run against the real API with a real account: connect, **Diagnostics → Validate Integration**, compare the figures with the platform's own statistics, and record the result in `docs/testing-report.md`. Then set `experimental` to `false` in `getCapabilities()`.
