-- Finance: each director deposits under a control number. The money is a loan
-- (credit) to the business, not owner capital. Additive and nullable, so
-- existing entries keep NULL and still group by owner name.
-- "Duplicate column/key" = already applied.

ALTER TABLE `finance_capital_entries` ADD COLUMN `control_number` VARCHAR(40) NULL AFTER `owner_name`;
ALTER TABLE `finance_capital_entries` ADD INDEX `finance_capital_entries_control_number_index` (`control_number`);
