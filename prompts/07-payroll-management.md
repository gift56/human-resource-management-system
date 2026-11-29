# Prompt: Payroll Management

## Goal
Build `payroll.php` so HR administrators can record employee salary payments for a pay month, calculate net pay (`basic_salary + allowances - deductions`) server-side, reject invalid amounts, mark records as paid, and view/filter/paginate payment history.

**Depends on:** `prompts/05-employee-management.md` (employees + `includes/list_helpers.php`).

## Skills Read
- `.agents/skills/architect`
- `.agents/skills/php-pro`
- `.agents/skills/mysql-schema`
- `.agents/skills/bootstrap-component`
- `.agents/skills/imprint`
- `.agents/skills/recover`
- `.agents/skills/remember`
- `.agents/skills/review`

## Existing Code / DB Inspected
- `AGENTS.md`
- `database/schema.sql`: `payroll` (`basic_salary`, `allowances`, `deductions`, `net_salary` as `DECIMAL(12,2)`, `pay_period_start`, `pay_period_end`, `pay_date`, `status ENUM('pending','paid')`, FK → employees `ON DELETE RESTRICT`, **no uniqueness on period**), plus `employees` and `positions`
- Live DB: MariaDB 10.11.16. `positions` has **no `base_salary` column** (`positions.php` detects it via `SHOW COLUMNS`). `payroll` has 0 rows. PHP 8.4, 64-bit ints.
- `positions.php` (pagination/filter/modal pattern), `config/session.php`, `includes/*`, `ui-registry.md`

## Decisions & Assumptions
- **Pay period = calendar month.** The form uses `<input type="month" name="pay_month">` (`YYYY-MM`). The server derives `pay_period_start` = first day and `pay_period_end` = last day of that month.
- **One payroll record per employee per month**, enforced at the DB level with a re-runnable migration: `ALTER TABLE payroll ADD UNIQUE INDEX IF NOT EXISTS uk_payroll_employee_period (employee_id, pay_period_start)` (the table is empty, so this is safe). Also mirror it in `database/schema.sql`. The app pre-checks and also catches error `1062` with the friendly message "A payroll record for {name} in {Month YYYY} already exists."
- **Money handling:** input must match `^\d{1,10}(\.\d{1,2})?$` (commas stripped first). Amounts are converted to **integer cents** for the calculation (no float maths) and written as `'1234.50'` strings to the DECIMAL columns. Max per field: 9,999,999,999.99 (column limit). Basic salary must be > 0. Allowances and deductions are ≥ 0 and default to 0.
- **Net salary** = basic + allowances − deductions, computed server-side only. **Negative net is rejected** ("Deductions cannot exceed basic salary plus allowances"). Net = 0 is allowed. Any client-sent net value is ignored.
- **Pre-fill basic salary:** if `positions.base_salary` exists, use the employee's position base salary. Otherwise use the employee's most recent payroll `basic_salary`. The admin can always override it. Values are provided per employee option via `data-basic-salary`.
- **Pay date:** a required valid `Y-m-d` date that is not earlier than `pay_period_start`. Future dates are allowed (scheduled payment).
- **Status:** new records default to `pending`, or the admin can choose `paid` on creation. A **"Mark as Paid"** action (POST + CSRF + confirm) switches pending → paid. Paid records are final (no revert).
- **No edit/delete** of payroll records in this session (not requested). Noted as a possible follow-up.
- **Employees selectable:** active employees only. History shows all employees.
- **Currency:** no hard-coded symbol. Amounts render with `number_format($x, 2)` in `.tabular-num`, right-aligned.
- JS stays inline in `payroll.php` (consistent with the other pages). No `assets/js/payroll.js`.

## Files Likely to Change
- `database/migrations/07_payroll_unique_period.sql` (new)
- `database/schema.sql` (add `uk_payroll_employee_period`)
- `payroll.php` (new)
- `assets/css/style.css` (net-preview box, `.status-pill--paid` / `--pending` if needed)
- `ui-registry.md` (imprint pass)

## Implementation Requirements
- **Header:** eyebrow "Compensation" (`fa-wallet`), title "Payroll", and a "Record Payroll" primary button that opens the form modal.
- **Summary strip** for the filtered month (defaults to the current month): total records, total net paid, total net pending, shown with `.tabular-num`.
- **Record payroll modal (`action=create`):**
  - Fields: employee select (shows name, code, department, position), pay month, pay date, basic salary, allowances, deductions, status (Pending/Paid).
  - The **live Net Salary preview** box updates on input. It turns red with an inline warning when negative and is labelled "Preview — calculated on save".
  - Validation errors reopen the modal with the entered values and an alert. Success redirects with a flash like "Payroll recorded for Jane Doe (Nov 2026): net 152,000.00."
  - The insert runs inside a transaction that re-checks the period uniqueness.
