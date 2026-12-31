-- 1.1.11: indexes for reading one account's days and one post's captures.
ALTER TABLE `#__smanlaytics_metrics_daily` ADD INDEX `idx_account_date` (`account_id`, `metric_date`);
ALTER TABLE `#__smanlaytics_post_metrics` ADD INDEX `idx_post_capture` (`post_id`, `capture_date`);
