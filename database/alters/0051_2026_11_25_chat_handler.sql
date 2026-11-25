-- Support chat: who wrote each staff message and who is serving a conversation right now. Additive only.
ALTER TABLE `chat_messages` ADD COLUMN `sender_id` bigint unsigned DEFAULT NULL AFTER `is_from_admin`;
ALTER TABLE `conversations` ADD COLUMN `handled_by` bigint unsigned DEFAULT NULL;
ALTER TABLE `conversations` ADD COLUMN `handled_at` timestamp NULL DEFAULT NULL;
