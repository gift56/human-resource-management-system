# Prompt: Dashboard Date Filter for Attendance Summary Cards

## Goal
Turn the existing `.dashboard-date` display in `dashboard.php` into a functional date filter (`GET ?date=YYYY-MM-DD`) so the HR administrator can view attendance summary cards (`Present`, `Late`, `Absent`) for today, yesterday, or any selected date while preserving the existing UI and icons.

## Skills Read
- `.agents/skills/architect` -- Keep query parameter validation and PDO querying cleanly structured at the top of `dashboard.php`.
- `.agents/skills/php-pro` -- Use strict `DateTimeImmutable` date validation and PDO prepared statements.
- `.agents/skills/bootstrap-component` -- Keep the date control accessible, responsive, and consistent with Bootstrap 5 utilities.
- `.agents/skills/imprint` -- Preserve the existing `.dashboard-date` visual style and `ui-registry.md` tokens.
- `.agents/skills/review` -- Verify invalid date inputs, XSS escaping, and mobile responsiveness.

## Existing Code / DB Inspected
- `dashboard.php` -- Currently renders a static `<div class="dashboard-date">` showing `date('F j, Y')` and queries attendance using `CURRENT_DATE`.
- `assets/css/style.css` -- `.dashboard-date` styling (white card surface, border, `--radius-md`, `--color-primary` calendar icon).
- `database/schema.sql` -- `attendance.date` (`date NOT NULL`, indexed).

## Decisions & Assumptions
- **GET Parameter & Default:** Read `$_GET['date']` (defaulting to server `date('Y-m-d')` when omitted or invalid).
- **Strict Validation:** Validate `Y-m-d` with `DateTimeImmutable::createFromFormat('Y-m-d', $input)` and verify `$dt->format('Y-m-d') === $input`. Invalid values safely fall back to today.
- **Auto-Submit + Reset:** Auto-submit the `GET` form on `<input type="date">` `change` event using lightweight vanilla JS (`this.form.submit()`), and show a compact "Today" link/button next to the date input when viewing a non-today date so the admin can return to today in one click.
- **Dynamic Card Labels:** Keep the 5 metric cards and their Font Awesome icons unchanged. When viewing today, show `Present today` / `Late today` / `Absent today` (`Today`). When viewing another date, show `Present` / `Late` / `Absent` with the formatted selected date (`M j, Y`) in the period badge and description.
- **Recent Attendance Table:** Continue showing the latest 10 attendance entries across departments below the snapshot note.

## Files Likely to Change
- `dashboard.php` -- Parse/validate `$_GET['date']`, convert the attendance summary query to a prepared statement with `:selected_date`, render the functional `.dashboard-date` `<form>` with `<input type="date">` and optional "Today" reset link, and update card/snapshot labels dynamically.
- `assets/css/style.css` -- Style the date input inside `.dashboard-date` seamlessly (borderless, transparent, inheriting font/color, tabular numerals) and style the optional compact "Today" reset link.

## Implementation Requirements
- Keep `require_once __DIR__ . '/includes/auth_check.php';` at the top of `dashboard.php`.
- Validate `$_GET['date']`:
  - `$todayDate = date('Y-m-d');`
  - If `isset($_GET['date']) && is_string($_GET['date'])`, validate strict `Y-m-d`; otherwise use `$todayDate`.
  - Compute `$isToday = ($selectedDate === $todayDate);`.
- Update the metrics query in `dashboard.php` to use `$pdo->prepare(...)` with `:present_date`, `:late_date`, `:absent_date` (or a single `SUM(CASE WHEN ...)` over `attendance WHERE date = :selected_date`) bound to `$selectedDate`.
- Render `<form class="dashboard-date-form" method="get" action="dashboard.php">` containing:
  - `.dashboard-date` wrapper with `<i class="fa-regular fa-calendar" aria-hidden="true"></i>`, `<label for="dashboard-date-input" class="visually-hidden">Filter attendance by date</label>`, and `<input type="date" id="dashboard-date-input" name="date" class="dashboard-date-input" value="<?= app_escape($selectedDate) ?>" onchange="this.form.submit()">`.
  - If `!$isToday`, render `<a href="dashboard.php" class="btn btn-sm btn-outline-secondary dashboard-date-reset">Today</a>`.
- Keep all dynamic output escaped with `app_escape()`.
- Bump `assets/css/style.css?v=5` to `v=6` in `dashboard.php`.

## UI Reference & Visual Direction
- Preserve the exact visual appearance of `.dashboard-date` (white pill/box, subtle border, indigo calendar icon on the left) on desktop and mobile (`320px`, `375px`, tablet, desktop).
- Ensure the date input has a clear `:focus-visible` indicator and does not overflow on narrow viewports.

## Security Requirements
- Enforce `includes/auth_check.php`.
- Strictly validate `$_GET['date']` as `Y-m-d` before binding to PDO prepared statements.
- Escape `$selectedDate` and formatted date strings with `app_escape()`.

## Acceptance Criteria
- [ ] Opening `dashboard.php` with no query parameter defaults to today's date and today's attendance counts.
- [ ] Selecting yesterday or any other date updates `?date=YYYY-MM-DD`, updates the `Present`, `Late`, and `Absent` cards to match that date's database counts, and updates the card/snapshot labels.
- [ ] Passing an invalid `?date=not-a-date` safely falls back to today's date with no PHP warnings or SQL errors.
- [ ] Clicking **Today** (when a non-today date is selected) returns to `dashboard.php` (today's view).
- [ ] Existing icons, 5-card layout, and responsive mobile behavior remain intact.

## Checks to Run
- `C:\xampp\php\php.exe -l dashboard.php`
- Verify prepared PDO metrics query against `hrms_db` for today and a past date.

## Manual Test Steps
1. Open `http://localhost/hrms/dashboard.php` and verify it defaults to today's date.
2. Click the date input in `.dashboard-date`, pick yesterday's date, and verify the page reloads with `?date=YYYY-MM-DD` and updates the attendance cards and labels.
3. Click the **Today** button to return to today's view.
4. Test `http://localhost/hrms/dashboard.php?date=invalid` and confirm it safely falls back to today's date.
