-- Migration 07: one payroll record per employee per pay period (month)
-- Target: MariaDB 10.11 (hrms_db). Safe to re-run; non-destructive.
-- If this fails with "Duplicate entry", existing duplicates must be reviewed
-- manually first (do not drop data):
--   SELECT employee_id, pay_period_start, COUNT(*) FROM payroll
--   GROUP BY employee_id, pay_period_start HAVING COUNT(*) > 1;

ALTER TABLE `payroll`
  ADD UNIQUE INDEX IF NOT EXISTS `uk_payroll_employee_period` (`employee_id`, `pay_period_start`);
