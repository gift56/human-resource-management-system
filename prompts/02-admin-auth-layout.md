# Prompt: Admin Login, Logout & Shared Bootstrap Layout

## Goal
Set up the PDO database connection using the supplied project-local .env loader and add config/db.php, config/env.php, and config/session.php. Finish the session-based HR administrator login/logout flow, protected-route guard, and shared Bootstrap 5 layout (header, sidebar, footer, and design tokens) so all authenticated pages share one consistent look throughout the HRMS application.

## Skills Read
- .agents/skills/architect
- .agents/skills/php-pro
- .agents/skills/bootstrap-component
- .agents/skills/imprint
- .agents/skills/remember
- .agents/skills/review

## Existing Code / DB Inspected
- AGENTS.md -- Full project specification and workflow.
- database/schema.sql -- The admins table structure: id (int UNSIGNED PK), username (varchar 50, UNIQUE), password (varchar 255), full_name (varchar 100), is_active (tinyint, default 1), last_login (datetime), created_at (timestamp). No admin rows exist yet -- you will need to seed one during testing.
- Running database -- Verified MariaDB 10.11.16; PDO connection to hrms_db succeeds.
- prompts/01-database-schema.md -- Initial schema design decisions.
- index.php -- An in-progress login form/handler that attempts CSRF validation, prepared login lookup, and redirects, but currently requires the missing database config and has inconsistent flash handling.
- dashboard.php -- An in-progress protected dashboard that requires missing auth/layout includes.
- config/, includes/, and assets/css/ -- No implementation files were present during inspection.
- .env and .gitignore -- A local .env exists and .env* is already ignored; preserve the local file and do not expose its values.

## Decisions & Assumptions
- Single admin role using the admins table only; no role column or multi-permission system for this scope.
- Database connection details will be loaded from allowlisted process environment variables or the project-root .env file. Do not introduce hardcoded credential fallbacks; fail explicitly when required settings are absent.
- Passwords in admins.password are expected to be hashed using PHP's password_hash(). Verification uses password_verify().
- All protected pages will includes/auth_check.php at the top before any HTML output or action handling.
- Session variable names: $_SESSION[admin_id] and $_SESSION[admin_username].
- Session, CSRF, authentication, flash, escaping, and logout helpers will live in config/session.php. Keep helpers HRMS-specific; do not copy unrelated booking/passenger helpers from the supplied sample.
- Use the existing HRMS session fields (admin_id, admin_username) and a single administrator account type.
- CSRF tokens will be generated per session and stored in $_SESSION['_csrf_token'] by the shared session helper.
- Input validation will reject empty or overly long fields before any database query.
- config/db.php returns a configured PDO instance; callers assign the return value.
- Logout is a state-changing operation and must be POST-only with CSRF validation.

## Files Likely to Change
- config/env.php -- allowlisted, project-local .env loader
- config/db.php -- PDO connection using environment settings
- config/session.php -- secure session startup, CSRF, admin identity, flash, escaping, and logout helpers
- .env.example -- documented local database setting names without secrets (if not already present)
- includes/auth_check.php -- Session guard redirect
- includes/header.php -- Top bar with logout and admin badge
- includes/sidebar.php -- Navigation sidebar with active state
- includes/footer.php -- Footer markup
- assets/css/style.css -- Design tokens and component styling
- index.php -- Login form handler and redirect, integrated with shared config/session helpers
- logout.php -- Session teardown and CSRF-validated POST
- dashboard.php -- Integrate the existing protected page with the shared layout and session helpers
- setup_admin.php -- Restrict the existing hardcoded demo-account script to a safe CLI-only admin bootstrap; never create or expose a default password or hash
- .htaccess and config/.htaccess -- Deny web access to the project-local environment file and configuration directory
- ui-registry.md -- Record the approved HRMS shell/login visual patterns for future UI work
## Implementation Requirements

### 1. config/env.php and config/db.php
- Implement the supplied App\Config\Environment loader pattern: read only allowlisted keys from the project-root .env, preserve process environment values, skip blank/comment lines, parse quoted and unquoted values, and throw clear RuntimeException errors for malformed or unreadable files.
- Load only DB_HOST, DB_NAME, DB_USER, and DB_PASS in config/db.php, matching the supplied example. Do not log or display credentials or DSNs.
- Require non-empty host, database name, and username; accept an empty password, but fail explicitly if DB_PASS is unset.
- Return a PDO connection configured with PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, and PDO::ATTR_EMULATE_PREPARES => false, using charset=utf8mb4.
- Do not add fallback constants or overwrite the existing local .env. Keep .env ignored by Git; add a safe .env.example only if needed.
- If PDO connection errors are handled, log only a generic failure message and surface a generic application error; never include connection credentials or a DSN in logs or responses.
- Callers must assign the returned connection (for example, $pdo = require __DIR__ . '/config/db.php';).

### 2. config/session.php
- Adapt the supplied session sample to HRMS rather than copying its booking/passenger-specific functions.
- Implement app_start_session() with strict mode, cookie-only sessions, disabled trans-SID, HttpOnly and SameSite=Lax cookie settings, and secure enabled when HTTPS is active.
- Implement CSRF token creation/validation, admin login with session_regenerate_id(true), typed current-admin retrieval, flash set/take, HTML escaping, and complete logout/session-cookie teardown.
- Use the existing admin_id and admin_username session fields consistently. Revoke/rotate the CSRF token on successful login.
- Restrict flash types to success, danger, and info; escape the message only when rendering it.
- Do not silently tolerate session configuration, cookie, random-token, or session-destruction failures.

### 3. includes/auth_check.php
- Require config/session.php and call app_start_session() if a session is not already active.
- If no valid administrator is logged in, clear invalid auth state and redirect to the project-relative login URL; exit immediately.
- Provide an is_admin_logged_in() helper for other files if needed.
- Do not output any HTML; this file is included before the <!DOCTYPE html> declaration.
### 4. index.php -- Login Page & Handler
- Start the shared session and assign the PDO instance returned by config/db.php.
- Generate/reuse the CSRF token through config/session.php; output it in a hidden form input using the shared escaping helper.
- If the user is already logged in ($_SESSION[admin_id] set), immediately header('Location: dashboard.php'); exit().
- POST handling (form submitted):
  1. Validate username and password are not empty; enforce the schema's username length limit before querying. Do not trim or otherwise mutate the password.
  2. Use a PDO prepared statement to select the matching active administrator (is_active = 1) by username.
  3. Bind the username value, execute, fetch the row.
  4. If a row exists and password_verify($password, $row['password']) is true:
     - Use the shared admin-login helper, which regenerates the session ID and stores the existing HRMS admin session fields.
     - Set a flash welcome message: "Welcome back, {$row['full_name']}!".
     - header('Location: dashboard.php'); exit().
  5. If validation fails or authentication fails, set a flash error message: "Invalid username or password." (never reveal which part failed).
  - After failed POST validation/authentication, use a generic flash message and redirect to the project-relative login page to prevent form resubmission.
- GET rendering:
  - Include includes/header.php (with login title).
  - Include includes/sidebar.php (hidden or minimal for login page -- or omit sidebar entirely and use a centered card).
  - Bootstrap 5 centered card (max-width: 420px) on #F8FAFC:
    - Form with fields username and password.
    - CSRF token hidden input.
    - Submit button: primary style, full width.
    - Below the card, optionally show a flash error/success alert if messages exist in the session.
  - htmlspecialchars() all echoed dynamic values.
  - Footer can be a minimal stub or omitted on the login page.
### 5. logout.php
- Start the shared session, accept POST only, validate the CSRF token using the shared helper, and return HTTP 403 for invalid tokens or HTTP 405 for other methods.
- On success, use the shared logout helper to clear the session, expire its cookie, destroy the session, and redirect to the project-relative login page.
- Include a POST logout form and CSRF token in the shared header.

### 6. Admin bootstrap helper
- Prevent setup_admin.php from running over HTTP; make it a CLI-only helper for creating an admin with a caller-provided username, full name, and password.
- Use config/db.php, validate lengths against the admins schema, hash the password with password_hash(), use a prepared INSERT, handle duplicate usernames explicitly, and never print the password or hash.

### 7. Shared Layout Components

