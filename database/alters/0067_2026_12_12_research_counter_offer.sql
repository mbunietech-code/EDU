-- Research requests: the customer can propose their own price for a quote that is not agreed yet.
-- Additive only. A column that already exists is skipped as already applied.
ALTER TABLE `research_requests` ADD COLUMN `counter_amount` decimal(12,2) NULL DEFAULT NULL;
ALTER TABLE `research_requests` ADD COLUMN `counter_note` varchar(1000) NULL DEFAULT NULL;
ALTER TABLE `research_requests` ADD COLUMN `counter_at` timestamp NULL DEFAULT NULL;
