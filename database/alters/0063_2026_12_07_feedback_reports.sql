-- Customer feedback: problems, suggestions and praise sent from the sidebar, read by the team in the admin panel.
-- Additive only. Safe to re-run: CREATE TABLE IF NOT EXISTS.
-- No foreign keys on purpose (some production tables were imported without primary keys).
CREATE TABLE IF NOT EXISTS `feedback_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `type` varchar(20) NOT NULL,
  `page_url` varchar(255) DEFAULT NULL,
  `message` text NOT NULL,
  `screenshot_path` varchar(255) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'new',
  `admin_reply` text DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `feedback_reports_status_type_index` (`status`,`type`),
  KEY `feedback_reports_user_id_created_at_index` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
