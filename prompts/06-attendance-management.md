# Prompt: Attendance Management

## Goal
Build `attendance.php` so HR administrators can record daily attendance for active employees, mark absences and lateness, update existing attendance records, and view/filter/paginate attendance history by date range, employee, department, or status. Pagination should match `positions.php` / `departments.php`.

**Depends on:** `prompts/05-employee-management.md` (employees must exist to mark attendance; reuses `includes/list_helpers.php`).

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
- `database/schema.sql`: `attendance` (`employee_id`, `date`, `status ENUM('present','absent','late')`, `check_in_time`, `check_out_time`, `notes`, `UNIQUE uk_employee_date (employee_id, date)`, FK → employees `ON DELETE CASCADE`), plus `employees` and `departments`
- `config/db.php`, `config/session.php`, `includes/*`
- `positions.php` (pagination/filter pattern), `dashboard.php` (reads attendance counts per `?date=` and uses `.status-pill--present/--late/--absent`)
- `ui-registry.md` ("Data Table Card and Status Pills")
- Live DB: MariaDB 10.11.16, with 0 attendance rows.

## Decisions & Assumptions
- **Status values:** stored lowercase in the DB (`present`, `absent`, `late`) and displayed as `Present` / `Absent` / `Late`. Strict allow-list on input.
- **Upsert:** `INSERT INTO attendance (...) VALUES (...) ON DUPLICATE KEY UPDATE status = VALUES(status), check_in_time = VALUES(check_in_time), check_out_time = VALUES(check_out_time), notes = VALUES(notes)`, relying on the existing `uk_employee_date` key. Re-submitting a date updates rows and never duplicates them. The bulk save runs inside a single transaction, rolled back on any error.
- **Marking sheet scope:** lists **all active employees** for the selected date. It can be narrowed by a department filter (not paginated, so the whole day can be submitted at once). Existing records for that date pre-fill each row.
- **Unmarked rows are skipped.** Rows with no status chosen are not written, so a partial sheet doesn't create false "absent" records. A **"Mark all Present"** helper button fills the unmarked rows client-side.
- **Times:** `check_in_time` / `check_out_time` are optional `HH:MM` for `present`/`late`. For `absent`, both are forced to `NULL`. If both are given, check-out must be later than check-in.
- **Notes:** optional, ≤ 255 chars, trimmed. Empty becomes `NULL`.
- **Date rules:** valid `Y-m-d` (round-trip validated), no future dates, default today. Marking date param: `date`.
- **Editing a single record:** the history table has an **Edit** action that opens a modal (status, times, notes) for that record (`action=update`, by `attendance_id`). Employee and date are shown read-only. Re-submitting the marking sheet for that date also updates records.
- **No delete** of attendance records (not requested).
- **History filters (GET):** `from`, `to` (a specific date = same from/to), `employee_id`, `department_id`, `status`, `per_page` ∈ `[5,10,25,50]` (default 10), `page` clamped. Default view: the last 30 days. If `from > to`, swap them. Order: `a.date DESC, e.last_name, e.first_name`.
- The history employee dropdown lists **all** employees (including inactive), so past records stay searchable.
- Marking-sheet and history params are kept distinct (`date`, `mark_department_id` vs the history params), and every redirect/pagination URL preserves both sets.
- Bulk POST shape: `entries[<employee_id>][status|check_in|check_out|notes]`. Employee IDs are validated against the active-employee list loaded server-side, and unknown or inactive IDs are rejected.

## Files Likely to Change
- `attendance.php` (new)
- `includes/list_helpers.php` (reuse; created in prompt 05)
- `assets/css/style.css` (small additions: marking-sheet status toggle colours and row spacing)
- `ui-registry.md` (imprint pass)

## Implementation Requirements
- **Page header:** eyebrow "Time & attendance" (`fa-calendar-check`), title "Attendance", subtitle, and a link to the dashboard for that date (`dashboard.php?date=...`).
- **Summary strip** for the selected marking date: counts of Present / Late / Absent / Not marked (active employees), computed by prepared queries and shown with `.tabular-num`.
- **Section 1: Daily attendance sheet**
  - GET form at the top: date input (`max` = today) and department select. Changing either reloads the sheet.
  - POST form (`action=save_day`, hidden `date`, CSRF). Table columns: Employee (name + code), Department, Status (Bootstrap `btn-check` radio group: Present / Late / Absent), Check-in (`type="time"`), Check-out (`type="time"`), Notes.
  - When **Absent** is selected, the time inputs are disabled via JS. The server enforces this too.
  - Footer: "Mark all Present" (helper) and "Save attendance" (primary).
  - Flash after save, e.g. "Attendance saved for Nov 29, 2026: 5 new, 3 updated, 2 skipped." Counts come from the `rowCount()` of the upsert (1 = insert, 2 = update, 0 = unchanged → count as updated/unchanged).
  - Validation errors (bad time, check-out before check-in, notes too long) re-render the sheet with the submitted values, a top error alert listing affected employees, and per-row `is-invalid` styling. Nothing is saved if any row is invalid.
  - Empty state if there are no active employees: show a CTA linking to `employees.php`.
