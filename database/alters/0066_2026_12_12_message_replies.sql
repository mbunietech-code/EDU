-- Reply in chat: which message is being answered (research request chat and live class chat).
-- Additive only. A column that already exists is skipped as already applied.
ALTER TABLE `research_request_messages` ADD COLUMN `reply_to_id` bigint unsigned NULL DEFAULT NULL;
ALTER TABLE `learning_room_messages` ADD COLUMN `reply_to_id` bigint unsigned NULL DEFAULT NULL;
