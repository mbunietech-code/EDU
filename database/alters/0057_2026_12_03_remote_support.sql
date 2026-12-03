-- MbunieEduHub remote support: one-time consent sessions plus their audit trail.
-- Additive only. Safe to re-run: CREATE TABLE IF NOT EXISTS.
-- No foreign keys here on purpose: some production tables were imported without
-- primary keys, and MySQL refuses a foreign key that points at a non-unique column.
-- The application treats sessions as append-only, so indexes are enough.
CREATE TABLE IF NOT EXISTS `remote_support_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned NOT NULL,
  `admin_id` bigint unsigned NOT NULL,
  `token` varchar(64) NOT NULL,
  `code` varchar(12) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `provider` varchar(20) NOT NULL DEFAULT 'meshcentral',
  `expires_at` timestamp NULL DEFAULT NULL,
  `consented_at` timestamp NULL DEFAULT NULL,
  `consent_ip` varchar(45) DEFAULT NULL,
  `consent_user_agent` text DEFAULT NULL,
  `ended_at` timestamp NULL DEFAULT NULL,
  `ended_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `remote_support_sessions_token_unique` (`token`),
  UNIQUE KEY `remote_support_sessions_code_unique` (`code`),
  KEY `remote_support_sessions_user_id_status_index` (`user_id`,`status`),
  KEY `remote_support_sessions_conversation_id_status_index` (`conversation_id`,`status`),
  KEY `remote_support_sessions_admin_id_index` (`admin_id`),
  KEY `remote_support_sessions_ended_by_index` (`ended_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `remote_support_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `remote_support_session_id` bigint unsigned NOT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `event` varchar(40) NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `meta` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `remote_support_events_remote_support_session_id_id_index` (`remote_support_session_id`,`id`),
  KEY `remote_support_events_actor_id_index` (`actor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
