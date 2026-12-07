-- Staff documents edited in the browser (WordCraft): the document, every saved version and its sharing.
-- Additive only. Safe to re-run: CREATE TABLE IF NOT EXISTS.
-- No foreign keys on purpose (some production tables were imported without primary keys).
CREATE TABLE IF NOT EXISTS `documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `owner_id` bigint unsigned DEFAULT NULL,
  `research_request_id` bigint unsigned DEFAULT NULL,
  `title` varchar(180) NOT NULL,
  `current_version` int unsigned NOT NULL DEFAULT 0,
  `size` bigint unsigned NOT NULL DEFAULT 0,
  `last_saved_at` timestamp NULL DEFAULT NULL,
  `last_saved_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `documents_owner_idx` (`owner_id`,`updated_at`),
  KEY `documents_research_request_id_index` (`research_request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `document_versions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint unsigned NOT NULL,
  `version` int unsigned NOT NULL,
  `kind` varchar(12) NOT NULL,
  `path` varchar(255) NOT NULL,
  `size` bigint unsigned NOT NULL,
  `sha256` char(64) NOT NULL,
  `saved_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `docver_unique` (`document_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `document_shares` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `role` varchar(8) NOT NULL DEFAULT 'view',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `docshare_unique` (`document_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
