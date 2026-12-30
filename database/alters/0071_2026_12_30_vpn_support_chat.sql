-- Support chats that start inside the Mbunie VPN app. A VPN customer without
-- an EduHub account has no user_id; the external_* columns say who they are.
ALTER TABLE `conversations` MODIFY `user_id` BIGINT UNSIGNED NULL;
ALTER TABLE `conversations` ADD COLUMN `external_source` VARCHAR(20) NULL;
ALTER TABLE `conversations` ADD COLUMN `external_id` VARCHAR(64) NULL;
ALTER TABLE `conversations` ADD COLUMN `external_name` VARCHAR(255) NULL;
ALTER TABLE `conversations` ADD COLUMN `external_contact` VARCHAR(255) NULL;
ALTER TABLE `conversations` ADD COLUMN `external_info` VARCHAR(255) NULL;
ALTER TABLE `conversations` ADD COLUMN `external_seen_at` TIMESTAMP NULL;
ALTER TABLE `conversations` ADD UNIQUE KEY `conversations_external_source_external_id_unique` (`external_source`, `external_id`);
