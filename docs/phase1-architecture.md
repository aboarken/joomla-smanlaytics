# com_smanlaytics — Phase 1: Architecture & Feasibility

> **Later change:** Reddit was dropped from the scope in version 1.0.2 at the project owner's decision; the rows about it below are kept as the original plan.

Status: **Approved 2026-12-16** with the recommended defaults for D1–D8. Deliverable name confirmed as `pkg_smanlaytics.zip`.
Target: Joomla 6.x (manual version 6.2 "Current", checked 2026-12-16). PHP 8.3+.

---

## 1. Joomla documentation review

The official manual (https://manual.joomla.org/docs/) is the authoritative source. The table below lists each Joomla-specific decision and the manual page it relies on. Where the manual does not cover a topic, the table says so. For those topics, the plan is to follow the Joomla 6 core source code (the `6.x` branch of `joomla/joomla-cms`) and core extensions that already use the API. Those topics are marked **[core-source]** and will be checked against the code before implementation.

| Topic | What the manual says / how it is used | Reference |
|---|---|---|
| Requirements | Joomla 6: PHP minimum 8.3.0, recommended 8.4. MySQL 8.0.13+, MariaDB 10.6+, PostgreSQL 14+. | https://manual.joomla.org/docs/get-started/technical-requirements/ |
| Component structure | Folder layout matches the install location. `<namespace path="src">` maps `…\Administrator` and `…\Site`. `services/provider.php` registers `MVCFactory` and `ComponentDispatcherFactory` and sets `ComponentInterface`. | https://manual.joomla.org/docs/building-extensions/components/component-development-tutorial/step01-basic-component/ |
| MVC factory | Use the MVC factory for models, views and tables. `Table::getInstance()` from Joomla 4 is replaced. | https://manual.joomla.org/docs/building-extensions/components/mvc/mvc-factory/ |
| Manifest | `<extension type="component" method="upgrade">`, `<administration>`, `<media>`, `<install>/<uninstall>` SQL, `<update><schemas><schemapath>`, `<scriptfile>`. Options go in `config.xml`, not in `<config>`. | https://manual.joomla.org/docs/building-extensions/install-update/installation/manifest/ |
| Installer script | `InstallerScriptInterface` returned through a DI `ServiceProvider`. `InstallerScriptTrait` checks the minimum PHP and Joomla versions. The script runs on every install and update, so it must not overwrite existing settings. | https://manual.joomla.org/docs/building-extensions/install-update/installation/install-process/ , …/step16-config/ |
| Database | `DatabaseInterface` is injected through DI. Use `createQuery()`, `quoteName()`, and named parameters with `bind()`. Never concatenate values into SQL. | https://manual.joomla.org/docs/general-concepts/database/ , https://manual.joomla.org/docs/security/secure-db-queries/ |
| ACL | Rules are stored in `#__assets`. Use `$user->authorise('action', 'com_smanlaytics')` and `ContentHelper::getActions()` for toolbars. A Deny at any level wins. | https://manual.joomla.org/docs/general-concepts/acl/acl-permissions/ |
| `access.xml` / permission rules field | Not documented in the manual. **[core-source]** Will follow the `access.xml` files of core components. | — |
| CSRF | `HTMLHelper::_('form.token')` in forms. `$this->checkToken()` in controllers, `Session::checkToken()` elsewhere. CSRF tokens do not replace permission checks. | https://manual.joomla.org/docs/security/csrf-protection/ |
| Output escaping | `$this->escape()` in views, `htmlspecialchars(…, ENT_QUOTES, 'UTF-8')` elsewhere. | https://manual.joomla.org/docs/security/common-vulnerabilities/ |
| Web Asset Manager | `media/com_smanlaytics/joomla.asset.json`, `$wa->useScript()/useStyle()`. `Document::addScript` is deprecated. `addScriptOptions` and `Text::script` remain supported. | https://manual.joomla.org/docs/general-concepts/web-asset-manager/ |
| Logging | `Log::add($msg, Log::ERROR, 'com_smanlaytics')` and `Log::addLogger([...], …, ['com_smanlaytics'])`. | https://manual.joomla.org/docs/general-concepts/logging/ |
| Routing | `RouterFactory` service provider. Only needed if a site part is added (none is planned). | https://manual.joomla.org/docs/general-concepts/routing/access-component-router-class/ |
| Backward compatibility | Deprecated code is removed in the second major release after deprecation. Avoid anything marked deprecated in 5.x or 6.x. | https://manual.joomla.org/docs/development-strategy/backward-compatibility-policy/ |
| Task Scheduler (task plugins) | **Not documented in the manual.** **[core-source]** Will follow `com_scheduler` and the core `plg_task_*` plugins (e.g. `TaskPluginTrait`, `onTaskOptionsList`, `onExecuteTask`). | — |
| HTTP client | **Not documented in the manual.** **[core-source]** Will use `Joomla\CMS\Http\HttpFactory` as the core uses it. | — |
| Encryption | **Not documented in the manual.** Plan: PHP `sodium` (see §6). Its availability is checked in `preflight`. | — |
| User Actions Log (audit) | Not documented in the manual. **[core-source]** Will follow how `com_actionlogs` is used by core extensions. | — |

Joomla 6 deprecations to avoid: `Factory::getDbo()` (use DI), `Document::addScript/addStyleSheet`, `CMSObject` as a data holder (use typed DTOs), `Table::getInstance()`, and legacy `JText`/`JHtml` aliases.

---

## 2. API feasibility matrix

Legend: ✅ available · ⚠️ partial or conditional · ❌ not available through the official API.
Every row is a **plan-time assessment**. API terms, metric names and access tiers change often. Meta in particular has been replacing "impressions" metrics with "views" since 2025. Each provider is checked again against its live documentation, with the API version pinned, in Phase 4 before any code is written for it. Nothing is marked complete until it has been tested against the real API.

| Platform | Official API | Auth / token lifetime | Approval / access needed | Followers | Impr./Views | Reach | Engagement (likes/comments/shares) | Video | Audience demographics | Key limitations |
|---|---|---|---|---|---|---|---|---|---|---|
| **Facebook Pages** | Meta Graph API (Pages, Insights) | OAuth (Facebook Login). The long-lived user token (≈60 d) gives a Page token that does not expire. | App Review for `pages_show_list`, `pages_read_engagement`, `read_insights`. Business Verification for Advanced Access. | ✅ | ⚠️ the metric set is changing (impressions → views) | ⚠️ | ✅ reactions by type, comments, shares | ✅ | ⚠️ limited and being deprecated | Insights have limited history (about 2 years). Some metrics are deprecated per Graph version. Dates are in Pacific Time. |
| **Instagram (Professional)** | Instagram Graph API: "Instagram API with Facebook Login" or "Instagram API with Instagram Login" | OAuth. Long-lived token ≈60 d, refreshable. | App Review: `instagram_basic` + `instagram_manage_insights` (FB Login) or `instagram_business_*` scopes. Business or Creator account only. | ✅ | ⚠️ views (impressions deprecated for newer media) | ✅ | ✅ likes, comments, saves, shares | ✅ Reels metrics | ⚠️ needs 100+ followers | Personal accounts are not supported. `follower_count` per day covers only recent days. Story insights are kept for 24 h only, so they must be synced daily. |
| **LinkedIn** | Community Management API (organization statistics) | OAuth 2.0 3-legged. Access token ≈60 d. Refresh tokens for approved apps. | **Community Management API approval** (development tier, then standard tier). Admin role on the Page. | ✅ org followers and gains | ✅ share statistics | ⚠️ unique impressions | ✅ reactions, comments, shares, clicks | ⚠️ | ⚠️ follower demographics (industry, function, seniority, location) | Organization pages only. Personal-profile analytics are limited or unavailable. A versioned API (`LinkedIn-Version` header) needs regular upgrades. |
| **X (Twitter)** | X API v2 | OAuth 2.0 with PKCE. Access token ≈2 h, `offline.access` refresh token. | **Paid access.** The free tier cannot read in practice. Pricing changes often (tiers or pay-per-use). | ✅ | ⚠️ impression counts for own posts, depending on tier | ❌ | ✅ likes, reposts, replies, quotes | ⚠️ | ❌ | Non-public and organic metrics only cover the last 30 days and need user context. Strict rate limits and cost. |
| **YouTube** | Data API v3 + YouTube Analytics API | Google OAuth. Refresh tokens. In "Testing" mode refresh tokens expire after 7 days. | Google OAuth app verification for `youtube.readonly` and `yt-analytics.readonly` (sensitive scopes). | ✅ subscribers, gained/lost | ✅ views | ❌ (not exposed) | ✅ likes, comments, shares | ✅ watch time, avg. view duration, retention (`audienceWatchRatio`) | ✅ age/gender, geography | 10,000 quota units/day by default. Analytics data arrives 24–72 h late. Dates are in Pacific Time. |
| **TikTok** | Display API (Login Kit) and TikTok API for Business (Business accounts) | OAuth. Access token ≈24 h, refresh token ≈365 d. | App review per scope (`user.info.stats`, `video.list`). Business API access needs a separate application. | ✅ | ✅ video views | ⚠️ Business API only | ✅ likes, comments, shares | ✅ | ⚠️ Business API only | The Display API gives lifetime counts only, with no daily history. The time series must be built from our own daily snapshots. |
| **Pinterest** | Pinterest API v5 | OAuth. Access token ≈30 d, refresh token ≈1 y. | Trial access, then Standard access review. Business account for analytics. | ✅ | ✅ impressions | ❌ | ✅ saves, pin clicks, outbound clicks | ✅ video metrics | ⚠️ audience insights (Business) | Each analytics query covers a limited window (about 90 days). Data is delayed. |
| **Reddit** | Reddit Data API (OAuth) | OAuth 2.0. Access token 1 h, permanent refresh token. | API access needs Reddit's approval and policy acceptance. Commercial use needs an agreement. | ⚠️ user karma / subreddit subscribers | ❌ (view counts not exposed) | ❌ | ⚠️ score, upvote ratio, comment count | ❌ | ❌ | There are no account insights. Subreddit traffic is available to moderators only. Rate limit is per client. |
| **Snapchat** | Snapchat **Marketing** API | OAuth 2.0. Access token ≈30 min, refresh token. | Marketing API app and an Ads account. | ❌ (organic Public Profile insights are not generally available) | ✅ **paid** impressions | ✅ paid reach | ⚠️ paid swipe-ups and engagement | ✅ paid video views | ⚠️ ad audience | **Advertising data only.** Organic analytics are not offered to general developers. The dashboard labels Snapchat as "Paid". |
| **Threads** | Threads API (Meta) | OAuth. Long-lived token ≈60 d, refreshable. | App Review: `threads_basic`, `threads_manage_insights`. | ✅ | ✅ views | ❌ | ✅ likes, replies, reposts, quotes, shares | ⚠️ | ⚠️ needs 100+ followers | User insights have a fixed earliest date (2024). Some metrics are lifetime only. |

### Consequences for the dashboard
1. **Not every platform has every metric.** Each provider declares its metrics (§4.3). A cell with no data shows "Not available on this platform". It never shows 0.
2. **Reach is never summed** across days or platforms, because reach counts unique users. The overview shows reach per platform only.
3. **Paid vs organic.** Snapchat data, and any future ads source, has `origin = paid` and is not included in organic totals unless the user turns that on.
4. **Time series for lifetime-only APIs** (TikTok Display, Reddit, X public metrics) are built from our own daily snapshots. They start on the day the account is connected and cannot be backfilled.
5. **Timezones.** Each provider declares its reporting timezone. Metric dates are stored as the platform reports them, and the UI shows which timezone a date refers to.

---

## 3. Packaging

A component on its own cannot provide a Task Scheduler routine, because that needs a `task` plugin. Platform adapters are also better as separately installable plugins. The deliverable is therefore a **package**:

```
pkg_smanlaytics.zip            (the deliverable; confirmed under D1)
├── pkg_smanlaytics.xml
├── com_smanlaytics.zip        core component (admin only, no site part needed)
├── plg_task_smanlaytics.zip   Task Scheduler routines: "Sync analytics", "Refresh tokens", "Prune logs"
├── plg_smanlaytics_facebook.zip
├── plg_smanlaytics_instagram.zip
├── plg_smanlaytics_linkedin.zip
├── plg_smanlaytics_x.zip
├── plg_smanlaytics_youtube.zip
├── plg_smanlaytics_tiktok.zip
├── plg_smanlaytics_pinterest.zip
├── plg_smanlaytics_reddit.zip
├── plg_smanlaytics_snapchat.zip
├── plg_smanlaytics_threads.zip
└── plg_actionlog_smanlaytics.zip  writes component actions to Joomla's User Actions Log
```

Install, update and uninstall then all go through the Extension Manager as one unit.

---

## 4. Architecture

### 4.1 Layers

```
┌───────────────────────────── Presentation (admin) ─────────────────────────────┐
│ Controllers · Views (HtmlView/JsonView) · tmpl · forms · Web Asset Manager JS   │
└───────────────▲─────────────────────────────────────────────────▲───────────────┘
                │ read models (aggregations)                     │ commands
┌───────────────┴───────────── Application services ─────────────┴───────────────┐
│ AnalyticsQueryService · ReportService/Exporters · AccountService · SyncEngine   │
│ OAuthService (state+PKCE) · TokenVault (encryption) · RateLimiter · AuditLogger │
└───────────────▲───────────────────────────────▲────────────────────────────────┘
                │ ProviderInterface             │ repositories (DatabaseInterface)
┌───────────────┴────────────┐   ┌───────────────┴────────────────────────────────┐
│ Provider plugins (1/platform)│  │ #__smanlaytics_* tables                        │
│ HTTP via HttpFactory, HTTPS │   └────────────────────────────────────────────────┘
└─────────────────────────────┘
```

- The core component knows nothing about any one platform. It finds providers by dispatching a custom event, `onSmanlayticsRegisterProviders`, to plugins in the `smanlaytics` group. Each provider plugin adds one `ProviderInterface` instance.
- Adding a platform means writing a new plugin, with no change to the core.
- All business logic lives in services registered in the component's DI container. Controllers stay thin.

### 4.2 Provider contract (sketch, final signatures settle in Phase 2)

```php
namespace Smanlaytics\Component\Smanlaytics\Administrator\Provider;

interface ProviderInterface
{
    public function getKey(): string;                       // 'facebook', 'youtube', …
    public function getCapabilities(): Capabilities;         // metrics, dimensions, origin, history limits, tz
    public function getCredentialFields(): array;            // which app credentials the admin must enter

    // Authentication
    public function getAuthorizationUrl(AuthRequest $request): string;      // state + PKCE supplied by core
    public function exchangeCode(AuthCallback $callback): TokenSet;
    public function refreshToken(TokenSet $tokens): TokenSet;               // throws ReauthorizationRequired
    public function supportsRefresh(): bool;

    // Accounts
    public function discoverAccounts(TokenSet $tokens): iterable;           // AccountDescriptor[] (pages, channels, orgs)
    public function getAccountInfo(AccountContext $ctx): AccountInfo;
    public function validateConnection(AccountContext $ctx): ConnectionStatus;

    // Data
    public function fetchAccountMetrics(AccountContext $ctx, DateRange $range): MetricBatch;
    public function fetchPosts(AccountContext $ctx, ?string $cursor, DateRange $range): PostPage;
    public function fetchPostMetrics(AccountContext $ctx, array $postIds): MetricBatch;
    public function fetchAudience(AccountContext $ctx): ?AudienceBatch;     // null if unsupported
}
```

`AbstractProvider` supplies shared helpers: an HTTPS-only HTTP client wrapper, retry with exponential backoff and jitter on 429/5xx (honouring `Retry-After`), mapping of rate-limit headers to the `RateLimiter`, and error classification (temporary, auth, permission, quota, permanent).

### 4.3 Metric model and normalization

Each metric a provider returns is a `MetricValue` with these fields: `key`, `date`, `value`, `kind`, `origin`, `source_metric`.

- **Normalized keys** (`core.*`): `followers`, `follower_change`, `impressions`, `views`, `reach`, `engagements`, `reactions`, `comments`, `shares`, `saves`, `video_views`, `watch_time_seconds`, `avg_view_duration_seconds`, `clicks`, `posts_published`.
- **Platform keys** (`<provider>.*`) hold the native metric unchanged, for example `youtube.audience_watch_ratio` or `linkedin.unique_impressions`.
- **`kind`** controls how a metric is aggregated:
  - `gauge`: take the last value in the period (followers).
  - `counter`: sum over the period (impressions, likes).
  - `unique`: never summed across days or platforms (reach).
  - `ratio`: recomputed from its parts.
- **Engagement rate** is computed in one place and documented: engagements ÷ impressions (or views where the platform has no impressions). Each platform's formula is shown in a tooltip. Platforms that lack the needed parts show "n/a".
- A provider maps native metrics to `core.*` **only where the meaning really matches**. For example, YouTube "views" maps to `core.views`, not to `core.impressions`. Each provider documents its mapping table in `docs/providers/<key>.md`.

### 4.4 Synchronization

- **Scheduled:** `plg_task_smanlaytics` provides the routines "Sync analytics", "Refresh expiring tokens" and "Prune old logs" in Joomla's Task Scheduler. Each routine is a small loop that hands work to the `SyncEngine`. The admin sets the frequency in the Task Scheduler. Each account can also set a minimum interval.
- **Manual:** a "Sync now" button (per account or all) queues jobs. Jobs then run in small AJAX-driven batches, protected by a CSRF token and an ACL check, so an admin request does not time out.
- **Incremental:** each account keeps a cursor per data type (last metric date, last post ID or time). Each sync re-fetches a configurable trailing window (3 days by default), because platforms revise recent numbers.
- **Retry:** temporary errors set `next_retry_at = now + backoff(attempt)`, with a maximum attempt count. Auth errors set the account to `reauth_required` and stop its jobs. Quota errors pause that provider until `reset_at`.
- **Locking:** a row-level job claim (`UPDATE … WHERE status='queued'` and a check of affected rows) stops a cron run and a manual run from processing the same job twice.
- **Caching:** the dashboard reads from the local tables only. Results of the more expensive aggregation queries are cached with Joomla's cache API, in a cache group per account that is cleared after each sync of that account.

### 4.5 OAuth flow

1. An admin with `smanlaytics.account.connect` permission clicks "Connect". The controller checks the CSRF token, creates a random `state` (32 bytes), a PKCE verifier where the platform supports it, and a nonce. These are stored in the Joomla session together with the user ID and an expiry time.
2. The admin is redirected to the platform. The callback URL is `administrator/index.php?option=com_smanlaytics&task=oauth.callback&provider=<key>`, and this exact URL is shown in the Platforms screen so it can be registered with the platform app.
3. On callback the controller checks that `state` matches, that it has not expired and that it belongs to the same user, and that it has not been used before. It then exchanges the code and discards the state.
4. Tokens are encrypted (§6) and stored. Then account discovery runs and the admin chooses which pages, channels or organizations to connect.
5. Access tokens are never sent to the browser, written to logs, or included in exception messages. A log sanitizer strips any `access_token`, `refresh_token`, `client_secret` or `Authorization` values.

---

## 5. Database schema

> **Revised in 0.3.0:** a `#__smanlaytics_connections` table (one row per authorization grant) was added. `#__smanlaytics_tokens` now has its own `id`, a `connection_id`, and `account_id = 0` for the grant's token or the account's id for an account-specific token. `#__smanlaytics_accounts` gained `connection_id`. The install SQL files are authoritative; the reason is in [progress.md](progress.md).

The schema is written for MySQL/MariaDB and PostgreSQL. Prefix: `#__smanlaytics_`. Engine: InnoDB, `utf8mb4_unicode_ci`.

```sql
-- Platform app credentials (one row per provider; app-level, not per account)
CREATE TABLE #__smanlaytics_platforms (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider         VARCHAR(50)  NOT NULL,
  enabled          TINYINT(1)   NOT NULL DEFAULT 0,
  client_id        VARCHAR(255) NOT NULL DEFAULT '',
  client_secret_enc TEXT        NULL,             -- encrypted
  api_version      VARCHAR(20)  NOT NULL DEFAULT '',
  settings         TEXT         NULL,             -- JSON, non-secret provider options
  key_version      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created          DATETIME NOT NULL, created_by INT UNSIGNED NOT NULL DEFAULT 0,
  modified         DATETIME NOT NULL, modified_by INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_provider (provider)
);

-- Connected accounts (many per platform)
CREATE TABLE #__smanlaytics_accounts (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider         VARCHAR(50)  NOT NULL,
  external_id      VARCHAR(191) NOT NULL,         -- page id, channel id, org URN…
  account_type     VARCHAR(50)  NOT NULL DEFAULT '', -- page, channel, organization, ad_account…
  name             VARCHAR(255) NOT NULL DEFAULT '',
  handle           VARCHAR(255) NOT NULL DEFAULT '',
  avatar_url       VARCHAR(1024) NOT NULL DEFAULT '',
  status           VARCHAR(20)  NOT NULL DEFAULT 'active', -- active|reauth_required|error|disabled
  state            TINYINT(1)   NOT NULL DEFAULT 1,  -- published/unpublished
  timezone         VARCHAR(64)  NOT NULL DEFAULT 'UTC',
  sync_interval_minutes INT UNSIGNED NOT NULL DEFAULT 360,
  last_sync_at     DATETIME NULL, last_success_at DATETIME NULL,
  last_error_code  VARCHAR(50)  NOT NULL DEFAULT '', last_error_message VARCHAR(1024) NOT NULL DEFAULT '',
  params           TEXT NULL,                       -- JSON per-account settings
  ordering         INT NOT NULL DEFAULT 0,
  checked_out      INT UNSIGNED NULL, checked_out_time DATETIME NULL,
  created          DATETIME NOT NULL, created_by INT UNSIGNED NOT NULL DEFAULT 0,
  modified         DATETIME NOT NULL, modified_by INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_provider_external (provider, external_id),
  KEY idx_status (status, state)
);

-- Encrypted tokens (1:1 with account, separate table to keep secrets out of list queries)
CREATE TABLE #__smanlaytics_tokens (
  account_id        INT UNSIGNED PRIMARY KEY,
  access_token_enc  TEXT NOT NULL,
  refresh_token_enc TEXT NULL,
  token_type        VARCHAR(20) NOT NULL DEFAULT 'bearer',
  scopes            VARCHAR(1024) NOT NULL DEFAULT '',
  expires_at        DATETIME NULL,
  refresh_expires_at DATETIME NULL,
  key_version       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  modified          DATETIME NOT NULL,
  KEY idx_expires (expires_at)
);

-- Daily account metrics (normalized + platform-specific in one narrow table)
CREATE TABLE #__smanlaytics_metrics_daily (
  account_id   INT UNSIGNED NOT NULL,
  metric_date  DATE NOT NULL,
  metric_key   VARCHAR(100) NOT NULL,             -- core.followers, youtube.audience_watch_ratio…
  value        DECIMAL(20,4) NOT NULL,
  kind         VARCHAR(10) NOT NULL,              -- gauge|counter|unique|ratio
  origin       VARCHAR(10) NOT NULL DEFAULT 'organic', -- organic|paid
  source_metric VARCHAR(100) NOT NULL DEFAULT '', -- native platform metric name
  fetched_at   DATETIME NOT NULL,
  PRIMARY KEY (account_id, metric_key, metric_date),
  KEY idx_date_metric (metric_date, metric_key)
);

-- Posts / content items
CREATE TABLE #__smanlaytics_posts (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id    INT UNSIGNED NOT NULL,
  external_id   VARCHAR(191) NOT NULL,
  post_type     VARCHAR(30) NOT NULL DEFAULT '',  -- post, reel, video, short, pin, thread…
  permalink     VARCHAR(1024) NOT NULL DEFAULT '',
  title         VARCHAR(512) NOT NULL DEFAULT '', -- caption excerpt, plain text
  thumbnail_url VARCHAR(1024) NOT NULL DEFAULT '',
  published_at  DATETIME NULL,
  last_metrics_at DATETIME NULL,
  UNIQUE KEY uq_account_post (account_id, external_id),
  KEY idx_account_published (account_id, published_at)
);

-- Post metric snapshots (lifetime values captured per day → enables growth curves)
CREATE TABLE #__smanlaytics_post_metrics (
  post_id      INT UNSIGNED NOT NULL,
  capture_date DATE NOT NULL,
  metric_key   VARCHAR(100) NOT NULL,
  value        DECIMAL(20,4) NOT NULL,
  PRIMARY KEY (post_id, metric_key, capture_date),
  KEY idx_metric_value (metric_key, capture_date, value)  -- top-N rankings
);

-- Audience breakdowns (latest snapshots)
CREATE TABLE #__smanlaytics_audience (
  account_id   INT UNSIGNED NOT NULL,
  capture_date DATE NOT NULL,
  dimension    VARCHAR(30) NOT NULL,              -- country, city, age_gender, locale, industry…
  dim_value    VARCHAR(191) NOT NULL,
  metric_key   VARCHAR(100) NOT NULL,             -- core.followers, core.views…
  value        DECIMAL(20,4) NOT NULL,
  PRIMARY KEY (account_id, capture_date, dimension, dim_value, metric_key)
);

-- Sync jobs (queue + history)
CREATE TABLE #__smanlaytics_sync_jobs (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id    INT UNSIGNED NOT NULL,
  job_type      VARCHAR(30) NOT NULL,             -- account_metrics|posts|post_metrics|audience|token_refresh
  status        VARCHAR(20) NOT NULL DEFAULT 'queued', -- queued|running|done|failed|deferred
  trigger_src   VARCHAR(20) NOT NULL DEFAULT 'scheduled', -- scheduled|manual
  range_start   DATE NULL, range_end DATE NULL,
  cursor_data   TEXT NULL,                        -- JSON pagination cursor
  attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_run_at   DATETIME NOT NULL,
  started_at    DATETIME NULL, finished_at DATETIME NULL,
  claimed_by    VARCHAR(64) NOT NULL DEFAULT '',
  items_processed INT UNSIGNED NOT NULL DEFAULT 0,
  error_code    VARCHAR(50) NOT NULL DEFAULT '', error_message VARCHAR(1024) NOT NULL DEFAULT '',
  created_by    INT UNSIGNED NOT NULL DEFAULT 0, created DATETIME NOT NULL,
  KEY idx_queue (status, next_run_at),
  KEY idx_account (account_id, job_type, created)
);

-- Sync / API logs (sanitized; never contain tokens)
CREATE TABLE #__smanlaytics_logs (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id      INT UNSIGNED NULL,
  account_id  INT UNSIGNED NULL,
  provider    VARCHAR(50) NOT NULL DEFAULT '',
  level       VARCHAR(10) NOT NULL,               -- debug|info|warning|error
  message     VARCHAR(1024) NOT NULL,
  context     TEXT NULL,                          -- JSON, sanitized (endpoint, http status, request id)
  created     DATETIME NOT NULL,
  KEY idx_created (created), KEY idx_account_level (account_id, level, created)
);

-- Rate-limit buckets
CREATE TABLE #__smanlaytics_rate_limits (
  provider     VARCHAR(50) NOT NULL,
  bucket       VARCHAR(191) NOT NULL,             -- app-wide or per-account/endpoint
  remaining    INT NULL, limit_total INT NULL,
  reset_at     DATETIME NULL,
  paused_until DATETIME NULL,
  updated      DATETIME NOT NULL,
  PRIMARY KEY (provider, bucket)
);

-- Saved report configurations
CREATE TABLE #__smanlaytics_reports (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title       VARCHAR(255) NOT NULL,
  report_type VARCHAR(30) NOT NULL,               -- overview|comparison|account|engagement|growth|content
  period      VARCHAR(30) NOT NULL,               -- daily|weekly|monthly|custom|preset key
  config      TEXT NOT NULL,                      -- JSON: accounts, providers, metrics, range, charts
  state       TINYINT(1) NOT NULL DEFAULT 1,
  checked_out INT UNSIGNED NULL, checked_out_time DATETIME NULL,
  created     DATETIME NOT NULL, created_by INT UNSIGNED NOT NULL DEFAULT 0,
  modified    DATETIME NOT NULL, modified_by INT UNSIGNED NOT NULL DEFAULT 0
);
```

Notes:
- `DATETIME` columns hold UTC. In line with Joomla 4+ practice, a column with no value is `NULL`, never `0000-00-00`.
- The narrow (key–value) metrics table keeps the schema fixed when new platforms or metrics are added, and each query is served by its primary key.
- Data volume estimate: 50 accounts × 40 metrics × 365 days ≈ 730k rows per year. That is fine for InnoDB with these indexes.
- Retention: configurable pruning of logs (90 days by default) and of post-metric snapshots older than N days (only the latest value is kept).
- Audit trail: Joomla's User Actions Log (`com_actionlogs`) through `plg_actionlog_smanlaytics`. It records connect, disconnect, credential changes, manual syncs, exports and deletions. No separate audit table is needed.

---

## 6. Security design

| Requirement | Implementation |
|---|---|
| Tokens encrypted at rest | `sodium_crypto_secretbox` (XSalsa20-Poly1305), with a random nonce for each value and a `key_version` stored for key rotation. The key comes from `sodium_crypto_kdf_derive_from_key` applied to Joomla's `secret` in `configuration.php` (a file, separate from the database), so a database dump alone cannot be decrypted. An optional override is a key file outside the web root, set in Options. `preflight` refuses to install if `sodium` is not available. |
| Key rotation and loss | A "Re-encrypt secrets" action is provided. If the site `secret` changes, decryption fails cleanly: accounts change to `reauth_required` and the system does not crash. |
| OAuth | `state` and PKCE stored in the session, bound to the user, one-time use, 10-minute TTL. Exact redirect URI. |
| CSRF | A form token on every state-changing request. `$this->checkToken()` in controllers, and a check in the AJAX endpoints as well. |
| ACL | Checked in controllers and models, not only by hiding UI elements. Actions: `core.admin`, `core.manage`, `core.options`, plus `smanlaytics.account.connect`, `smanlaytics.account.delete`, `smanlaytics.credentials.manage`, `smanlaytics.sync.run`, `smanlaytics.report.manage`, `smanlaytics.report.export`, `smanlaytics.logs.view`. |
| Input and output | Joomla Form validation and filters. `Input` filtering (`INT`, `CMD`, …). `$this->escape()` in templates. Values passed to JS go through `addScriptOptions` (JSON) and are not inlined. CSV export neutralizes formula injection by prefixing cells that start with `=`, `+`, `-` or `@`. |
| HTTPS only | The HTTP wrapper rejects any URL that is not `https://`. TLS verification stays on. Each provider allows only its own API hosts. |
| Secrets never exposed | Tokens and client secrets are never placed in views, JSON responses or logs. Edit forms show "•••• (stored)" with a field to replace the value. |
| Errors | Users see generic messages. Details, already sanitized, go to `#__smanlaytics_logs` and the Joomla log category `com_smanlaytics`. |
| No site exposure | Admin-only component. The site entry point is absent, so there is no public surface. |

---

## 7. Administrator interface

Submenu entries (manifest `<submenu>`), each with its own view:

| # | Section | View(s) | Content |
|---|---|---|---|
| 1 | Overview Dashboard | `dashboard` | KPI tiles with change versus the previous period. Followers-over-time chart. Engagement trend. Per-platform comparison table. Top 5 posts. Sync health widget. Aggregated tiles are labelled "Σ across N accounts (organic)". |
| 2 | Social Accounts | `accounts`, `account` | List with platform, status badge, last sync, token expiry. Connect, reauthorize, test connection, sync now, disconnect. Per-account settings. |
| 3 | Platform Integrations | `platforms`, `platform` | Status of each provider plugin, app credential form, redirect URI to copy, required scopes, link to setup documentation, capability matrix. |
| 4 | Analytics | `analytics` | Choice of metric, platform, account and date preset. Line, bar and stacked charts. Data table. Platform-specific metrics panel. |
| 5 | Content Performance | `posts` | Sortable and filterable post table with per-post metrics. Best-performing posts ranking. Video performance. |
| 6 | Audience Insights | `audience` | Demographic and geographic breakdowns where the platform provides them, otherwise an explicit "not provided by platform" message. |
| 7 | Reports | `reports`, `report` | Saved report configurations, preview, export (CSV, XLSX, PDF, print). |
| 8 | Synchronization | `syncjobs` | Job queue and history, retry or cancel, a link to the Task Scheduler routine, rate-limit status. |
| 9 | API Credentials & Settings | Joomla Options (`config.xml`) + `platforms` | Global options: retention, default sync window, timezone, encryption key file, cache time. |
| 10 | Logs & Diagnostics | `logs`, `diagnostics` | Filterable logs. Environment checks: PHP version, sodium, HTTPS, Task Scheduler enabled, web cron or CLI configured, clock drift. |

Date presets: today, yesterday, last 7/30/90 days, this month, last month, custom range. All are computed in the site timezone.

Charts: **Chart.js 4** (MIT), shipped locally in `media/com_smanlaytics/vendor/` and registered in `joomla.asset.json`. No CDN is used. The design follows the Atum template and supports its dark mode, using Bootstrap 5 classes as core does.

Exports:
- **CSV**: native PHP.
- **XLSX**: see decision D2.
- **PDF / print**: see decision D3.

---

## 8. Directory layout (component)

```
com_smanlaytics/
├── smanlaytics.xml
├── script.php
├── administrator/
│   ├── access.xml, config.xml
│   ├── services/provider.php
│   ├── forms/ (account.xml, platform.xml, report.xml, filter_*.xml)
│   ├── language/en-GB/ (com_smanlaytics.ini, com_smanlaytics.sys.ini)
│   ├── sql/ install.{mysql,postgresql}.sql, uninstall.*.sql, updates/{mysql,postgresql}/1.0.0.sql
│   ├── tmpl/<view>/default.php …
│   └── src/
│       ├── Extension/SmanlayticsComponent.php
│       ├── Controller/ (Display, Accounts, Account, OAuth, Sync, Reports, Report, Export, Platform…)
│       ├── Model/      (Dashboard, Accounts, Account, Analytics, Posts, Audience, Reports, SyncJobs, Logs…)
│       ├── View/<Name>/HtmlView.php (+ JsonView for chart data)
│       ├── Table/
│       ├── Provider/   (ProviderInterface, AbstractProvider, ProviderRegistry, Capabilities, Dto/*)
│       ├── Event/      (RegisterProvidersEvent)
│       ├── Service/    (SyncEngine, OAuthService, TokenVault, RateLimiter, AnalyticsQueryService,
│       │                MetricAggregator, LogSanitizer, Export/{Csv,Xlsx,Pdf}Exporter)
│       └── Helper/
└── media/com_smanlaytics/ (joomla.asset.json, js/, css/, vendor/chartjs/)
```

Namespace: `Smanlaytics\Component\Smanlaytics` (the vendor prefix can be changed, see D6).

---

## 9. Testing strategy

| Area | Method |
|---|---|
| Unit | PHPUnit for normalizers, aggregation (gauge, counter, unique semantics), date presets, encryption round-trip, the log sanitizer, CSV escaping, and the OAuth state validator. |
| Provider parsing | PHPUnit with **recorded official response samples** stored under `tests/fixtures/`. These are used only in tests and never shown as analytics. |
| Integration | A Docker Joomla 6 instance (MySQL 8 and PostgreSQL) for install, update from the previous schema version, and uninstall that removes all tables. ACL matrix tests with Manager and Administrator groups. |
| Real API | Each provider is validated with **your** developer app and a test account (or an official sandbox where one exists). The steps are connect, discover, sync, refresh token, revoke and reauthorize. The results are recorded in `docs/testing-report.md`. A provider without a real-API pass is marked "Experimental" in the UI and in the report. |
| Failure modes | Fault injection in the HTTP layer (429 with `Retry-After`, 5xx, timeouts, revoked token, removed permission) to check retry, pause and `reauth_required` behaviour. |
| Security | Manual review against OWASP items. Check that no token appears in HTML, JSON or logs (automated grep during tests). CSRF and ACL negative tests. |
| Code quality | PHP_CodeSniffer with the Joomla standard. PHPStan at level 6 or higher. |

---

## 10. Roadmap

| Phase | Deliverables | Exit criteria |
|---|---|---|
| 1 Architecture (this document) | Architecture, schema, feasibility matrix, references | **Your approval** and answers to D1–D7 |
| 2 Foundation | Package skeleton, component manifest, DI provider, installer script, SQL (MySQL and PostgreSQL), ACL, Options, language files, all 10 admin views as shells, dashboard layout with honest empty states, Chart.js asset | Clean install, update and uninstall on Joomla 6 (Docker). PHPCS and PHPStan pass. |
| 3 Accounts and security | Provider contract and registry, TokenVault, OAuth service, Platforms screen, Accounts management, User Actions Log plugin, log sanitizer | Unit tests pass. OAuth flow tested end-to-end with the first real provider. |
| 4 Integrations, one at a time | Proposed order: **YouTube → Facebook → Instagram → Threads → LinkedIn → Pinterest → TikTok → X → Reddit → Snapchat (paid)**. Each provider: fresh check of the live API documentation, plugin, metric mapping, `docs/providers/<key>.md`, fixture tests, real-API validation. | Each provider separately: a real-API pass, or "Experimental" status with the reason documented. |
| 5 Analytics engine | SyncEngine, job queue, task plugin routines, retry and backoff, rate limiter, caching, retention pruning | Fault-injection tests pass. Re-syncing gives identical data (idempotent). |
| 6 Visualization and reports | Analytics, Content and Audience views, comparisons, saved reports, CSV, XLSX and PDF export, print layout | Export files check out in Excel, LibreOffice and a PDF viewer. Totals reconcile with the database. |
| 7 Release | Security review, performance check with a seeded large dataset (test-only), compatibility report, documentation (install, configuration, per-platform setup, developer guide, troubleshooting), final package | `docs/testing-report.md` complete. Package installs on a clean Joomla 6. |

---

## 11. Open decisions (need your input)

| ID | Question | Recommendation |
|---|---|---|
| **D1** | Packaging: a single component cannot ship the Task Scheduler plugin or the provider plugins. Is a package acceptable? | **Decided:** ship `pkg_smanlaytics.zip` only. |
| **D2** | XLSX export: PhpSpreadsheet is large and could conflict with other extensions' vendor code. | Write a small internal XLSX writer (SpreadsheetML in a ZIP). No dependency. |
| **D3** | PDF: a server-side library (dompdf, about 5 MB, LGPL) or a print-optimized HTML layout that the browser saves as PDF? | Start with the print-optimized layout, add dompdf as an optional step if you need PDFs generated without a browser (e.g. reports emailed on a schedule). |
| **D4** | Snapchat: only advertising (Marketing API) data is available to general developers. Include it as "Paid" data, or leave it out? | Include it, clearly labelled Paid and excluded from organic totals. |
| **D5** | X: reading data needs a paid API plan. Do you have, or plan to get, one? | Build the provider. It stays disabled until credentials are entered. |
| **D6** | PHP namespace vendor prefix and author/copyright details for the manifests. | `Smanlaytics\Component\Smanlaytics`, unless you have an organization name. |
| **D7** | Real-API validation needs developer apps and test accounts for each platform, and I cannot create these. Will you supply credentials, through a secure channel and not in chat, for the platforms you want validated, or run the validation checklist yourself? | I deliver a validation checklist per provider. Integrations without a pass are marked "Experimental". |
| D8 | Database support: MySQL/MariaDB only, or PostgreSQL as well (Joomla supports both)? | Both. |
