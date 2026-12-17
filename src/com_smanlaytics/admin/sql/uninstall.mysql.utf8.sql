-- com_smanlaytics: remove all tables (MySQL / MariaDB). All stored analytics history is deleted.
DROP TABLE IF EXISTS `#__smanlaytics_platforms`;
DROP TABLE IF EXISTS `#__smanlaytics_accounts`;
DROP TABLE IF EXISTS `#__smanlaytics_tokens`;
DROP TABLE IF EXISTS `#__smanlaytics_connections`;
DROP TABLE IF EXISTS `#__smanlaytics_metrics_daily`;
DROP TABLE IF EXISTS `#__smanlaytics_posts`;
DROP TABLE IF EXISTS `#__smanlaytics_post_metrics`;
DROP TABLE IF EXISTS `#__smanlaytics_audience`;
DROP TABLE IF EXISTS `#__smanlaytics_sync_jobs`;
DROP TABLE IF EXISTS `#__smanlaytics_logs`;
DROP TABLE IF EXISTS `#__smanlaytics_rate_limits`;
DROP TABLE IF EXISTS `#__smanlaytics_reports`;
DELETE FROM `#__action_logs_extensions` WHERE `extension` = 'com_smanlaytics';
