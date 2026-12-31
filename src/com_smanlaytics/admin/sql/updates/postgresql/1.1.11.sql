-- 1.1.11: indexes for reading one account's days and one post's captures.
CREATE INDEX IF NOT EXISTS "#__smanlaytics_metrics_daily_idx_account_date" ON "#__smanlaytics_metrics_daily" ("account_id", "metric_date");
CREATE INDEX IF NOT EXISTS "#__smanlaytics_post_metrics_idx_post_capture" ON "#__smanlaytics_post_metrics" ("post_id", "capture_date");