- **Mark as Paid (`action=mark_paid`):** validate that `payroll_id` exists and is `pending`. Run `UPDATE ... SET status='paid' WHERE id=:id AND status='pending'`. If 0 rows are affected, show "already paid / not found".
- **Payment history:**
  - Filters (GET): `employee_id`, `pay_month` (`YYYY-MM`, matched on `pay_period_start`), `status`, `per_page` ∈ `[5,10,25,50]`, `page` clamped, plus a Reset link.
  - Query: `payroll p JOIN employees e LEFT JOIN departments d` with `COUNT(*)` + `LIMIT/OFFSET`. Order: `p.pay_period_start DESC, p.pay_date DESC, p.id DESC`.
  - Columns: Employee (name + code), Pay month (`M Y`), Pay date, Basic, Allowances, Deductions, **Net** (bold), Status pill, Action (Mark as Paid for pending rows).
  - Pagination footer identical to `positions.php`. Empty states: "No payroll records yet" / "No records match your filters".
- If there are no active employees, disable "Record Payroll" and link to `employees.php`.
- DB errors: `error_log()` the details, show a generic message to the user, and `rollBack()` inside transactions.

## UI Reference & Visual Direction
- Shared system: white cards, `#E2E8F0` borders, 8px radius, `#3730A3` primary actions.
- Status pills: `Paid` → teal/green (`#0F766E` tint), `Pending` → amber (reuse the `.status-pill--late` tint or add `--pending`). The text label is always present.
- All currency columns are right-aligned with `.tabular-num` so the decimals line up. Net is bold.
- Net preview box: a soft indigo-tinted panel with a large tabular figure, and a red variant for negative values.
- Modal: `modal-lg` with a two-column grid that stacks on mobile. Visible labels, `inputmode="decimal"` on the amount fields.
- Responsive `.table-responsive` and a wrapping filter bar, with no page overflow at 320–375px.

## Security Requirements
- PDO prepared statements everywhere. `LIMIT/OFFSET` bound as integers.
- CSRF on `create` and `mark_paid`.
- Strict validation: amount regex, month `YYYY-MM` (checkdate), date round-trip, status allow-list (`pending|paid`), positive-int IDs, active-employee check.
- `app_escape()` on all output and attributes. `includes/auth_check.php` guard.

## Acceptance Criteria
- [ ] Migration runs cleanly and is re-runnable. The unique `(employee_id, pay_period_start)` index exists.
- [ ] A saved record's `net_salary` exactly equals `basic_salary + allowances - deductions` (verified in SQL).
- [ ] Negative values, a non-numeric value, zero basic, more than 2 decimals, and negative net are each rejected with a clear message and nothing saved.
- [ ] A duplicate employee + month is rejected with a friendly message.
- [ ] Mark as Paid updates the status. A second attempt is handled gracefully.
- [ ] History filters (employee, month, status), page size, and pagination work and persist across navigation.
- [ ] Deleting an employee who has payroll records is blocked with a friendly message on `employees.php` (cross-check with prompt 05).

## Checks to Run
- `php -l payroll.php`
- Run the migration and check `SHOW INDEX FROM payroll`.
- `SELECT id FROM payroll WHERE net_salary <> basic_salary + allowances - deductions` (expect 0 rows).
- Check the Apache/PHP error log.
- Edge cases: `-100`, `abc`, `1e5`, `100.555`, `0`, deductions > earnings, a duplicate month, a tampered `employee_id`, `pay_month=2026-13`, a pay date before the period, an XSS string in the filter.

## Manual Test Steps
1. In phpMyAdmin → `hrms_db` → SQL, run `database/migrations/07_payroll_unique_period.sql`.
2. Open `http://localhost/hrms/payroll.php` and click **Record Payroll**. Pick an employee and month, enter basic 150000, allowances 20000, deductions 18000. Watch the preview show 152,000.00, then save.
3. Confirm the history row and that phpMyAdmin shows `net_salary = 152000.00`.
4. Try deductions 200000 (negative net), basic `-5`, and the same employee + month again. Confirm each error and that no row is added.
5. Click **Mark as Paid** on the record and confirm the pill changes to Paid.
6. Filter by employee, month, and status, set rows per page to 5, and paginate.
7. On `employees.php`, try deleting that employee and confirm it is blocked because payroll exists.
