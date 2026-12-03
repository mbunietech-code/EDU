-- Only Alipay holds the company float right now (CNY 267.98).
-- The old production money-account table carried a stale Vodacom opening balance
-- of TZS 62,151 that is no longer real, so every non-Alipay account starts at zero.
UPDATE `finance_money_accounts`
SET `opening_balance` = 0, `opening_date` = NULL, `updated_at` = NOW()
WHERE `name` <> 'Alipay' AND `opening_balance` <> 0;
