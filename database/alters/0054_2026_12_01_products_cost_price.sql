-- Finance business model: the wholesale cost of one subscription. The
-- business model page subtracts it from the sale price, returns that cost to
-- capital and leaves only the gross profit in the pool.
-- Additive: existing products start at 0 and fall back to recorded purchases.
-- "Duplicate column" = already applied.

ALTER TABLE `products` ADD COLUMN `cost_price` DECIMAL(16,2) NOT NULL DEFAULT 0.00 AFTER `price`;
