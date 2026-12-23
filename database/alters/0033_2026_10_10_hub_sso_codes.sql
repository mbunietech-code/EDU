-- Mbunie hub SSO: one-time login codes handed to MChat / VPN ("Login with MbunieHub").
CREATE TABLE IF NOT EXISTS `hub_sso_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code_hash` CHAR(64) NOT NULL,
  `client` VARCHAR(20) NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `redirect_uri` VARCHAR(255) NOT NULL,
  `code_challenge` VARCHAR(128) NOT NULL,
  `expires_at` TIMESTAMP NOT NULL,
  `used_at` TIMESTAMP NULL,
  `created_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `hub_sso_codes_code_hash_unique` (`code_hash`),
  KEY `hub_sso_codes_user_id_foreign` (`user_id`),
  KEY `hub_sso_codes_expires_at_index` (`expires_at`),
  CONSTRAINT `hub_sso_codes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