- **Section 2: Attendance history**
  - Filter bar (from, to, employee, department, status) plus a Reset link. List card with a count subtitle.
  - Query: `attendance a JOIN employees e LEFT JOIN departments d` with `COUNT(*)` + `LIMIT/OFFSET` (`PDO::PARAM_INT`).
  - Columns: Date (`M j, Y`, `.tabular-num`), Employee (name + code), Department, Status pill, Check-in, Check-out, Notes (truncated with a `title` attribute), and an Edit action.
  - Pagination footer identical to `positions.php` ("Showing X–Y of Z", rows-per-page select, windowed `.pagination`).
  - Empty states: "No attendance recorded yet" vs "No records match your filters".
- **Edit modal (`action=update`):** validates `attendance_id` exists, status allow-list, times, and notes. Prepared `UPDATE`. Reopens with an error on failure. PRG redirect with a flash on success.
- All DB failures: `error_log()` the details and show a generic user-facing error. Use `rollBack()` if inside a transaction.

## UI Reference & Visual Direction
- Shared design system: white cards, `#E2E8F0` borders, 8px radius, `#3730A3` primary actions, and `.tabular-num` for dates, times, and counts.
- Semantic pills (existing): `Present` → `.status-pill--present` (green), `Late` → `.status-pill--late` (amber), `Absent` → `.status-pill--absent` (rose).
- Marking toggles: `btn-check` + `btn-outline-success` / `btn-outline-warning` / `btn-outline-danger`, `btn-group-sm`, with visible labels (not icon-only) and `role="group"` + an `aria-label` naming the employee.
- The sheet sits above the history. Each is its own `.dashboard-activity.card`.
- Responsive: both tables live in `.table-responsive`. The filter bar wraps (`row g-2`, `col-12 col-sm-6 col-lg-*`). No page-level horizontal overflow at 320–375px.
- Accessibility: every input labelled (visually-hidden labels in table rows reference the employee name), focus rings preserved, errors in `role="alert"`.
- Inspiration: the AGENTS.md UI reference prompt ("Present/Absent/Late status badges, tabular numerals, accessible forms").

## Security Requirements
- PDO prepared statements for every read, insert, and update. Integer binding for `LIMIT/OFFSET`.
- CSRF validation on `save_day` and `update`.
- Allow-lists: status (`present|absent|late`), `action`, `per_page`. Strict date (`Y-m-d`) and time (`H:i`) validation. Positive-integer ID checks.
- `app_escape()` on all output and attributes. `includes/auth_check.php` guard.

## Acceptance Criteria
- [ ] Marking Present, Late, and Absent for a date saves the correct status/times/notes. Absent rows store NULL times.
- [ ] Re-submitting the same date updates existing rows (no duplicates, no unique-key errors). The flash reports new/updated/skipped counts.
- [ ] Unmarked employees are not written. Future dates and invalid times are rejected without a partial save.
- [ ] The history Edit modal updates a single record correctly.
- [ ] History filters (date range / single date, employee, department, status) return accurate rows. Pagination and page size preserve the filters.
- [ ] `dashboard.php?date=<date>` Present/Absent/Late counts match what was saved.

## Checks to Run
- `php -l attendance.php`
- Confirm the PDO connection. After the test saves, run `SELECT employee_id, date, COUNT(*) FROM attendance GROUP BY employee_id, date HAVING COUNT(*) > 1` (expect 0 rows).
- Check the Apache/PHP error log for warnings, notices, or SQL exceptions.
- Edge cases: future date, `date=2026-02-30`, tampered status value, tampered `entries[999999]`, check-out before check-in, an XSS string in notes, `page=-1` / `per_page=7`.

## Manual Test Steps
1. Ensure at least 3 active employees exist (via `employees.php`).
2. Open `http://localhost/hrms/attendance.php`. The date defaults to today. Mark one employee Present (09:00), one Late (09:40, note "Traffic"), and one Absent, then click **Save attendance**. Confirm the flash and the history rows.
3. Change the Late employee to Present and save again. Confirm the flash says "updated" and that phpMyAdmin shows one row per employee for that date.
4. In history, click **Edit** on a record, change the status/notes, and save. Confirm the change.
5. Filter history by a single date (from = to), then by employee, then by status. Set rows per page to 5 and paginate, confirming the filters persist.
6. Open `dashboard.php?date=<that date>` and confirm the Present/Late/Absent counts match.