#### assets/css/style.css -- Design Tokens and Component Styles
- Define CSS variables at the root for easy theming:
  :root {
    --color-primary: #3730A3;
    --color-primary-hover: #1E293B;
    --color-secondary: #0F766E;
    --color-canvas: #F8FAFC;
    --color-sidebar: #0F172A;
    --color-card: #FFFFFF;
    --color-border: #E2E8F0;
    --color-text: #0F172A;
    --color-text-light: #64748B;
    --radius-sm: 4px;
    --radius-md: 8px;
  }
- Style the sidebar, top bar, cards, tables, buttons, badges, and form controls to complement Bootstrap 5 while using the design tokens above.
- Status badge classes (reusable):
  - .badge-present { background-color: #D1E7DD; color: #0F766E; }
  - .badge-absent { background-color: #F8D7DA; color: #B00; }
  - .badge-late { background-color: #FFF3CD; color: #856404; }
  - .badge-active { background-color: #D1E7DD; color: #0F766E; }
  - .badge-inactive { background-color: #F8D7DA; color: #B00; }
  - .badge-paid { background-color: #D1E7DD; color: #0F766E; }
  - .badge-pending { background-color: #FFF3CD; color: #856404; }
- Ensure box-sizing: border-box globally, font-family: system-ui, -apple-system, sans-serif, and responsive media queries for max-width 768px (offcanvas sidebar behavior).
#### includes/header.php
- Top bar (bg-dark variant or custom) with color: #FFFFFF.
- Left side: HRMS brand/logo (simple text or icon) using --color-primary.
- Right side: Logged-in admin badge (show Welcome, admin_username if $_SESSION[admin_username] is set) and a Logout link/button.
- On the login page (when no admin session), show the brand only; hide the admin badge and logout.
- Use htmlspecialchars() for any dynamic content.
- Include the sidebar toggle button for mobile offcanvas.
#### includes/sidebar.php
- Fixed sidebar with min-height: 100vh, background-color: #0F172A, height: 100%, width: 250px.
- Brand/logo at top using --color-primary.
- Navigation list (nav ul flex-column) with these links (each using a nav-link):
  1. Dashboard (dashboard.php)
  2. Employees (will be employees.php in later prompts)
  3. Departments (departments.php)
  4. Positions (positions.php)
  5. Attendance (attendance.php)
  6. Payroll (payroll.php)
- Active link: color: #3730A3; background-color: #1E293B (or current active state).
- Sidebar toggler target consistent with the header and Bootstrap 5 offcanvas behavior.
- Use htmlspecialchars() for link texts if any are dynamic.
- On the login page, this sidebar can be omitted or replaced with a minimal version; the main layout will be the centered card only.
#### includes/footer.php
- Bottom footer with small text: "HRMS " . date('Y') . " -- Internal Application".
- Text color: #64748B (or var --color-text-light).
- Centered or left-aligned, padding: 1.5rem 0, background-color: #F8FAFC, border-top: 1px solid #E2E8F0.
- Use htmlspecialchars() if any dynamic part.
### 8. Local environment configuration
The project already has a local .env file. Preserve it and do not print or commit its contents. Document these expected keys in .env.example if that file does not exist:
DB_HOST=localhost
DB_NAME=hrms_db
DB_USER=root
DB_PASS=
- .env is already covered by .gitignore; verify it remains ignored.
- config/db.php must not fall back to hardcoded credentials. Missing required settings must produce an explicit configuration error.
## UI Reference & Visual Direction
- **Login page**: Centered single-column Bootstrap card (max-width: 420px) on --color-canvas (#F8FAFC) background with HRMS brand mark, crisp inputs, clear validation/error alert, and high-contrast primary submit button (--color-primary).
- **App shell** (dashboard and all protected pages):
  - **Sidebar**: Dark slate --color-sidebar (#0F172A) with active link highlighted --color-primary (#3730A3) and hover --color-primary-hover (#1E293B). Collapsible/offcanvas on mobile.
  - **Top bar**: Light --color-card (#FFFFFF) with --color-primary brand accent, logged-in admin badge (e.g., Welcome, John Doe), and Logout button.
  - **Main content**: --color-canvas (#F8FAFC) container with container-fluid.
  - **Cards/panels**: --color-card (#FFFFFF) with --color-border (#E2E8F0) borders and --radius-md (8px) rounding.
  - **Tables**: Tabular numerals (default Bootstrap table), zebra striping optional, hover rows.
  - **Status badges**: Use the .badge-* classes defined in the CSS (e.g., .badge-present, .badge-absent, .badge-late, .badge-active, .badge-inactive, .badge-paid, .badge-pending).
  - **Buttons**: Primary --color-primary (#3730A3), secondary --color-secondary (#0F766E), outline styles for actions.
  - **Typography**: System font stack, headings with slight weight increase, .small text for meta info.
  - **Responsive behavior**: Below 768px, sidebar becomes a hidden offcanvas that toggles via the header toggler; main content width goes to 100%.
  - **Accessibility**: Focus-visible outlines on interactive elements, aria-current=page on active nav link, alt text on any brand icon, sufficient color contrast (verify #3730A3 text on #FFFFFF and on #F8FAFC).
## Security Requirements
- **PDO prepared statements** for all queries involving variables or user input (login authentication, all subsequent feature modules).
- **CSRF token** generation and verification on login (index.php) and logout (logout.php) forms. Use the shared session helper and its $_SESSION['_csrf_token'] value.
- **password_hash() / password_verify()** for authentication against admins.password.
- **htmlspecialchars($val, ENT_QUOTES, 'UTF-8')** on all echoed variables/flash messages/URL values.
- **Session fixation prevention**: session_regenerate_id(true) on successful login; session vars cleared on logout.
- **No sensitive info in logs**: never dump a DSN or credentials; any surfaced PDO connection failure must use a generic message.
- **XSS prevention**: All dynamic values rendered in HTML must be escaped via htmlspecialchars().
## Acceptance Criteria
- [x] Unauthenticated requests to dashboard.php (or any protected route) redirect to index.php.
- [x] Invalid credentials on index.php show a clear error alert "Invalid username or password." without revealing whether the username or password failed.
- [x] Valid admin credentials on index.php create a regenerated session and load dashboard.php inside the shared layout (sidebar, top bar, styling applied).
- [x] Inactive administrator accounts cannot sign in.
- [x] Submitting the Logout POST form with a valid CSRF token destroys the session and redirects to index.php; GET requests do not change session state.
- [x] After logout, protected-page requests (including refresh/back navigation) are re-authorized and redirected; authenticated pages are not served from a stale browser cache.
- [x] .env/process environment values configure the database without hardcoded credential fallbacks; missing settings fail explicitly.
- [x] setup_admin.php refuses web requests and creates no account with a hardcoded/default password.
- [x] PHP error reporting E_ALL shows no warnings or notices in the implemented files (clean open_basedir, proper include paths).
## Checks to Run
- [x] Verify PDO database connection to hrms_db using config/db.php (run a simple SELECT 1 query).
- [x] Check PHP error logs (error_reporting(E_ALL)) for warnings, notices, or fatal errors after each file creation.
- [x] Confirm CSRF token is invalid when submitted with a wrong value on both login and logout forms.
- [x] Verify password_verify() works against a freshly hashed password (test with a known admin row).
- [x] Verify setup_admin.php rejects HTTP access and creates an account only from CLI-supplied values.
- [x] Ensure htmlspecialchars() escaping prevents basic XSS in flash messages and nav links.
## Manual Test Steps
1. Open http://localhost/hrms/dashboard.php while logged out and confirm redirect to index.php.
2. Open http://localhost/hrms/index.php while already logged in and confirm redirect to dashboard.php.
3. Submit invalid credentials on index.php and verify the error alert "Invalid username or password." appears.
4. Create a temporary administrator via the CLI-only setup_admin.php helper using a password supplied through HRMS_ADMIN_PASSWORD; sign in and verify the regenerated session, welcome flash, sidebar, top bar, and styling. Remove the temporary row after testing.
5. Click the Logout button in the top bar and confirm redirect to index.php and session termination.
6. Open http://localhost/hrms/index.php after logout and confirm the login form appears fresh (no stale session data).
7. Test that changing an allowed .env/process environment setting affects the connection without editing config/db.php, and verify missing required settings fail with a clear configuration error.

Dashboard metrics and feature data remain outside this prompt's scope and will be implemented in the dashboard feature prompt.