-- Customer profile: photo (stored as WebP) and a few lines about the person.
-- Additive only. One column per statement: a column that already exists is skipped as already applied.
ALTER TABLE `users` ADD COLUMN `avatar_path` varchar(255) NULL;
ALTER TABLE `users` ADD COLUMN `phone` varchar(40) NULL;
ALTER TABLE `users` ADD COLUMN `institution` varchar(160) NULL;
ALTER TABLE `users` ADD COLUMN `country` varchar(80) NULL;
ALTER TABLE `users` ADD COLUMN `bio` varchar(300) NULL;
