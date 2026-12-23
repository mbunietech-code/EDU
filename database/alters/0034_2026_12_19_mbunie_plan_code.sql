-- Mbunie AI plan mapping: a Hub plan with this code activates plus/pro/max on mbunie.tech.
ALTER TABLE `plans` ADD COLUMN `mbunie_plan_code` VARCHAR(40) NULL AFTER `mvpn_plan_code`;
