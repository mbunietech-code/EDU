-- Mbunie hub: events EDU sends to MChat / VPN (outbox) and events it received (inbox).
CREATE TABLE IF NOT EXISTS `hub_outbox` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` CHAR(36) NOT NULL,
  `target` VARCHAR(20) NOT NULL,
  `type` VARCHAR(100) NOT NULL,
  `payload` JSON NOT NULL,
  `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `next_attempt_at` TIMESTAMP NULL,
  `delivered_at` TIMESTAMP NULL,
  `last_error` TEXT NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `hub_outbox_event_id_target_unique` (`event_id`, `target`),
  KEY `hub_outbox_delivered_at_next_attempt_at_index` (`delivered_at`, `next_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `hub_inbox` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` CHAR(36) NOT NULL,
  `source` VARCHAR(20) NOT NULL,
  `type` VARCHAR(100) NOT NULL,
  `payload` JSON NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'received',
  `error` TEXT NULL,
  `processed_at` TIMESTAMP NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `hub_inbox_event_id_unique` (`event_id`),
  KEY `hub_inbox_type_created_at_index` (`type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
