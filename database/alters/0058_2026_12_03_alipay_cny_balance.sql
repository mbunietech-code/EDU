-- Alipay wallet balance: CNY 267.98 converted to TZS at the 2026-12-03 rate.
-- This is data, not schema: it records the real wallet float on the Alipay money
-- account. It does not post a journal; the ledger is reconciled separately
-- (see deploy/LIVE-CHECKLIST-2026-12-03.md).
INSERT INTO `finance_currencies` (`code`, `name`, `rate_to_base`, `is_base`, `is_active`, `created_at`, `updated_at`)
SELECT 'CNY', 'Chinese yuan', 401.937969, 0, 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `finance_currencies` WHERE `code` = 'CNY');
UPDATE `finance_money_accounts`
SET `currency` = 'CNY',
    `opening_balance` = 107711.34,
    `opening_date` = '2026-12-03',
    `notes` = 'CNY 267.98 at 401.937969 TZS/CNY (03 Dec 2026). Opening balance only. Ledger reconciliation pending.',
    `updated_at` = NOW()
WHERE `id` = 1 AND `name` = 'Alipay';
