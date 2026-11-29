# Prompt: HR Dashboard Overview (Complete Summary Cards & Recent Attendance Activity)

## Goal
Finalize `dashboard.php` by preserving the existing authenticated layout, Font Awesome icons, and 5 live summary metric cards (`Total employees`, `Departments`, `Present today`, `Late today`, `Absent today`), and adding the missing **Recent Attendance Activity** table section using the shared design system in `ui-registry.md` and `assets/css/style.css`.

## Skills Read
- `.agents/skills/architect` -- Keep dashboard responsibilities cleanly separated and aligned with `AGENTS.md`.
- `.agents/skills/php-pro` -- Use strict PHP (`declare(strict_types=1)`), PDO queries, and safe null/empty-state handling.
- `.agents/skills/bootstrap-component` -- Use responsive Bootstrap 5 table and card utilities without breaking existing layout.
- `.agents/skills/imprint` -- Match existing `ui-registry.md` patterns and record the new table/status-pill patterns after implementation.
- `.agents/skills/remember` -- Preserve existing session flash messages (`app_take_flash()`) and auth state.
- `.agents/skills/review` -- Verify security, accessibility, responsiveness, and alignment with `AGENTS.md` before moving to the next feature.

## Existing Code / DB Inspected
- `AGENTS.md` -- Requires summary metrics (total employees, total departments, present/absent/late) **plus recent activity**.
- `database/schema.sql` -- Inspected `employees` (`first_name`, `last_name`, `department_id` nullable), `departments` (`name`), and `attendance` (`employee_id`, `date`, `status` enum `'present','absent','late'`, `check_in_time`, `created_at`).
- `config/db.php` -- Shared PDO connection.
- `includes/auth_check.php`, `config/session.php` -- Session guard, `app_current_user()`, `app_take_flash()`, `app_escape()`, and CSRF helpers.
- `includes/header.php`, `includes/sidebar.php`, `includes/footer.php` -- Existing responsive app shell with Font Awesome 6.7.2 icons and offcanvas close affordance (already implemented; do not alter).
- `dashboard.php` -- Already implements auth guard, flash alert, 5 live metric cards with Font Awesome icons, and `Today's snapshot` note; currently missing the recent attendance/activity table.
- `assets/css/style.css` -- Existing design tokens, `.metric-grid`, `.metric-card`, and shell styles.
- `ui-registry.md` -- Existing `HRMS Admin Shell and Login` and `Dashboard Metric Cards` patterns.
- `README.md` -- Current dashboard status and project layout tree.

## Decisions & Assumptions
- **Preserve Existing UI & Icons:** Do **not** alter the existing topbar, dark slate sidebar, Font Awesome icons, 5 summary metric cards, or `Today's snapshot` section in `dashboard.php`, `includes/header.php`, or `includes/sidebar.php`.
- **Attendance Summary Cards:** Continue using `CURRENT_DATE` (`CURDATE()`) for today's `present`, `late`, and `absent` counts, and gracefully show `0` when no records exist.
- **Recent Attendance Activity Table:** Add a lower card section below the existing metric grid/snapshot note showing the latest 8–10 attendance records ordered by `attendance.date DESC, attendance.created_at DESC, attendance.id DESC`.
- **Nullable Department Handling:** Because `employees.department_id` allows `NULL` in `database/schema.sql`, join `departments` with `LEFT JOIN` and display a clear fallback (e.g., `Unassigned`) when no department is assigned.
- **Status Pills:** Map `present`, `late`, and `absent` to semantic status badges (`Present`, `Late`, `Absent`) using accessible text + soft tinted backgrounds matching the existing card tones (green, amber, rose)—never relying on color alone.
- **Empty & Error States:** When `attendance` has 0 rows, render a clean empty-state message inside the card instead of an empty table. If a database query fails, log a generic error (`error_log`) without exposing credentials or SQL details and show a safe alert.

## Files Likely to Change
- `dashboard.php` -- Add the PDO query for recent attendance records (latest 8–10 rows) and render the Recent Attendance Activity card/table below the existing summary section.
- `assets/css/style.css` -- Add minimal, registry-consistent styles for the recent activity card, table header/rows, and semantic status pills (`.status-pill--present`, `.status-pill--late`, `.status-pill--absent`) without modifying existing metric-card or shell styles.
- `ui-registry.md` -- Document the new table and status-pill patterns for reuse in upcoming modules (Employees, Departments, Attendance, Payroll).
- `README.md` -- Update the `dashboard.php` line in the Project layout tree (currently says placeholder) and note recent attendance activity in the dashboard status row.

