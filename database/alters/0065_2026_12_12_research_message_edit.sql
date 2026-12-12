-- Research request chat: the sender can edit a message, which then shows as edited.
-- Additive only. A column that already exists is skipped as already applied.
ALTER TABLE `research_request_messages` ADD COLUMN `edited_at` timestamp NULL DEFAULT NULL;
