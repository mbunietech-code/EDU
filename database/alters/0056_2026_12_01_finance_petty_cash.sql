-- Finance: monthly petty cash. One row per month carries the float, the
-- top-up and the source of the top-up; items list the small daily costs.
-- Additive: no existing table is changed.
-- "Table already exists" = already applied.

CREATE TABLE IF NOT EXISTS `finance_petty_cash_periods` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `month` date NOT NULL,
  `target_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `top_up_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'carry',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `finance_petty_cash_periods_month_unique` (`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_petty_cash_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `period_id` bigint unsigned NOT NULL,
  `spent_at` date NOT NULL,
  `category` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `expense_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `finance_petty_cash_items_period_id_spent_at_index` (`period_id`,`spent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
