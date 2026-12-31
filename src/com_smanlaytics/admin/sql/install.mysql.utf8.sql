--
-- com_smanlaytics: database schema (MySQL / MariaDB)
-- All DATETIME values are stored in UTC. Empty dates are NULL.
--

CREATE TABLE IF NOT EXISTS `#__smanlaytics_platforms` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(50) NOT NULL,
  `enabled` tinyint NOT NULL DEFAULT 0,
  `client_id` varchar(255) NOT NULL DEFAULT '',
  `client_secret_enc` text,
  `api_version` varchar(20) NOT NULL DEFAULT '',
  `settings` text,
  `key_version` smallint unsigned NOT NULL DEFAULT 1,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_provider` (`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_accounts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(50) NOT NULL,
  `connection_id` int unsigned NOT NULL DEFAULT 0,
  `external_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `account_type` varchar(50) NOT NULL DEFAULT '',
  `name` varchar(255) NOT NULL DEFAULT '',
  `handle` varchar(255) NOT NULL DEFAULT '',
  `avatar_url` varchar(1024) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `state` tinyint NOT NULL DEFAULT 1,
  `timezone` varchar(64) NOT NULL DEFAULT 'UTC',
  `currency` varchar(3) NOT NULL DEFAULT '',
  `network` varchar(50) NOT NULL DEFAULT '',
  `sync_interval_minutes` int unsigned NOT NULL DEFAULT 360,
  `last_sync_at` datetime NULL DEFAULT NULL,
  `last_success_at` datetime NULL DEFAULT NULL,
  `last_error_code` varchar(50) NOT NULL DEFAULT '',
  `last_error_message` varchar(1024) NOT NULL DEFAULT '',
  `params` text,
  `ordering` int NOT NULL DEFAULT 0,
  `checked_out` int unsigned NULL DEFAULT NULL,
  `checked_out_time` datetime NULL DEFAULT NULL,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_provider_external` (`provider`, `external_id`),
  KEY `idx_status` (`status`, `state`),
  KEY `idx_connection` (`connection_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_connections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(50) NOT NULL,
  `external_user_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `name` varchar(255) NOT NULL DEFAULT '',
  `scopes` varchar(2048) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_provider_user` (`provider`, `external_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `connection_id` int unsigned NOT NULL,
  `account_id` int unsigned NOT NULL DEFAULT 0,
  `access_token_enc` text NOT NULL,
  `refresh_token_enc` text,
  `token_type` varchar(20) NOT NULL DEFAULT 'bearer',
  `scopes` varchar(2048) NOT NULL DEFAULT '',
  `expires_at` datetime NULL DEFAULT NULL,
  `refresh_expires_at` datetime NULL DEFAULT NULL,
  `key_version` smallint unsigned NOT NULL DEFAULT 1,
  `modified` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_owner` (`connection_id`, `account_id`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_metrics_daily` (
  `account_id` int unsigned NOT NULL,
  `metric_date` date NOT NULL,
  `metric_key` varchar(100) NOT NULL,
  `value` decimal(20,4) NOT NULL,
  `kind` varchar(10) NOT NULL,
  `origin` varchar(10) NOT NULL DEFAULT 'organic',
  `source_metric` varchar(100) NOT NULL DEFAULT '',
  `fetched_at` datetime NOT NULL,
  PRIMARY KEY (`account_id`, `metric_key`, `metric_date`),
  KEY `idx_date_metric` (`metric_date`, `metric_key`),
  KEY `idx_account_date` (`account_id`, `metric_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_posts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `external_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `post_type` varchar(30) NOT NULL DEFAULT '',
  `permalink` varchar(1024) NOT NULL DEFAULT '',
  `title` varchar(512) NOT NULL DEFAULT '',
  `thumbnail_url` varchar(1024) NOT NULL DEFAULT '',
  `published_at` datetime NULL DEFAULT NULL,
  `last_metrics_at` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_account_post` (`account_id`, `external_id`),
  KEY `idx_account_published` (`account_id`, `published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_post_metrics` (
  `post_id` int unsigned NOT NULL,
  `capture_date` date NOT NULL,
  `metric_key` varchar(100) NOT NULL,
  `value` decimal(20,4) NOT NULL,
  PRIMARY KEY (`post_id`, `metric_key`, `capture_date`),
  KEY `idx_metric_value` (`metric_key`, `capture_date`, `value`),
  KEY `idx_post_capture` (`post_id`, `capture_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_audience` (
  `account_id` int unsigned NOT NULL,
  `capture_date` date NOT NULL,
  `dimension` varchar(30) NOT NULL,
  `dim_value` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `metric_key` varchar(100) NOT NULL,
  `value` decimal(20,4) NOT NULL,
  PRIMARY KEY (`account_id`, `capture_date`, `dimension`, `dim_value`, `metric_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_sync_jobs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `job_type` varchar(30) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'queued',
  `trigger_src` varchar(20) NOT NULL DEFAULT 'scheduled',
  `range_start` date NULL DEFAULT NULL,
  `range_end` date NULL DEFAULT NULL,
  `cursor_data` text,
  `attempts` tinyint unsigned NOT NULL DEFAULT 0,
  `next_run_at` datetime NOT NULL,
  `started_at` datetime NULL DEFAULT NULL,
  `finished_at` datetime NULL DEFAULT NULL,
  `claimed_by` varchar(64) NOT NULL DEFAULT '',
  `items_processed` int unsigned NOT NULL DEFAULT 0,
  `error_code` varchar(50) NOT NULL DEFAULT '',
  `error_message` varchar(1024) NOT NULL DEFAULT '',
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_queue` (`status`, `next_run_at`),
  KEY `idx_account` (`account_id`, `job_type`, `created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int unsigned NULL DEFAULT NULL,
  `account_id` int unsigned NULL DEFAULT NULL,
  `provider` varchar(50) NOT NULL DEFAULT '',
  `level` varchar(10) NOT NULL,
  `message` varchar(1024) NOT NULL,
  `context` text,
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created`),
  KEY `idx_account_level` (`account_id`, `level`, `created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_rate_limits` (
  `provider` varchar(50) NOT NULL,
  `bucket` varchar(191) NOT NULL,
  `remaining` int NULL DEFAULT NULL,
  `limit_total` int NULL DEFAULT NULL,
  `reset_at` datetime NULL DEFAULT NULL,
  `paused_until` datetime NULL DEFAULT NULL,
  `updated` datetime NOT NULL,
  PRIMARY KEY (`provider`, `bucket`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__smanlaytics_reports` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `report_type` varchar(30) NOT NULL,
  `period` varchar(30) NOT NULL,
  `config` text NOT NULL,
  `state` tinyint NOT NULL DEFAULT 1,
  `checked_out` int unsigned NULL DEFAULT NULL,
  `checked_out_time` datetime NULL DEFAULT NULL,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_state` (`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

INSERT INTO `#__action_logs_extensions` (`extension`)
SELECT 'com_smanlaytics' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `#__action_logs_extensions` WHERE `extension` = 'com_smanlaytics');
