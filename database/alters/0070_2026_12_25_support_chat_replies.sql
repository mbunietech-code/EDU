-- Reply in the support chat: which message is being answered.
-- Additive only. A column that already exists is skipped as already applied.
ALTER TABLE `chat_messages` ADD COLUMN `reply_to_id` bigint unsigned NULL DEFAULT NULL;
