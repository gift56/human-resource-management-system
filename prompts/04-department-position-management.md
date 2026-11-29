# Prompt: Department & Position Management

## Goal
Implement Department Management (`departments.php`) and Position Management (`positions.php`) so HR administrators can create departments, view department details and assigned employee counts/lists, create job positions, and update job titles, descriptions, and salaries.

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
- `database/schema.sql` (`departments`, `positions`, `employees` tables)
- `config/db.php`, `config/session.php`, and `includes/` (`auth_check.php`, `header.php`, `sidebar.php`, `footer.php`)
- `dashboard.php` and `ui-registry.md`

## Decisions & Assumptions
- Keep department creation/viewing in `departments.php` and position creation/editing/viewing in `positions.php` with clear navigation between both.
- Handle duplicate department names or database constraint errors gracefully with clear user feedback and flash messages.
- Support optional `department_id` assignment on `positions` per `database/schema.sql`, and dynamically support `base_salary` only if the column exists in `positions`.

## Files Likely to Change
- `departments.php`
- `positions.php`

## Implementation Requirements
- `departments.php`:
  - Form to create a new department (`name`, optional `description`) with CSRF protection and required-field validation.
  - Table listing all departments with employee count (`LEFT JOIN employees` + `COUNT(employees.id)`) and a "View Details / Staff" action (Bootstrap modal) showing assigned employees.
- `positions.php`:
  - Form to create a new position (`title`, optional `department_id`, optional `description`, `base_salary` if present in schema) with validation (non-empty title, valid department, valid non-negative salary).
  - Edit functionality (Bootstrap modal) to update existing position title, department, description, and salary (if present).
  - Table listing all positions and how many employees hold each position.

## UI Reference & Visual Direction
- Follow the shared design system (`#FFFFFF` cards, `#E2E8F0` borders, `#3730A3` primary buttons, tabular numbers for counts and salaries).
- Use a two-column split on desktop (`col-lg-4` create form + `col-lg-8` data table) and Bootstrap modals for department details/staff and position editing.

## Security Requirements
- PDO prepared statements for all `SELECT`, `INSERT`, and `UPDATE` operations.
- CSRF token validation on all POST forms.
- `htmlspecialchars()` (`app_escape()`) on all rendered fields.
- Session check via `includes/auth_check.php`.

## Acceptance Criteria
- New departments save to `departments` and appear immediately with accurate employee counts.
- Viewing a department shows its details and assigned employees (or a clear empty state).
- New positions save to `positions`, and editing a position updates its title, department, description, and salary (if present) reliably.
- Invalid/empty submissions show clear validation alerts without crashing.

## Checks to Run
- Verify PHP syntax (`php -l`) on `departments.php` and `positions.php`.
- Verify database connection and SQL queries on `departments` and `positions`.
- Check Apache/PHP error logs for warnings, notices, or SQL exceptions.

## Manual Test Steps
1. Open `departments.php`, create a department (e.g., "Human Resources"), and confirm it appears in the table.
2. View department details/assigned employees and test duplicate department name handling.
3. Open `positions.php`, create a position (e.g., "HR Officer"), edit its title and description, and confirm changes persist after refresh.
