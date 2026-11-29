# Prompt: Department & Position Modal CRUD, Full-Width Tables, Footer Page Size, and Seed Data

## Goal
Refactor `departments.php` and `positions.php` to use full-width tables with modal-based Create/Edit/Delete/View workflows, compact icon action buttons, a footer-mounted "Rows per page" selector, and create a SQL seed file in `database/` to populate sample departments and positions for testing pagination and filtering.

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
- `departments.php`
- `positions.php`
- `database/schema.sql` (`departments`, `positions`, `employees` foreign keys: `employees.department_id` uses `ON DELETE RESTRICT`, `positions.department_id` and `employees.position_id` use `ON DELETE SET NULL`)

## Decisions & Assumptions
- Replace the side-by-side `col-lg-4` + `col-lg-8` layout with a full-width table card and trigger Create via a primary button (`New Department` / `New Position`) opening a Bootstrap 5 modal.
- Updating a department's name in `departments.php` automatically reflects in `positions.php` because `positions.department_id` joins `departments.id`.
- Deleting a department with assigned employees is blocked by the `employees.department_id` `ON DELETE RESTRICT` constraint; handle this gracefully with a clear error message instead of an unhandled SQL exception.
- Deleting a position sets `employees.position_id` to `NULL` (`ON DELETE SET NULL`); inform the admin in the delete confirmation modal.
- Place the **Rows per page** selector in the table footer alongside `"Showing X–Y of Z"` using a small GET form that preserves active `q` / `department_id` filters and resets to `page=1`.

## Files Likely to Change
- `departments.php`
- `positions.php`
- `database/seed_departments_positions.sql` (new)

## Implementation Requirements
- **`departments.php`:**
  - Full-width table card (`col-12`).
  - Header action button **New Department** opening `#createDepartmentModal`.
  - Support `POST action=create`, `action=update`, and `action=delete` with CSRF validation, input validation, duplicate-name handling, and PRG flash redirects.
  - Row **Actions** column with compact icon buttons (`aria-label` + `title` tooltip):
    - View Details / Staff (`fa-regular fa-eye`) -> `#departmentDetailsModal`
    - Edit (`fa-regular fa-pen-to-square`) -> `#editDepartmentModal`
    - Delete (`fa-regular fa-trash-can`) -> `#deleteDepartmentModal`
  - Top filter bar contains only search (`q`), **Filter**, and **Reset**.
  - Table footer contains `"Showing X–Y of Z"`, the **Rows per page** (`per_page`: `5`, `10`, `25`, `50`) selector, and pagination links.
  - Auto-reopen the Create or Edit modal if validation fails on POST.
- **`positions.php`:**
  - Full-width table card (`col-12`).
  - Header action button **New Position** opening `#createPositionModal`.
  - Support `POST action=create`, `action=update`, and `action=delete` with CSRF validation and PRG flash redirects.
  - Row **Actions** column with compact icon buttons (`Edit` + `Delete`) opening `#editPositionModal` and `#deletePositionModal`.
  - Top filter bar contains search (`q`), **Department** filter (`department_id`), **Filter**, and **Reset**.
  - Table footer contains `"Showing X–Y of Z"`, the **Rows per page** (`per_page`) selector, and pagination links.
  - Auto-reopen the Create or Edit modal if validation fails on POST.
- **`database/seed_departments_positions.sql`:**
  - MariaDB/MySQL-compatible seed script inserting at least 12 departments (e.g., Human Resources, Software Engineering, Finance, Operations, Marketing, Sales, Customer Support, Product Management, Legal & Compliance, IT Infrastructure, Quality Assurance, Procurement) and 18+ positions linked via department name lookup so it can be imported cleanly in phpMyAdmin without duplicate-key errors.

## UI Reference & Visual Direction
- Match existing HRMS tokens (`#FFFFFF` cards, `#E2E8F0` borders, `#3730A3` primary buttons, `.tabular-num` counts).
- Use `btn-sm` icon buttons (`btn-outline-secondary`, `btn-outline-primary`, `btn-outline-danger`) with accessible `aria-label` and `title` attributes.

## Security Requirements
- PDO prepared statements for all `SELECT`, `INSERT`, `UPDATE`, and `DELETE` queries.
- CSRF token validation (`app_is_valid_csrf_token`) on Create, Update, and Delete POST forms.
- `app_escape()` (`htmlspecialchars`) on all rendered values.
- Session check via `includes/auth_check.php`.

## Acceptance Criteria
- Table occupies the full content width on both `departments.php` and `positions.php`.
- Clicking **New Department** / **New Position** opens the Create modal and creates records reliably.
- Department **View**, **Edit**, and **Delete** icon buttons open their respective modals, update `departments` (and reflect in `positions.php`), and handle delete constraints gracefully.
- Position **Edit** and **Delete** icon buttons work via confirmation/edit modals.
- **Rows per page** appears in the table footer next to `Showing X–Y of Z` and preserves active filters.
- Importing `database/seed_departments_positions.sql` in phpMyAdmin populates departments and positions cleanly.

## Checks to Run
- Run `php -l` on `departments.php` and `positions.php`.
- Test `database/seed_departments_positions.sql` against `hrms_db` (and verify idempotency / row counts).
- Check Apache/PHP error logs for warnings, notices, or SQL exceptions.

## Manual Test Steps
1. Import `database/seed_departments_positions.sql` in phpMyAdmin (or via CLI) and verify departments and positions are populated.
2. Open `departments.php`, verify the full-width table, click **New Department** to create one via modal, edit an existing department via the Edit icon, view its details via the Eye icon, and test deleting an empty department via the Trash icon.
3. Change **Rows per page** in the footer of `departments.php` and `positions.php` and navigate between pages while filtering.
4. Open `positions.php`, confirm edited department names appear on linked positions, create a position via **New Position**, edit it, and test deleting it.
