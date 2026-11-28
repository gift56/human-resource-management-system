# Documentation Prompt: HRMS Project and Local Setup Guide

## Goal
Create a root-level `README.md` that explains what the HRMS project is, distinguishes implemented functionality from planned modules, and gives a beginner-friendly, end-to-end XAMPP setup guide. Include explicit database import and `.env` configuration instructions, how to create the first administrator using the CLI-only `setup_admin.php` helper, how to sign in, and how to troubleshoot common setup errors.

The user wrote `READM.md`; use the standard filename `README.md`.

## Skills Read
- `.agents/skills/php-pro` -- Confirm PHP, PDO, session, and secure administrator provisioning behavior from code.

## Existing Code / DB Inspected
- `AGENTS.md` -- Product scope, required PHP/MySQL/XAMPP stack, and security rules.
- `database/schema.sql` -- `admins`, `departments`, `positions`, `employees`, `attendance`, and `payroll` schema.
- `config/env.php` -- Allowlisted local `.env` parsing; process environment values take precedence.
- `config/db.php` -- Database connection reads `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS`; no hardcoded credential fallback or configurable `DB_PORT`.
- `config/session.php` -- Secure cookie-backed sessions, CSRF, administrator session, and flash helpers.
- `index.php`, `dashboard.php`, `logout.php`, `includes/auth_check.php` -- Current login, placeholder dashboard, POST+CSRF logout, and authorization flow.
- `setup_admin.php` -- CLI-only provisioning; username and full name are positional arguments; password is read from `HRMS_ADMIN_PASSWORD`; password is stored using `password_hash()`.
- `.env.example`, `.gitignore`, root `.htaccess`, and `config/.htaccess` -- Safe configuration template, local secret exclusion, and web access restrictions.
- Running local environment -- XAMPP PHP 8.4.27 and MariaDB 10.11.16 were verified; database connection was verified. Do not copy any values from the ignored `.env`.
- `prompts/02-admin-auth-layout.md` -- Auth/layout implementation scope and completed acceptance checks.

## Decisions & Assumptions
- Documentation-only deliverable at the repository root: `README.md`.
- Describe the currently implemented application honestly: administrator login/logout and a placeholder dashboard exist; employees, departments, positions, attendance, and payroll are schema/planned functionality, not completed feature modules.
- Target Windows users running XAMPP, with explicit step-by-step wording and both GUI and command-line actions.
- Include safe defaults only as examples; never disclose or reproduce `.env` contents or any password, database secret, token, or live credential.
- For the database, explain how to create/select `hrms_db` and import `database/schema.sql` in phpMyAdmin on a fresh install. For an existing installation, tell users to inspect tables first and avoid destructive database/table drops or blind re-imports.
- Clearly show that `setup_admin.php` is a terminal command, not a browser page; explain replacing the username argument and quoting a full name with spaces.
- Recommend the CLI helper for account creation. Explain that phpMyAdmin can insert an admin only when the password column receives a PHP `password_hash()` result; never suggest storing a plaintext password.
- Local `.env` values must remain private and the file must remain ignored by Git.

## Files Likely to Change
- `README.md` -- Create complete project overview, installation, initial admin provisioning, usage, troubleshooting, and security notes.

## Implementation Requirements
- Use Markdown headings and an easy-to-follow order: project overview/status, prerequisites, project layout, fresh installation, environment configuration, database setup, start services, create first admin, sign in/out, phpMyAdmin notes, verification, troubleshooting, and security.
- State prerequisites: Windows, XAMPP (Apache, MySQL/MariaDB, phpMyAdmin), PHP 8.0+ (validated here on PHP 8.4.27), a browser, and a terminal.
- Include exact project path examples for `C:\xampp\htdocs\hrms`; include both the filesystem path and browser URL `http://localhost/hrms/`.
- Database setup steps for phpMyAdmin:
  1. Start Apache and MySQL from XAMPP Control Panel.
  2. Open `http://localhost/phpmyadmin/`.
  3. On a fresh setup, create/select database `hrms_db` with `utf8mb4` and import `database/schema.sql`.
  4. Verify the tables are present.
  5. For existing data, inspect first; never recommend dropping tables/database.
- Explain the four supported environment keys (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) using `.env.example` as the template. Do not invent a `DB_PORT` setting; current `config/db.php` DSN does not consume one. Show editing the ignored root `.env` locally, never committing it, and that absent required values cause explicit configuration errors rather than credential fallbacks.
- Give copyable PowerShell commands for creating an admin from the project folder. Use `Read-Host` to prompt for `HRMS_ADMIN_PASSWORD`, invoke `C:\xampp\php\php.exe .\setup_admin.php <username> "<full name>"`, then remove the environment variable. Explain each part, provide a non-default example username, and state that passwords are hashed and not printed.
- Explicitly warn that `http://localhost/hrms/setup_admin.php` is intentionally unavailable: the script runs only under CLI. The example must not use a fixed demo password or assume the username must be `admin`.
- Explain phpMyAdmin account insertion is possible only with a PHP-generated password hash in `admins.password`, and is less beginner-friendly than the CLI helper. Never provide `PASSWORD()` as equivalent or suggest plaintext.
- Document that login is at `http://localhost/hrms/index.php`, active admin credentials are required, logout uses the POST form, and protected pages redirect when logged out.
- Include current feature status: admin auth and shared layout are implemented; the dashboard is placeholder; the other tables/modules are schema foundations for future prompts, not completed CRUD features.
- Add practical troubleshooting for Apache/MySQL service or port conflicts, missing database/credentials, PHP PDO MySQL driver, SQL import, duplicate username, HTTP-vs-CLI setup script use, and invalid login. Avoid logging/revealing sensitive values.
- Keep claims aligned with existing implementation; no images, generated UI, or external dependencies beyond referenced Bootstrap CDN assets need documenting.

## Security Requirements
- Never write or reveal the local `.env` contents.
- Explain `.env` is ignored and should not be committed; use `.env.example` only as a safe key template.
- Never recommend plaintext admin passwords or hardcoded default accounts.
- State that the setup script is CLI-only, validates input lengths, uses a prepared insert, and hashes passwords.
- Do not include an actual secret, token, password, or live database credential in examples.

## Acceptance Criteria
- [ ] Root `README.md` exists and explains the HRMS purpose and implemented-vs-planned status accurately.
- [ ] A new Windows/XAMPP user can follow the steps from service startup through database creation/import, `.env` configuration, admin creation, and browser login.
- [ ] Copyable PowerShell commands use a user-chosen username/password and quote a full name safely.
- [ ] The distinction between CLI-only `setup_admin.php` and browser login is clear.
- [ ] phpMyAdmin account creation caveat correctly requires a PHP password hash and rejects plaintext-password guidance.
- [ ] Environment variable names and supported behavior match the code (`DB_PORT` is not claimed to work).
- [ ] No local secret values are disclosed and existing data is not exposed to destructive setup advice.
- [ ] Troubleshooting and current feature limitations are documented.

## Checks to Run
- Verify all documented paths, setting names, service names, CLI arguments, and browser URLs against the inspected files.
- Confirm README contains no values copied from `.env`.
- Documentation-only change; no PHP/database test is required.

## Manual Test Steps
1. Follow the README in order on a fresh local XAMPP database and confirm it leads to the login page.
2. Verify the PowerShell example uses the provided username and prompt-entered password to create an administrator.
3. Confirm the instructions identify the browser setup-script URL as intentionally unavailable and direct the user to the terminal.
