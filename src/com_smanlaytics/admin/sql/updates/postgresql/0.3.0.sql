-- 0.3.0: authorization grants ("connections") and tokens owned by a connection or an account.
-- The 0.2.0 tokens table could never contain rows (0.2.0 had no way to connect an account),
-- so it is recreated rather than migrated.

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

DROP TABLE IF EXISTS "#__smanlaytics_tokens";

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

ALTER TABLE "#__smanlaytics_accounts" ADD COLUMN "connection_id" integer NOT NULL DEFAULT 0;
CREATE INDEX IF NOT EXISTS "#__smanlaytics_accounts_idx_connection" ON "#__smanlaytics_accounts" ("connection_id");

INSERT INTO "#__action_logs_extensions" ("extension")
SELECT 'com_smanlaytics'
WHERE NOT EXISTS (SELECT 1 FROM "#__action_logs_extensions" WHERE "extension" = 'com_smanlaytics');
