# Prompt: 01-database-schema.md

## Goal
Design and implement the relational MySQL/MariaDB database schema (hrms_db) for the HR Administrator module of the HRMS application. The schema must support administrators, departments, positions, employees, attendance, and payroll management with proper foreign key relationships, indexes, and engine-compatible DDL for XAMPP's MariaDB. This is the foundational session that all subsequent feature modules (auth, dashboard, employees, departments, positions, attendance, payroll) will depend on.

## Skills Read
- .agents/skills/mysql-schema: Relational schema design, foreign keys, indexes, ERD mapping, and engine-compatible DDL.
- .agents/skills/php-pro: PDO prepared statements, session management considerations for auth.

## Existing Code / DB Inspected
- No existing PHP application code (project is fresh).
- No existing database; will create hrms_db from scratch.
- Reviewed AGENTS.md for feature scope, security rules, and architecture guidance.
- Checked .agents/skills/ for approved skill constraints.
- Verified working directory: c:\xampp\htdocs\hrms (XAMPP with MariaDB).

## Decisions & Assumptions
- Database engine: MariaDB via XAMPP (Apache). DDL must be MariaDB/MySQL-compatible; avoid MySQL 8+ specific syntax if unsupported.
- Admin role: Separate admins table (distinct from employees) for HR administrator authentication. Each admin has a username and password hash.
- Department-Position-Employee hierarchy: Departments contain positions; employees are assigned to one department and one position at hire (can be updated later).
- Attendance tracking: One attendance record per employee per day. Status: present / absent / late. Tracks check-in/out times.
- Payroll structure: Per-employee salary record with basic salary, allowances, deductions, and computed net salary. Pay period is monthly.
- Soft deletes: Employees use a status field ('active','inactive') rather than hard deletes, to preserve historical data. Attendance and payroll records are never deleted (append-only).
- No triggers initially; application-level validation will enforce business rules (foreign key constraints used where supported).
- phpMyAdmin will be used to manually verify the schema and import seed data.

## Files Likely to Change
- database/schema.sql — will be created (or updated) with the full DDL.
- config/db.php — PDO database connection (to be created in later sessions).
- includes/auth_check.php — session guard (to be created in later sessions).
- prompts/02-admin-auth-layout.md — next prompt after schema approval.
- All feature page handlers (Authentication, Dashboard, Employees, Departments, Positions, Attendance, Payroll) will reference these table structures.
## Implementation Requirements

### 1. `admins` table
| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | |
| `username` | VARCHAR(50) | UNIQUE, NOT NULL | Login username |
| `password` | VARCHAR(255) | NOT NULL | `password_hash()` stored hash |
| `full_name` | VARCHAR(100) | NOT NULL | Administrator display name |
| `is_active` | TINYINT(1) | DEFAULT 1 | Account status |
| `last_login` | DATETIME | NULL | |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |

### 2. `departments` table
| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | |
| `name` | VARCHAR(100) | UNIQUE, NOT NULL | Department name (e.g., Engineering, HR, Sales) |
| `description` | TEXT | NULL | Optional description |
| `is_active` | TINYINT(1) | DEFAULT 1 | |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |

### 3. `positions` table
| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | |
| `title` | VARCHAR(100) | NOT NULL | Job title (e.g., Manager, Developer) |
| `department_id` | INT UNSIGNED | FK → departments.id | The department this position belongs to |
| `description` | TEXT | NULL | Optional job description |
| `is_active` | TINYINT(1) | DEFAULT 1 | |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |

### 4. `employees` table
| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | |
| `first_name` | VARCHAR(50) | NOT NULL | |
| `last_name` | VARCHAR(50) | NOT NULL | |
| `email` | VARCHAR(100) | UNIQUE, NOT NULL | Login/contact email |
| `phone` | VARCHAR(20) | NULL | |
| `hire_date` | DATE | NOT NULL | |
| `department_id` | INT UNSIGNED | FK → departments.id | |
| `position_id` | INT UNSIGNED | FK → positions.id | |
| `status` | ENUM('active','inactive') | DEFAULT 'active' | Employment status |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |

### 5. `attendance` table
| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | |
| `employee_id` | INT UNSIGNED | FK → employees.id | |
| `date` | DATE | NOT NULL | Attendance date |
| `status` | ENUM('present','absent','late') | NOT NULL | |
| `check_in_time` | TIME | NULL | |
| `check_out_time` | TIME | NULL | |
| `notes` | TEXT | NULL | e.g., "Medical appointment" |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| **Unique constraint**: UNIQUE KEY `uk_employee_date` (`employee_id`, `date`) — one record per employee per day. |

