-- 1.1.12: IDs and audience values are compared exactly, as PostgreSQL does.
ALTER TABLE `#__smanlaytics_accounts` MODIFY `external_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `#__smanlaytics_connections` MODIFY `external_user_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `#__smanlaytics_posts` MODIFY `external_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE `#__smanlaytics_audience` MODIFY `dim_value` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
