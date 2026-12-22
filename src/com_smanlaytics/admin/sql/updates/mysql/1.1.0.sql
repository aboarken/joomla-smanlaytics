-- 1.1.0: currency and social network of accounts (ad accounts are grouped with their platform); spend is stored under one common key.
ALTER TABLE `#__smanlaytics_accounts` ADD COLUMN `currency` varchar(3) NOT NULL DEFAULT '' AFTER `timezone`;
ALTER TABLE `#__smanlaytics_accounts` ADD COLUMN `network` varchar(50) NOT NULL DEFAULT '' AFTER `currency`;
UPDATE `#__smanlaytics_accounts` SET `network` = `provider` WHERE `network` = '';
UPDATE `#__smanlaytics_metrics_daily` SET `metric_key` = 'ads.spend' WHERE `metric_key` = 'snapchat.spend';
UPDATE `#__smanlaytics_post_metrics` SET `metric_key` = 'ads.spend' WHERE `metric_key` = 'snapchat.spend';