### 6. `payroll` table
| Column | Type | Constraints | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | PK, AUTO_INCREMENT | |
| `employee_id` | INT UNSIGNED | FK → employees.id | |
| `basic_salary` | DECIMAL(12,2) | NOT NULL, DEFAULT 0.00 | |
| `allowances` | DECIMAL(12,2) | NOT NULL, DEFAULT 0.00 | |
| `deductions` | DECIMAL(12,2) | NOT NULL, DEFAULT 0.00 | |
| `net_salary` | DECIMAL(12,2) | NOT NULL, DEFAULT 0.00 | Computed as basic_salary + allowances - deductions |
| `pay_period_start` | DATE | NOT NULL | First day of pay period |
| `pay_period_end` | DATE | NOT NULL | Last day of pay period |
| `pay_date` | DATE | NOT NULL | Date salary was/will be paid |
| `status` | ENUM('pending','paid') | DEFAULT 'pending' | |
## Indexes & Foreign Keys
- All FK columns use `INT UNSIGNED` and reference the parent PK with `ON DELETE RESTRICT` / `ON UPDATE CASCADE` as appropriate.
- `employees.department_id` → `departments.id` ON DELETE RESTRICT (cannot delete dept with employees).
- `employees.position_id` → `positions.id` ON DELETE SET NULL (position can be reassigned if removed).
- `attendance.employee_id` → `employees.id` ON DELETE CASCADE (if employee removed, attendance records archived).
- `payroll.employee_id` → `employees.id` ON DELETE RESTRICT (payroll records must be preserved).
- Indexes on `email` (unique), `hire_date`, `status`, and `date` (attendance) for query performance.

## Sample ERD Relationships
```departments (1) --- (many) employees
positions (1) --- (many) employees  (position belongs to department)
employees (1) --- (many) attendance
employees (1) --- (many) payroll
```

## Security Requirements (to be enforced in application code)
- PDO prepared statements for all queries (per `.agents/skills/php-pro`).
- `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')` for all dynamic HTML output.
- CSRF token generation and validation on all state-changing forms (to be added in subsequent prompts).
- `password_hash()` for admin passwords; `password_verify()` during login.
- No raw string-concatenated SQL with user input.

## Database Engine Check
- After creating the schema, verify the actual MariaDB/MySQL version via `SELECT VERSION()` or phpMyAdmin, and adjust DDL if any syntax element is unsupported (e.g., `GENERATED ALWAYS AS` virtual columns may vary by MariaDB version; use a computed column stored manually if unsupported).

## Acceptance Criteria
- [ ] `prompts/01-database-schema.md` created with full DDL and all sections populated.
- [ ] `database/schema.sql` generated with CREATE TABLE statements for all 6 tables.
- [ ] All tables use `INT UNSIGNED` PKs with AUTO_INCREMENT.
- [ ] Foreign keys defined with appropriate ON DELETE/ON UPDATE actions.
- [ ] Unique indexes on `admins.username`, `employees.email`, and `attendance(employee_id, date)`.
- [ ] `payroll` table has a `net_salary` column.
- [ ] Schema is valid MariaDB/MySQL DDL (tested via import to phpMyAdmin or `mysql` CLI).
- [ ] No security rule violations (no raw SQL concat, passwords hashed conceptually).

## Checks to Run
- **Database Connection Check**: After `config/db.php` is created, verify PDO connects cleanly to `hrms_db`.
- **PHP Error Log**: Run `error_reporting(E_ALL)` and check XAMPP PHP/PHP error logs for warnings/notices during schema import.
- **SQL Verification**: Import `database/schema.sql` into phpMyAdmin; confirm all 6 tables exist with correct columns and constraints.
- **Edge-Case Check**: Verify that inserting an employee without a valid department_id or position_id respects the foreign key constraint (RESTRICT/SET NULL as defined).
- **Index Verification**: Run `SHOW INDEX FROM table_name` for each table to confirm indexes are present.

## Manual Test Steps
1. Start XAMPP: Open XAMPP Control Panel → Start Apache and MySQL.
2. Verify MariaDB is running: `http://localhost/phpmyadmin/` → Login (no auth if default).
3. Create database `hrms_db` manually in phpMyAdmin if it does not exist.
4. Import `database/schema.sql` via phpMyAdmin "Import" tab.
5. Run: `SELECT * FROM admins LIMIT 1;` (should return empty).
6. Run: `SHOW INDEX FROM employees;` – confirm FK and indexes.
7. Run: `DESCRIBE payroll;` – confirm net_salary column type and properties.
8. Verify attendance unique constraint: Try inserting two records with same `employee_id` and `date` – should fail.
9. Verify foreign key behavior: Try deleting a department with existing employees – should be blocked by RESTRICT.
10. Record the MariaDB version from phpMyAdmin → "Server info" for future DDL compatibility reference.

---
*End of prompt file*
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |