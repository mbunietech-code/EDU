-- Scholarship "apply" links are often longer than 255 characters (tracking parts, long paths).
-- This only widens the column: every existing value is kept.
ALTER TABLE `scholarships` MODIFY `apply_url` VARCHAR(2048) NULL;
