-- Migration 05: add employees.employee_code (unique, NOT NULL)
-- Target: MariaDB 10.11 (hrms_db). Safe to re-run; non-destructive.
-- Existing rows (if any) are backfilled as EMP-0001, EMP-0002, ... based on id.

ALTER TABLE `employees`
  ADD COLUMN IF NOT EXISTS `employee_code` varchar(20) NULL AFTER `id`;

UPDATE `employees`
  SET `employee_code` = CONCAT('EMP-', LPAD(`id`, 4, '0'))
  WHERE `employee_code` IS NULL OR `employee_code` = '';

ALTER TABLE `employees`
  MODIFY `employee_code` varchar(20) NOT NULL;

ALTER TABLE `employees`
  ADD UNIQUE INDEX IF NOT EXISTS `uk_employee_code` (`employee_code`);
