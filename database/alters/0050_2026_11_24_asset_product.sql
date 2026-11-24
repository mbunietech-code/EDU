-- Company assets can name the product they pay for, so purchase expenses carry the product. Additive only.
ALTER TABLE `company_assets` ADD COLUMN `product_id` bigint unsigned DEFAULT NULL AFTER `responsible_id`;
