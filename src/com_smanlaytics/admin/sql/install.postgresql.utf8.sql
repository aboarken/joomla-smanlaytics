--
-- com_smanlaytics: database schema (PostgreSQL)
-- All timestamp values are stored in UTC. Empty dates are NULL.
--

CREATE TABLE IF NOT EXISTS "#__smanlaytics_platforms" (
  "id" serial NOT NULL,
  "provider" varchar(50) NOT NULL,
  "enabled" smallint NOT NULL DEFAULT 0,
  "client_id" varchar(255) NOT NULL DEFAULT '',
  "client_secret_enc" text,
  "api_version" varchar(20) NOT NULL DEFAULT '',
  "settings" text,
  "key_version" smallint NOT NULL DEFAULT 1,
  "created" timestamp without time zone NOT NULL,
  "created_by" integer NOT NULL DEFAULT 0,
  "modified" timestamp without time zone NOT NULL,
  "modified_by" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__smanlaytics_platforms_uq_provider" UNIQUE ("provider")
);

CREATE TABLE IF NOT EXISTS "#__smanlaytics_accounts" (
  "id" serial NOT NULL,
  "provider" varchar(50) NOT NULL,
  "connection_id" integer NOT NULL DEFAULT 0,
  "external_id" varchar(191) NOT NULL,
  "account_type" varchar(50) NOT NULL DEFAULT '',
  "name" varchar(255) NOT NULL DEFAULT '',
  "handle" varchar(255) NOT NULL DEFAULT '',
  "avatar_url" varchar(1024) NOT NULL DEFAULT '',
  "status" varchar(20) NOT NULL DEFAULT 'active',
  "state" smallint NOT NULL DEFAULT 1,
  "timezone" varchar(64) NOT NULL DEFAULT 'UTC',
  "currency" varchar(3) NOT NULL DEFAULT '',
  "network" varchar(50) NOT NULL DEFAULT '',
  "sync_interval_minutes" integer NOT NULL DEFAULT 360,
  "last_sync_at" timestamp without time zone DEFAULT NULL,
  "last_success_at" timestamp without time zone DEFAULT NULL,
  "last_error_code" varchar(50) NOT NULL DEFAULT '',
  "last_error_message" varchar(1024) NOT NULL DEFAULT '',
  "params" text,
  "ordering" integer NOT NULL DEFAULT 0,
  "checked_out" integer DEFAULT NULL,
  "checked_out_time" timestamp without time zone DEFAULT NULL,
  "created" timestamp without time zone NOT NULL,
  "created_by" integer NOT NULL DEFAULT 0,
  "modified" timestamp without time zone NOT NULL,
  "modified_by" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__smanlaytics_accounts_uq_provider_external" UNIQUE ("provider", "external_id")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_accounts_idx_status" ON "#__smanlaytics_accounts" ("status", "state");
CREATE INDEX IF NOT EXISTS "#__smanlaytics_accounts_idx_connection" ON "#__smanlaytics_accounts" ("connection_id");

CREATE TABLE IF NOT EXISTS "#__smanlaytics_connections" (
  "id" serial NOT NULL,
  "provider" varchar(50) NOT NULL,
  "external_user_id" varchar(191) NOT NULL,
  "name" varchar(255) NOT NULL DEFAULT '',
  "scopes" varchar(2048) NOT NULL DEFAULT '',
  "status" varchar(20) NOT NULL DEFAULT 'active',
  "created" timestamp without time zone NOT NULL,
  "created_by" integer NOT NULL DEFAULT 0,
  "modified" timestamp without time zone NOT NULL,
  "modified_by" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__smanlaytics_connections_uq_provider_user" UNIQUE ("provider", "external_user_id")
);

CREATE TABLE IF NOT EXISTS "#__smanlaytics_tokens" (
  "id" serial NOT NULL,
  "connection_id" integer NOT NULL,
  "account_id" integer NOT NULL DEFAULT 0,
  "access_token_enc" text NOT NULL,
  "refresh_token_enc" text,
  "token_type" varchar(20) NOT NULL DEFAULT 'bearer',
  "scopes" varchar(2048) NOT NULL DEFAULT '',
  "expires_at" timestamp without time zone DEFAULT NULL,
  "refresh_expires_at" timestamp without time zone DEFAULT NULL,
  "key_version" smallint NOT NULL DEFAULT 1,
  "modified" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__smanlaytics_tokens_uq_owner" UNIQUE ("connection_id", "account_id")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_tokens_idx_expires" ON "#__smanlaytics_tokens" ("expires_at");

CREATE TABLE IF NOT EXISTS "#__smanlaytics_metrics_daily" (
  "account_id" integer NOT NULL,
  "metric_date" date NOT NULL,
  "metric_key" varchar(100) NOT NULL,
  "value" numeric(20,4) NOT NULL,
  "kind" varchar(10) NOT NULL,
  "origin" varchar(10) NOT NULL DEFAULT 'organic',
  "source_metric" varchar(100) NOT NULL DEFAULT '',
  "fetched_at" timestamp without time zone NOT NULL,
  PRIMARY KEY ("account_id", "metric_key", "metric_date")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_metrics_daily_idx_date_metric" ON "#__smanlaytics_metrics_daily" ("metric_date", "metric_key");
CREATE INDEX IF NOT EXISTS "#__smanlaytics_metrics_daily_idx_account_date" ON "#__smanlaytics_metrics_daily" ("account_id", "metric_date");

CREATE TABLE IF NOT EXISTS "#__smanlaytics_posts" (
  "id" serial NOT NULL,
  "account_id" integer NOT NULL,
  "external_id" varchar(191) NOT NULL,
  "post_type" varchar(30) NOT NULL DEFAULT '',
  "permalink" varchar(1024) NOT NULL DEFAULT '',
  "title" varchar(512) NOT NULL DEFAULT '',
  "thumbnail_url" varchar(1024) NOT NULL DEFAULT '',
  "published_at" timestamp without time zone DEFAULT NULL,
  "last_metrics_at" timestamp without time zone DEFAULT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__smanlaytics_posts_uq_account_post" UNIQUE ("account_id", "external_id")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_posts_idx_account_published" ON "#__smanlaytics_posts" ("account_id", "published_at");

CREATE TABLE IF NOT EXISTS "#__smanlaytics_post_metrics" (
  "post_id" integer NOT NULL,
  "capture_date" date NOT NULL,
  "metric_key" varchar(100) NOT NULL,
  "value" numeric(20,4) NOT NULL,
  PRIMARY KEY ("post_id", "metric_key", "capture_date")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_post_metrics_idx_metric_value" ON "#__smanlaytics_post_metrics" ("metric_key", "capture_date", "value");
CREATE INDEX IF NOT EXISTS "#__smanlaytics_post_metrics_idx_post_capture" ON "#__smanlaytics_post_metrics" ("post_id", "capture_date");

CREATE TABLE IF NOT EXISTS "#__smanlaytics_audience" (
  "account_id" integer NOT NULL,
  "capture_date" date NOT NULL,
  "dimension" varchar(30) NOT NULL,
  "dim_value" varchar(191) NOT NULL,
  "metric_key" varchar(100) NOT NULL,
  "value" numeric(20,4) NOT NULL,
  PRIMARY KEY ("account_id", "capture_date", "dimension", "dim_value", "metric_key")
);

CREATE TABLE IF NOT EXISTS "#__smanlaytics_sync_jobs" (
  "id" serial NOT NULL,
  "account_id" integer NOT NULL,
  "job_type" varchar(30) NOT NULL,
  "status" varchar(20) NOT NULL DEFAULT 'queued',
  "trigger_src" varchar(20) NOT NULL DEFAULT 'scheduled',
  "range_start" date DEFAULT NULL,
  "range_end" date DEFAULT NULL,
  "cursor_data" text,
  "attempts" smallint NOT NULL DEFAULT 0,
  "next_run_at" timestamp without time zone NOT NULL,
  "started_at" timestamp without time zone DEFAULT NULL,
  "finished_at" timestamp without time zone DEFAULT NULL,
  "claimed_by" varchar(64) NOT NULL DEFAULT '',
  "items_processed" integer NOT NULL DEFAULT 0,
  "error_code" varchar(50) NOT NULL DEFAULT '',
  "error_message" varchar(1024) NOT NULL DEFAULT '',
  "created_by" integer NOT NULL DEFAULT 0,
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_sync_jobs_idx_queue" ON "#__smanlaytics_sync_jobs" ("status", "next_run_at");
CREATE INDEX IF NOT EXISTS "#__smanlaytics_sync_jobs_idx_account" ON "#__smanlaytics_sync_jobs" ("account_id", "job_type", "created");

CREATE TABLE IF NOT EXISTS "#__smanlaytics_logs" (
  "id" bigserial NOT NULL,
  "job_id" integer DEFAULT NULL,
  "account_id" integer DEFAULT NULL,
  "provider" varchar(50) NOT NULL DEFAULT '',
  "level" varchar(10) NOT NULL,
  "message" varchar(1024) NOT NULL,
  "context" text,
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_logs_idx_created" ON "#__smanlaytics_logs" ("created");
CREATE INDEX IF NOT EXISTS "#__smanlaytics_logs_idx_account_level" ON "#__smanlaytics_logs" ("account_id", "level", "created");

CREATE TABLE IF NOT EXISTS "#__smanlaytics_rate_limits" (
  "provider" varchar(50) NOT NULL,
  "bucket" varchar(191) NOT NULL,
  "remaining" integer DEFAULT NULL,
  "limit_total" integer DEFAULT NULL,
  "reset_at" timestamp without time zone DEFAULT NULL,
  "paused_until" timestamp without time zone DEFAULT NULL,
  "updated" timestamp without time zone NOT NULL,
  PRIMARY KEY ("provider", "bucket")
);

CREATE TABLE IF NOT EXISTS "#__smanlaytics_reports" (
  "id" serial NOT NULL,
  "title" varchar(255) NOT NULL,
  "report_type" varchar(30) NOT NULL,
  "period" varchar(30) NOT NULL,
  "config" text NOT NULL,
  "state" smallint NOT NULL DEFAULT 1,
  "checked_out" integer DEFAULT NULL,
  "checked_out_time" timestamp without time zone DEFAULT NULL,
  "created" timestamp without time zone NOT NULL,
  "created_by" integer NOT NULL DEFAULT 0,
  "modified" timestamp without time zone NOT NULL,
  "modified_by" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__smanlaytics_reports_idx_state" ON "#__smanlaytics_reports" ("state");

INSERT INTO "#__action_logs_extensions" ("extension")
SELECT 'com_smanlaytics'
WHERE NOT EXISTS (SELECT 1 FROM "#__action_logs_extensions" WHERE "extension" = 'com_smanlaytics');
