# Human Resource Management System (HRMS)

A web-based HR administration application built with PHP, MySQL/MariaDB, and Bootstrap 5. The project is intended to let an HR administrator manage core employee and organizational records from one responsive interface.

## Current project status

The database schema lays the groundwork for the HRMS modules, but not every module is implemented yet.

| Area | Status |
| --- | --- |
| Administrator login, logout, session protection, CSRF protection | Implemented |
| Shared header, sidebar, footer, and responsive styling | Implemented |
| Dashboard | Protected dashboard with live employee, department, today's attendance summary cards, and recent attendance activity table |
| Employees, departments, positions, attendance, payroll | Database tables exist; management pages are planned |

The dashboard summaries are live database counts, but the employee and organizational tables do not yet have management pages. Do not treat database tables as completed CRUD functionality.

## Requirements

- Windows with [XAMPP](https://www.apachefriends.org/) installed
- Apache and MySQL/MariaDB services from XAMPP
- PHP 8.0 or newer, with PDO MySQL enabled
- A browser and Windows PowerShell

This project was verified locally with PHP 8.4.27 and MariaDB 10.11.16. PHP version numbers in your XAMPP installation may differ.

The pages load Bootstrap 5 styles and scripts from a CDN, so your browser needs internet access to load those assets.

## Project layout

```text
hrms/
├── assets/css/style.css       # HRMS layout and visual styles
├── config/
│   ├── db.php                 # PDO connection
│   ├── env.php                # Allowlisted local .env loader
│   └── session.php            # Session, CSRF, admin, and flash helpers
├── database/schema.sql        # Database tables and relationships
├── includes/                  # Shared auth guard and page layout
├── prompts/                   # Feature implementation prompts
├── .env.example               # Safe list of required environment keys
├── index.php                  # Administrator login
├── dashboard.php              # Protected dashboard with live summaries & recent attendance
├── logout.php                 # CSRF-protected POST logout
└── setup_admin.php            # CLI-only first-admin setup helper
```

## Installation on XAMPP

### 1. Put the project in the web root

Place the project folder here:

```text
C:\xampp\htdocs\hrms
```

The application URL will be:

```text
http://localhost/hrms/
```

If you use a different folder name or XAMPP installation path, adjust the commands and URL below accordingly.

### 2. Start Apache and MySQL

1. Open **XAMPP Control Panel**.
2. Click **Start** beside **Apache**.
3. Click **Start** beside **MySQL**.
4. Confirm both show as running.

If either service fails to start, another application may already be using its port. Resolve the service/port conflict in XAMPP before continuing.

### 3. Create and import the database

Open phpMyAdmin:

```text
http://localhost/phpmyadmin/
```

For a **fresh installation**:

1. Create a database named `hrms_db`. Choose the `utf8mb4` character set/collation if phpMyAdmin asks.
2. Select `hrms_db` in the left-hand database list.
3. Open the **Import** tab.
4. Choose `C:\xampp\htdocs\hrms\database\schema.sql` and run the import.
5. Confirm the `admins`, `departments`, `positions`, `employees`, `attendance`, and `payroll` tables appear.

If `hrms_db` or its tables already contain data, inspect them before importing. Do not drop the database or tables as a routine setup step. If phpMyAdmin reports an import error, read the specific server error and investigate it without deleting existing data.

### 4. Configure the database connection

The project reads these four settings from a local `.env` file in `C:\xampp\htdocs\hrms` or from the PHP process environment:

| Setting | Purpose |
| --- | --- |
| `DB_HOST` | MySQL/MariaDB server hostname |
| `DB_NAME` | Database name; this setup uses `hrms_db` |
| `DB_USER` | MySQL/MariaDB username |
| `DB_PASS` | MySQL/MariaDB password; it may be empty if your local account has no password |

Use `.env.example` as the list of expected keys. If `.env` does not exist yet, create it from the example in PowerShell:

```powershell
Set-Location C:\xampp\htdocs\hrms
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
notepad .env
```

Set values appropriate for your own XAMPP/MySQL installation, save the file, and close Notepad. If `.env` already exists, edit that file without overwriting it. Do not copy `.env` into a public location or commit it to Git. The repository's `.gitignore` excludes it.

The connection uses the default MySQL port; `DB_PORT` is not currently supported by `config/db.php`. Required settings must be provided; the application does not fall back to credentials hardcoded in PHP files.

### 5. Create the first administrator

`setup_admin.php` is a command-line setup tool. **Do not open it as a website**: `http://localhost/hrms/setup_admin.php` is intentionally unavailable.

In PowerShell, run:

```powershell
Set-Location C:\xampp\htdocs\hrms
try {
    $env:HRMS_ADMIN_PASSWORD = Read-Host "Enter a strong password for the new account"
    & C:\xampp\php\php.exe .\setup_admin.php hr.manager "HR Administrator"
    if ($LASTEXITCODE -ne 0) { throw "Admin creation failed. Check the error above." }
} finally {
    Remove-Item Env:\HRMS_ADMIN_PASSWORD -ErrorAction SilentlyContinue
}
```

What these commands do:

- `Read-Host` asks you to choose the password. It is not written into the command itself; standard `Read-Host` displays what you type, so run it in a private terminal.
- `hr.manager` is the username. Replace it with any username you want, up to 50 characters. It must not already exist.
- `"HR Administrator"` is the display name. Replace it with the administrator's name; keep quotes around names containing spaces.
- The setup script validates the inputs, hashes the password with PHP's `password_hash()`, and inserts the account using a prepared SQL statement.
- The `finally` block removes the temporary password environment variable even if account creation fails.

When successful, the script prints `Administrator created successfully.` If it says the username already exists, choose another username or use the existing account.

### 6. Sign in

Open:

```text
http://localhost/hrms/index.php
```

Use the username and password you chose in the previous step. The dashboard is available after successful login. Use the **Log out** button to end the session. Protected pages redirect to the login page when you are signed out.

## Creating an administrator with phpMyAdmin

It is possible to insert an admin row through phpMyAdmin, but the `admins.password` column must contain a PHP-generated `password_hash()` value. Do **not** enter the plain password, use MySQL's `PASSWORD()` function, or paste a password from this README. PHP's `password_verify()` expects a hash produced by PHP's password hashing API.

The recommended approach is the CLI setup helper above: it creates the hash and inserts the row for you. If you choose phpMyAdmin instead, generate the hash locally with PHP, keep it private, and insert that hash into `admins.password` along with a unique username, full name, and `is_active = 1`.

## Verify the setup

- Visit `http://localhost/hrms/index.php`; the login form should load.
- Visit `http://localhost/hrms/dashboard.php` while signed out; it should redirect to the login page.
- Create an administrator with the CLI helper and sign in.
- Submit incorrect credentials; the site should show a generic “Invalid username or password” message.
- Log out; the dashboard should again redirect to the login page.
- In phpMyAdmin, confirm the new admin row exists and that its password column contains a hash rather than the password you entered.

## Troubleshooting

### Apache or MySQL will not start

Check the XAMPP Control Panel messages and logs for a port conflict or service error. Stop or reconfigure the conflicting service before retrying.

### Database connection or missing-setting error

Confirm MySQL is running, `hrms_db` exists, the schema was imported, and the four `.env` values match your local database. Do not paste passwords or the contents of `.env` into an issue or chat.

### `could not find driver` or PDO MySQL errors

Confirm that the PHP used by XAMPP has the `pdo_mysql` extension enabled. The setup command intentionally uses `C:\xampp\php\php.exe`; using a different PHP installation may use different extensions or configuration.

### Schema import fails

Check that `hrms_db` is selected, review the exact MariaDB/MySQL error shown by phpMyAdmin, and compare the server version with the SQL syntax. Preserve existing tables and data while troubleshooting.

### Username already exists

The `admins.username` value must be unique. Run the setup helper with a different username or sign in with the existing account.

### Admin setup URL returns 404

This is expected. The helper is protected from web access and must be run from PowerShell as described above.

### Login is rejected

Check that the username was entered exactly as created and that the account's `is_active` value is enabled. The login page intentionally does not reveal whether the username or password was incorrect.

## Security notes

- Keep `.env` private and out of version control; `.env.example` is only a key-name template.
- Use a unique, strong administrator password. There is no built-in default account or default password.
- Administrator passwords are stored as PHP password hashes, never as plain text.
- Login uses prepared SQL statements, CSRF validation, and session ID renewal after successful authentication.
- Logout is a CSRF-protected POST action; protected pages require an authenticated admin session.
- The configuration directory and `.env` are denied direct web access by the provided Apache access rules.