## Implementation Requirements
- Keep `require_once __DIR__ . '/includes/auth_check.php';` at the top of `dashboard.php` and preserve `app_current_user()` and `app_take_flash()`.
- Keep the existing 5 summary metric cards (`Total employees`, `Departments`, `Present today`, `Late today`, `Absent today`) and their Font Awesome icons (`fa-users`, `fa-building`, `fa-user-check`, `fa-clock`, `fa-user-xmark`) unchanged.
- Query the latest 8–10 attendance records using PDO:
  - `SELECT a.id, a.date, a.status, a.check_in_time, e.first_name, e.last_name, d.name AS department_name`
  - `FROM attendance a`
  - `INNER JOIN employees e ON e.id = a.employee_id`
  - `LEFT JOIN departments d ON d.id = e.department_id`
  - `ORDER BY a.date DESC, a.created_at DESC, a.id DESC`
  - `LIMIT 10`
- Use a prepared statement or integer-bound limit (if parameterized) with no user-controlled SQL.
- Render the **Recent Attendance Activity** section in a white `.card` / custom panel matching `--color-card`, `--color-border`, and `--radius-md` (`8px`):
  - Card header with section title (`Recent attendance`), brief subtitle, and a decorative Font Awesome icon (`aria-hidden="true"`).
  - If `$recentAttendance` is empty, display a clean empty-state block explaining no attendance records have been recorded yet.
  - Otherwise, render a `.table-responsive` table with columns: **Employee**, **Department**, **Date**, **Check-in** (optional/formatted or `—` if `NULL`), and **Status** (semantic pill).
- Escape all dynamic database values (`first_name`, `last_name`, `department_name`, `date`, `status`, `check_in_time`) with `app_escape()`.
- If `assets/css/style.css` is updated, keep CSS additive and bump the stylesheet query version in `dashboard.php` if needed for cache busting.

## UI Reference & Visual Direction
- **Existing Shell & Top Cards:** Unchanged—keep existing `.topbar`, `.app-sidebar`, `.dashboard-heading`, `.metric-grid`, and `.dashboard-note` intact.
- **Recent Activity Card:** White surface (`--color-card`), `1px solid var(--color-border)`, `border-radius: var(--radius-md)` (`8px`), subtle shadow matching `.metric-card`.
- **Table & Typography:** Clean uppercase/muted table headers (`--color-text-light`), comfortable row padding, tabular numerals for dates/times, and `table-responsive` wrapper so narrow mobile viewports (`320px`, `375px`) never overflow the page.
- **Status Pills:**
  - `present` -> soft green tint with dark green text + `Present` label
  - `late` -> soft amber tint with dark amber text + `Late` label
  - `absent` -> soft rose tint with dark rose text + `Absent` label
- **Accessibility:** Proper `<th scope="col">` headers, `aria-labelledby` on the section, decorative icons marked `aria-hidden="true"`, and sufficient text contrast on all status pills.

## Security Requirements
- Enforce `includes/auth_check.php` at the top of `dashboard.php`.
- Use PDO prepared statements / safe static SQL (no raw string interpolation of user input).
- Escape all output with `app_escape()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
- Keep existing POST + CSRF logout form in `includes/header.php` untouched.
- Never expose `PDOException` messages, SQL queries, or DB credentials to the browser or error logs.

## Acceptance Criteria
- [ ] Existing dashboard UI, Font Awesome icons, 5 summary metric cards, sidebar, and mobile header remain visually unchanged.
- [ ] Summary cards accurately reflect database counts (`0` when tables are empty).
- [ ] Recent attendance card displays the latest 8–10 attendance records joined with employee name and department (`Unassigned` if department is `NULL`).
- [ ] Empty `attendance` table renders a clean empty-state message without PHP warnings or broken table markup.
- [ ] Status pills (`Present`, `Late`, `Absent`) are readable, accessible, and consistent with `ui-registry.md`.
- [ ] Page renders cleanly at `320px`, `375px`, tablet, and desktop widths with no horizontal page overflow.
- [ ] `ui-registry.md` and `README.md` are updated to reflect the completed dashboard overview.

## Checks to Run
- Run `C:\xampp\php\php.exe -l dashboard.php` to verify PHP syntax.
- Verify PDO queries against `hrms_db` (both with empty tables and with sample employee/department/attendance rows).
- Check XAMPP Apache/PHP error logs for warnings, notices, or undefined variables.
- Inspect rendered dashboard in browser at desktop (`>=1200px`) and mobile (`320px`/`375px`) widths.

## Manual Test Steps
1. Sign in at `http://localhost/hrms/index.php` and open `http://localhost/hrms/dashboard.php`.
2. Verify all 5 summary cards and their Font Awesome icons match the existing UI and phpMyAdmin counts.
3. With an empty `attendance` table, confirm today's attendance cards show `0` and the Recent Attendance section shows its empty state.
4. Insert sample department, employee, and attendance rows in phpMyAdmin (including an employee with `department_id = NULL` if testing edge cases) and refresh `dashboard.php` to confirm the recent attendance table displays employee name, department, date, and status pill accurately.
5. Resize browser viewport between desktop (`>=1200px`) and mobile (`320px`/`375px`) and confirm the table scrolls cleanly inside `.table-responsive` without breaking page layout.
