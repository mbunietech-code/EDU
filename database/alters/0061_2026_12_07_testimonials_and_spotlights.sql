-- Front page social proof: customer testimonials (admin approves) and Best of the month / year.
-- Additive only. Safe to re-run: CREATE TABLE IF NOT EXISTS.
-- No foreign keys on purpose (some production tables were imported without primary keys).
CREATE TABLE IF NOT EXISTS `testimonials` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `body` text NOT NULL,
  `rating` tinyint unsigned NOT NULL DEFAULT 5,
  `role_label` varchar(120) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `admin_note` varchar(500) DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `testimonials_user_id_unique` (`user_id`),
  KEY `testimonials_status_is_featured_index` (`status`,`is_featured`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `spotlights` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `display_name` varchar(120) NOT NULL,
  `kind` varchar(10) NOT NULL,
  `period` date NOT NULL,
  `title` varchar(120) NOT NULL,
  `motivation` varchar(400) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `spotlights_kind_period_is_published_index` (`kind`,`period`,`is_published`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
