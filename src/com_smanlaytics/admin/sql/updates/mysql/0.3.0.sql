-- 0.3.0: authorization grants ("connections") and tokens owned by a connection or an account.
-- The 0.2.0 tokens table could never contain rows (0.2.0 had no way to connect an account),
-- so it is recreated rather than migrated.

CREATE TABLE IF NOT EXISTS `#__smanlaytics_connections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(50) NOT NULL,
  `external_user_id` varchar(191) NOT NULL,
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

DROP TABLE IF EXISTS `#__smanlaytics_tokens`;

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

ALTER TABLE `#__smanlaytics_accounts` ADD COLUMN `connection_id` int unsigned NOT NULL DEFAULT 0 AFTER `provider`;
ALTER TABLE `#__smanlaytics_accounts` ADD KEY `idx_connection` (`connection_id`);

INSERT INTO `#__action_logs_extensions` (`extension`)
SELECT 'com_smanlaytics' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `#__action_logs_extensions` WHERE `extension` = 'com_smanlaytics');
