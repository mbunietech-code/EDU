-- Research secure reader: customer notes pinned to a page, plus a log of who opened which file.
-- Additive only. Safe to re-run: CREATE TABLE IF NOT EXISTS.
-- No foreign keys on purpose (some production tables were imported without primary keys).
CREATE TABLE IF NOT EXISTS `research_file_annotations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `research_request_id` bigint unsigned NOT NULL,
  `research_request_file_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `page` int unsigned NOT NULL,
  `x_pct` decimal(6,3) NOT NULL,
  `y_pct` decimal(6,3) NOT NULL,
  `body` text NOT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `rfa_file_page_idx` (`research_request_file_id`,`page`),
  KEY `rfa_request_idx` (`research_request_id`),
  KEY `rfa_user_idx` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `research_file_view_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `research_request_id` bigint unsigned NOT NULL,
  `research_request_file_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(30) NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `rfvl_file_created_idx` (`research_request_file_id`,`created_at`),
  KEY `rfvl_request_idx` (`research_request_id`),
  KEY `rfvl_user_idx` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
