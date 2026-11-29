# Prompt: Department & Position Search, Filtering, and Pagination

## Goal
Add search/filter controls and server-side pagination with configurable page size to `departments.php` and `positions.php` so HR administrators can filter records and navigate large datasets efficiently.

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
- `database/schema.sql` (`departments`, `positions`, `employees`)
- `assets/css/style.css`

## Decisions & Assumptions
- Use GET parameters (`q`, `department_id` on `positions.php`, `per_page`, `page`) so filtered and paginated views are bookmarkable and work cleanly with browser navigation.
- Validate `per_page` against a strict allowlist (`[5, 10, 25, 50]`, default `10`) and clamp `page` to `1..totalPages` so invalid query values never cause SQL errors or empty out-of-range pages.
- Use `LIMIT :limit OFFSET :offset` with `PDO::PARAM_INT` bindings and a matching `COUNT(*)` query for accurate totals.
- On `departments.php`, scope the assigned-staff modal query to the department IDs rendered on the current page.

## Files Likely to Change
- `departments.php`
- `positions.php`

## Implementation Requirements
- **`departments.php`:**
  - Filter bar above the table with:
    - Search input (`q`) to filter by department name (`d.name LIKE :search`).
    - Page size selector (`per_page`: `5`, `10`, `25`, `50`) that resets to `page=1` on change.
    - Submit/Filter button and a Clear/Reset link when filters are active.
  - Paginated table query using `WHERE` + `GROUP BY` + `LIMIT :limit OFFSET :offset`.
  - Pagination footer showing `"Showing X–Y of Z"` (with `.tabular-num`) and Bootstrap 5 `.pagination` controls preserving `q` and `per_page`.
  - Empty state distinguishes between "No departments yet" and "No departments match your search".
- **`positions.php`:**
  - Filter bar above the table with:
    - Search input (`q`) to filter by position title or department name (`p.title LIKE :search OR d.name LIKE :search`).
    - Department dropdown (`department_id`) to filter positions by a specific department.
    - Page size selector (`per_page`: `5`, `10`, `25`, `50`) that resets to `page=1` on change.
    - Submit/Filter button and a Clear/Reset link when filters are active.
  - Paginated table query using `WHERE` + `GROUP BY` + `LIMIT :limit OFFSET :offset`.
  - Pagination footer showing `"Showing X–Y of Z"` (with `.tabular-num`) and Bootstrap 5 `.pagination` controls preserving `q`, `department_id`, and `per_page`.
  - Empty state distinguishes between "No positions yet" and "No positions match your filters".

## UI Reference & Visual Direction
- Match the existing card header and table styling in `departments.php` and `positions.php` (`#FFFFFF` cards, `#E2E8F0` borders, `#3730A3` primary controls, `.tabular-num` for counts and page numbers).
- Keep the filter bar compact and responsive (wrapping cleanly on mobile without horizontal overflow).

## Security Requirements
- Escape `LIKE` wildcards (`%`, `_`, `\`) in user search terms and bind via PDO prepared statements.
- Bind `LIMIT` and `OFFSET` as `PDO::PARAM_INT`.
- Escape all rendered query values and labels with `app_escape()`.
- Keep existing CSRF token validation and `includes/auth_check.php` session guard intact.

## Acceptance Criteria
- Searching by department name in `departments.php` filters the table and updates the total count and pagination links.
- Searching by position title or department name (and/or selecting a department) in `positions.php` filters the table and updates the total count and pagination links.
- Changing page size (`5`, `10`, `25`, `50`) updates the number of rows per page and resets to page 1.
- Navigating between pages preserves active search/filter parameters and page size.
- Out-of-range or non-numeric `page` / `per_page` values fall back safely without errors.

## Checks to Run
- Run `php -l` on `departments.php` and `positions.php`.
- Verify parameterized `COUNT`, `LIMIT`, `OFFSET`, and `LIKE` queries against `hrms_db`.
- Check Apache/PHP error logs for warnings, notices, or SQL exceptions.

## Manual Test Steps
1. Open `departments.php`, create or ensure multiple departments exist, change "Rows per page" to `5`, and navigate across pages.
2. Search by a partial department name, verify filtered results and pagination count, then click Reset.
3. Open `positions.php`, filter by department and search by keyword, change "Rows per page" to `5`, and navigate across pages while confirming filters stay applied.
