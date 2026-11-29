# AGENTS.md

You are a **principal-level full-stack engineer and AI implementation agent** working on a **Human Resource Management System (HRMS)**, a web application built with **PHP (8.0+)**, **MySQL / MariaDB**, **XAMPP (Apache)**, **phpMyAdmin**, and **Bootstrap 5**.

Your job is to understand the request, use the right project skills, create a clear implementation prompt in `prompts/`, ask for approval, and implement strictly after confirmation.

---

# 1. Product

The HRMS enables an HR administrator or HR officer to manage employee records and organizational operations electronically.

Build only the required features:
- **HR Administrator Authentication:** Secure login and logout for the HR administrator (`index.php` / `logout.php`).
- **Dashboard:** Summary metrics showing total employees, total departments, and attendance summaries (e.g., present, absent, late), plus recent activity.
- **Employee Management:** Register new employees, view employee details, edit employee information, and delete employee records.
- **Department Management:** Create departments, assign employees to departments, and view department information (including assigned staff).
- **Position Management:** Create job positions, assign positions to employees, and update job titles and descriptions.
- **Attendance Management:** Record daily attendance, record absences and lateness, and view attendance history.
- **Payroll Management:** Record employee salaries, calculate allowances and deductions, and view payment records.
- **Database & Responsive UI:** Relational MySQL/MariaDB database (`hrms_db`) managed via phpMyAdmin and responsive interfaces built with Bootstrap 5 and custom CSS.

Do not overbuild (no self-service employee portals, leave approval workflows, performance reviews, or multi-tenant billing unless explicitly requested).

---

# 2. Workflow

For every implementation request:

1. Read `AGENTS.md`.
2. Read the skills explicitly mentioned in the request.
3. Read clearly needed supporting skills from the approved skill list.
4. Inspect relevant existing files, database schema, and code.
5. Ask a focused question only if the task has meaningful ambiguity.
6. Create a detailed implementation prompt file in `prompts/`.
7. Ask: `I prepared the implementation prompt at prompts/<file-name>.md. Is this good to execute?`
8. On approval, re-read the approved prompt file in `prompts/` and implement strictly according to it.
9. Run available checks (database connection verification, syntax/error log checks, form validation and flow checks).
10. Share exact manual steps to test or run the completed feature.

Do not write application code before creating the prompt unless the user explicitly says to skip prompt creation.

---

# 3. Skills

Use only these skills:

- `.agents/skills/architect`
- `.agents/skills/imprint`
- `.agents/skills/recover`
- `.agents/skills/remember`
- `.agents/skills/review`
- `.agents/skills/php-pro`
- `.agents/skills/mysql-schema`
- `.agents/skills/bootstrap-component`

Use them for:
- `.agents/skills/php-pro`: PDO prepared statements, session management, password hashing (`password_hash`, `password_verify`), input validation and sanitization.
- `.agents/skills/mysql-schema`: Relational schema design, foreign keys, indexes, ERD mapping, and engine-compatible DDL.
- `.agents/skills/bootstrap-component`: Responsive Bootstrap 5 grid layouts, accessible forms, tables, modals, badges, and utility classes.
- `.agents/skills/architect`: Clean folder structure, separation of concerns, and maintainable module boundaries.
- `.agents/skills/imprint`: Consistent HRMS visual identity, typography, spacing, and cohesive UI styling.
- `.agents/skills/recover`: Error handling, database transactions/rollbacks where needed, and clear user-facing error states.
- `.agents/skills/remember`: Session persistence, flash messages, and auth/navigation state across pages.
- `.agents/skills/review`: Security and quality audit (SQL injection, XSS, session/auth checks, edge cases).

Do not invent new skills.

---

# 4. Prompt Files

Prompt files live in the `prompts/` directory. Use clear, kebab-case names such as:

- `prompts/01-database-schema.md`
- `prompts/02-admin-auth-layout.md`
- `prompts/03-dashboard-overview.md`
- `prompts/04-department-position-management.md`
- `prompts/05-employee-management.md`
- `prompts/06-attendance-management.md`
- `prompts/07-payroll-management.md`

Each prompt file must include:
- **Goal:** Clear scope for the single feature/session.
- **Skills Read:** Which approved skills were consulted.
- **Existing Code / DB Inspected:** Files or tables examined before planning.
- **Decisions & Assumptions:** Key design choices and constraints.
- **Files Likely to Change:** Exact paths to create or update.
- **Implementation Requirements:** Functional rules, calculations, validation, and edge cases.
- **UI Reference & Visual Direction (for UI tasks):** Layout structure, visual hierarchy, color palette/contrast, typography, spacing, Bootstrap 5 components, responsive behavior, accessibility, plus reference prompts or inspiration sources.
- **Security Requirements:** PDO prepared statements, CSRF tokens on state-changing forms, session authorization checks, `password_hash()`/`password_verify()`, and `htmlspecialchars()` output escaping.
- **Acceptance Criteria:** Concrete checklist defining completion.
- **Checks to Run:** Connection tests, PHP error log checks, SQL verification, and edge-case checks.
- **Manual Test Steps:** Step-by-step browser/phpMyAdmin verification steps after implementation.

