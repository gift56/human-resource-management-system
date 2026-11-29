# Prompt: Employee Management (CRUD)

## Goal
Build `employees.php` so HR administrators can register new employees, view full employee details, edit employee information (including department and position assignments), delete employee records, and search/filter/paginate the employee list — matching the modal CRUD + pagination pattern already used in `positions.php` and `departments.php`.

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
- `database/schema.sql` (`employees`, `departments`, `positions`, `attendance`, `payroll`)
- `config/db.php`, `config/session.php` (`app_csrf_token`, `app_is_valid_csrf_token`, `app_set_flash`, `app_take_flash`, `app_escape`)
- `includes/auth_check.php`, `includes/header.php`, `includes/sidebar.php` (already links `employees.php`), `includes/footer.php`
- `positions.php` (filter bar, `escape_like_term`, `pagination_window`, URL builder, modal reopen-on-error pattern, delete confirmation modal)
- `prompts/04b-department-position-pagination-filter.md`
- `ui-registry.md`, `assets/css/style.css`
- Live DB: **MariaDB 10.11.16**, `hrms_db` has 12 departments, 0 employees, 0 attendance rows.

## Decisions & Assumptions
- **`employee_code` does not exist in the schema.** Add it via a non-destructive, re-runnable migration:
  - `ADD COLUMN IF NOT EXISTS employee_code VARCHAR(20) NULL AFTER id`
  - Backfill any existing rows: `UPDATE employees SET employee_code = CONCAT('EMP-', LPAD(id, 4, '0')) WHERE employee_code IS NULL`
  - `MODIFY employee_code VARCHAR(20) NOT NULL`
  - `ADD UNIQUE INDEX IF NOT EXISTS uk_employee_code (employee_code)`
  - (`IF NOT EXISTS` on columns/indexes is supported on MariaDB 10.11.) Also update `database/schema.sql` so fresh installs include the column.
- **Code format:** `^[A-Z0-9-]{2,20}$`, input trimmed and upper-cased. The Add modal pre-fills a suggested next code (`EMP-` + zero-padded `MAX(id)+1`), and the admin can edit it. Uniqueness is enforced by the DB unique index, with a friendly error (catch SQLSTATE `23000` / driver code `1062` and identify whether the clash was on code or email).
- **Department and position are required in the app**, even though the columns are nullable (as the request specifies). A selected position must either belong to the selected department or have `department_id IS NULL` (a global position). This is validated server-side. Client-side, the position dropdown is filtered to the chosen department using `data-department-id` attributes.
- **Delete rules (FK-aware):**
  - `payroll` → `ON DELETE RESTRICT`: if the employee has any payroll rows, block the delete with a clear message suggesting the admin set status to *Inactive* instead. Pre-check with `COUNT(*)` and also catch FK error `1451` as a fallback.
  - `attendance` → `ON DELETE CASCADE`: the delete confirmation modal warns how many attendance records will also be removed.
- Status allow-list: `active`, `inactive` (DB values), displayed as `Active` / `Inactive` pills.
- Keep JS inline at the bottom of `employees.php` (same as `positions.php`). **No `assets/js/main.js`** for now.
- New shared helpers go in `includes/list_helpers.php` (`escape_like_term`, `pagination_window`, `build_list_url($page, $params, $targetPage)`), used by `employees.php` and `attendance.php`. `positions.php` and `departments.php` are **not** refactored in this session (noted as a follow-up).

## Files Likely to Change
- `database/migrations/05_add_employee_code.sql` (new)
- `database/schema.sql` (add `employee_code` column + unique key to `employees`)
- `includes/list_helpers.php` (new, shared with attendance)
- `employees.php` (new)
- `assets/css/style.css` (only if a small addition is needed, e.g. an `.status-pill--inactive` alias or detail-modal definition list styling)
- `ui-registry.md` (imprint pass after the UI is built)

## Implementation Requirements
- **Page structure** mirrors `positions.php`: auth guard, flash, a `dashboard-heading` with the "Add Employee" primary button, a list card, a filter bar, the table, a pagination footer, and modals.
- **List query:** `employees e LEFT JOIN departments d LEFT JOIN positions p`. Columns: Code, Name (+ email under it), Department, Position, Hire date (`.tabular-num`), Status pill, Actions (View / Edit / Delete icon buttons with `aria-label`s). Default order: `e.last_name, e.first_name, e.id`.
- **Filters (GET, bookmarkable):** `q` (name / code / email: `CONCAT(first_name,' ',last_name) LIKE`, `employee_code LIKE`, `email LIKE`, with escaped wildcards and `ESCAPE '!'`), `department_id`, `status` (`active|inactive`), `per_page` ∈ `[5,10,25,50]` (default 10), `page` clamped to `1..totalPages`. Include a Reset link when filters are active. Use a `COUNT(*)` query plus `LIMIT/OFFSET` bound as `PDO::PARAM_INT`.
- **Empty states:** show "No employees yet" (with an Add CTA) or "No employees match your filters".
- **Create (`action=create`):** fields `employee_code`, `first_name`, `last_name`, `email`, `phone` (optional), `hire_date`, `department_id`, `position_id`, `status`.
  - Required: all except phone.
  - Lengths: code ≤ 20, names ≤ 50, email ≤ 100 + `filter_var(FILTER_VALIDATE_EMAIL)`, phone ≤ 20 and `^[0-9+()\-\s]*$`.
  - `hire_date` must be a real `Y-m-d` date (`DateTime::createFromFormat` + round-trip check) and not in the future.
  - Department and position must exist, and the position must belong to that department (or be global).
  - On error, reopen the modal with the entered values and an inline alert. On success, PRG redirect with a flash message that preserves the filter params.
- **View details:** a read-only modal populated from `data-*` attributes on the row's View button. It shows code, full name, email (`mailto:`), phone, hire date (formatted `M j, Y`), department, position, status, and created date.
- **Edit (`action=update`):** same validation as create plus a valid existing `employee_id`. Uniqueness checks ignore the employee's own row (rely on the unique index; a duplicate on another row returns a friendly error). Prepared `UPDATE`. The modal is populated from `data-*` attributes and reopens on error.
- **Delete (`action=delete`):** a confirmation modal with the employee name and attendance-cascade note. POST + CSRF. Payroll-restrict check as described above. Flash on success or failure.
- If `departments` is empty, disable the Add button and show a hint linking to `departments.php`.
- Wrap DB work in `try/catch (PDOException)`. Log details with `error_log()` and show a generic `$pageError` to the user (never raw SQL errors).

## UI Reference & Visual Direction
- Reuse existing classes: `.dashboard-heading`, `.page-eyebrow` (icon `fa-users`, eyebrow "People directory"), `.dashboard-activity.card`, the filter bar `p-3 border-bottom bg-light-subtle`, `.table-responsive`, `.tabular-num`, `.dashboard-empty-state`.
- Status pills: `Active` → green (`.status-pill--present` tint), `Inactive` → neutral (`.status-pill--neutral`). Never rely on colour alone; the label is always shown.
- Primary CTA `#3730A3` ("Add Employee"), outline-secondary row actions, `btn-outline-danger` for Delete.
- Add/Edit modals: `modal-lg`, two-column grid (`col-md-6`) that collapses to one column on mobile. Every input has a visible `<label>` and `required` attributes, and errors are announced via `role="alert"`.
- View modal: a definition list (`<dl class="row">`) layout.
- Responsive: the table scrolls inside `.table-responsive` at 320–375px, and the filter bar wraps without horizontal page overflow.
- Inspiration: the AGENTS.md UI reference prompt (slate/indigo/teal, tabular numerals, status badges, confirmation modals).

## Security Requirements
- PDO prepared statements for every query that takes variables. `LIMIT/OFFSET` bound as integers.
- CSRF token on create, update, and delete. An invalid token reopens the relevant modal with an error.
- `app_escape()` (`htmlspecialchars` ENT_QUOTES, UTF-8) on all output, including `data-*` attributes.
- `includes/auth_check.php` as the first include. Strict allow-lists for `status`, `per_page`, and `action`.

## Acceptance Criteria
- [ ] Migration runs cleanly on MariaDB 10.11 and can be re-run without error. `employees.employee_code` exists, is NOT NULL, and is UNIQUE.
- [ ] Creating an employee inserts a row with valid department/position FKs. Duplicate code or email shows a friendly error, not a 500.
- [ ] A position from a different department is rejected server-side.
- [ ] View modal shows accurate data. Edit persists changes to details, status, department, and position.
- [ ] Delete removes the employee (and cascades attendance). An employee with payroll rows is blocked with a clear message.
- [ ] Search, department/status filters, page size, and pagination work together, and params survive page navigation and post-action redirects.
- [ ] Invalid `page`/`per_page`/`status` query values fall back safely.

## Checks to Run
- `php -l employees.php includes/list_helpers.php`
- Run the migration via the PHP CLI/PDO (or phpMyAdmin) and verify with `SHOW CREATE TABLE employees`.
- Confirm the PDO connection to `hrms_db`. Exercise create/update/delete via CLI or browser and verify the rows in SQL.
- Check `C:\xampp\apache\logs\error.log` and PHP error output for warnings/notices.
- Edge cases: duplicate email/code, future hire date, mismatched position, XSS string in a name (`<script>`), a delete with payroll rows (insert a test payroll row, then remove it).

## Manual Test Steps
1. In phpMyAdmin → `hrms_db` → SQL, run `database/migrations/05_add_employee_code.sql`. Confirm `employee_code` appears in the `employees` structure.
2. Open `http://localhost/hrms/employees.php` and click **Add Employee**. Pick a department and confirm the position list narrows. Save and verify the new row appears.
3. Try adding another employee with the same email or code and confirm the inline error.
4. Click **View** and confirm all fields match. Click **Edit**, change department/position/status, save, and confirm the update.
5. Search by part of a name/code/email, filter by department and status, set rows per page to 5, and page through.
6. Delete a test employee via the confirmation modal and confirm the success flash and that the row is removed.