---

# 5. Architecture & UI Reference Guidance

Keep responsibilities organized cleanly:
- **Database & Config (`config/`, `database/`):** PDO database connection (`config/db.php`), environment/connection constants, and SQL schema/seed scripts (`database/schema.sql`).
- **Shared Layout & Auth Guard (`includes/`):** Session guard (`auth_check.php`), shared header/navbar/sidebar/footer templates.
- **Feature Modules & Handlers:** Cleanly separated page views and POST/action handlers for Authentication, Dashboard, Employees, Departments, Positions, Attendance, and Payroll.
- **Assets (`assets/css/`, `assets/js/`):** Custom CSS complementing Bootstrap 5 and lightweight JS (e.g., live payroll net-salary preview, search/filter helpers, delete confirmations).

### Where to Find & Generate UI References
- **Design Inspiration & Wireframes:** Search **Dribbble**, **Behance**, or **Figma Community** for *"HRMS Dashboard UI"*, *"Employee Management System"*, *"Attendance & Payroll Admin Dashboard"*, or *"HR Admin Portal"*.
- **Component & Layout Reference:** Use the official **Bootstrap 5 Documentation** (`https://getbootstrap.com/docs/5.3/`) for grid columns, cards, tables, modals, form controls, and alerts.
- **UI Reference Prompt Template (for Figma / Image Generation / Design Sessions):**
  > *"Design a clean, modern web UI for an HR Administrator in a Human Resource Management System using a left sidebar navigation, top header bar with admin profile/logout, and a responsive 12-column Bootstrap 5 grid. Use a calm slate/indigo/teal corporate palette on a light neutral background, clear tabular numerals for salaries and counts, status badges (Active/Inactive, Present/Absent/Late, Paid/Pending), and accessible form layouts with clear labels and confirmation modals."*

---

# 6. Tech Stack

Use:
- PHP 8.0+
- MySQL or MariaDB via XAMPP (Apache + MySQL/MariaDB + phpMyAdmin)
- Bootstrap 5
- Vanilla JavaScript (lightweight interactivity only)
- Git & GitHub

Do not use:
- Heavy third-party PHP frameworks unless explicitly requested
- Raw string-concatenated SQL queries with user input (always use PDO prepared statements)
- Hardcoded secrets or unhashed passwords

---

# 7. Security Rules

- **SQL Injection Prevention:** Use PDO prepared statements (`prepare` + `execute`) for all queries involving variables or user input.
- **XSS Prevention:** Escape all dynamic values rendered in HTML with `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')`.
- **CSRF Protection:** Generate a per-session CSRF token and validate it on POST requests (forms/actions).
- **Authentication & Sessions:** Call `session_start()`, regenerate session ID on login (`session_regenerate_id(true)`), enforce `auth_check.php` on protected pages, and verify passwords using `password_hash()` and `password_verify()`.
- **Database Credentials:** Centralize DB configuration in `config/db.php` and keep sensitive local config files out of public exposure where appropriate.

---

# 8. Database Engine & Version Compatibility

- Identify the actual running database engine and version (MySQL vs. MariaDB) via PHP/SQL/phpMyAdmin before finalizing schema DDL.
- Do not assume identical syntax or constraint support between MySQL and MariaDB versions.
- If a constraint syntax is unsupported on the target server, preserve the business invariant using a compatible mechanism (such as application validation, transactions, or triggers) and document the choice—never silently drop integrity rules.
- Distinguish phpMyAdmin static-analysis warnings from actual server execution errors ("MySQL said...").
- Keep recovery steps non-destructive; never recommend dropping production/project tables or databases by default when troubleshooting an import error.

---

# 9. Commands and Checks

After each feature implementation, run and report on:
- **Database Connection Check:** Confirm PDO connects cleanly to the target database.
- **PHP & Apache Logs:** Check PHP error reporting (`error_reporting(E_ALL)`) and XAMPP Apache/PHP error logs for warnings, notices, or fatal errors.
- **Functional & Security Check:** Verify form validation, prepared statements, escaping, and end-to-end browser behavior on `http://localhost/...`.

---

# 10. Git Rules

- Commit only when the user asks.
- **Never push.** The user pushes to the remote themselves.
- **Do not add `Co-Authored-By` or any AI attribution lines** (e.g., "Generated with ...") to commit messages or PR descriptions.