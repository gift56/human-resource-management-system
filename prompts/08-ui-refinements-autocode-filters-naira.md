# Prompt: UI Refinements: Auto Employee Code, Larger Controls, Modern Filters, Naira Currency

## Goal
Apply the feedback from the first review of the employees, attendance, and payroll pages:
1. The system generates employee codes automatically. The admin no longer types them.
2. Reorder the Add/Edit Employee form so the names come first and Status comes last.
3. Increase the size of buttons, search inputs, and filter dropdowns across all list pages.
4. Replace the plain "Filter" / "Reset" controls with a more modern filter experience.
5. Show all payroll money in Nigerian Naira (₦).

## Skills Read
- `.agents/skills/architect`
- `.agents/skills/php-pro`
- `.agents/skills/bootstrap-component`
- `.agents/skills/imprint`
- `.agents/skills/review`

## Existing Code / DB Inspected
- `employees.php` (create/update validation, `employee_code` input, suggested-code logic, modal field order)
- `attendance.php`, `payroll.php`, `departments.php`, `positions.php` (filter bars: `p-3 border-bottom bg-light-subtle`, `btn-sm` Filter/Reset buttons, `form-*-sm` controls)
- `includes/list_helpers.php` (pagination footer uses `form-select-sm` and `pagination-sm`)
- `assets/css/style.css` (`.btn` radius only; no size overrides), `ui-registry.md`
- `database/migrations/05_add_employee_code.sql` (`uk_employee_code` UNIQUE, NOT NULL)
- Screenshot of the current Add Employee modal (provided by the user)

## Decisions & Assumptions
- **Auto employee code**
  - Format `EMP-0001` (zero-padded to 4 digits, growing naturally past 9999). Generated server-side **at insert time** as `MAX(numeric suffix of EMP-#### codes) + 1`.
  - The insert runs inside a transaction. If a concurrent insert takes the same code (`1062` on `uk_employee_code`), regenerate and retry up to 5 times. Duplicate email still returns its existing friendly error.
  - The code field is **removed from the Add form**. The modal shows a read-only hint instead: "Employee code will be assigned automatically (next: EMP-0001)."
  - In **Edit**, the code is shown read-only (badge in the modal header) and **not posted or updated**. Codes are permanent once assigned.
  - The success flash includes the assigned code, e.g. `Employee "Jane Doe" was registered as EMP-0001.`
  - No schema change: the unique index stays as the integrity guarantee.
- **Form order (Add + Edit):** First Name | Last Name → Email | Phone → Hire Date | Department → Position | Status. Position sits beside Status so they share a row on desktop and stack on mobile.
- **Larger controls (app-wide via CSS, no Bootstrap rebuild):**
  - `.btn-sm` → padding `0.45rem 0.9rem`, font-size `0.875rem`, min-height `38px`.
  - Regular `.btn` → min-height `42px`.
  - Icon-only table action buttons stay compact but grow to `36px` squares (`.btn-icon`) for easier tapping.
  - A new `.filter-bar` class (added to every list page's filter form) enlarges `-sm` inputs, selects, and input-group text inside it to min-height `42px`, font-size `0.9rem`.
  - The pagination footer's rows-per-page select gets min-height `38px`.
- **Modern filter UX (same pattern on all five list pages):**
  - The primary button becomes **"Apply filters"** with a `fa-sliders` icon. The secondary becomes **"Clear all"** with an `fa-xmark` icon, shown only when filters are active.
  - **Dropdowns and date/month inputs auto-apply on change** (submit the form), so most users never need the button. The search field applies on Enter, or after typing stops (400ms debounce, minimum 2 characters or empty). The Apply button stays for keyboard/no-JS users.
  - **Active filter chips** appear under the filter bar, e.g. `Department: Finance ×`, `Status: Active ×`, `Search: "jane" ×`. Each chip is a link that removes just that filter, keeps the others, and resets to page 1. Chip text is escaped.
  - A small **count badge** on the card header ("2 filters active") replaces the "matching filters" wording.
  - The search input gets a leading magnifier icon and a placeholder that says what it searches.
  - Attendance default 30-day range: no chip for the default. An explicit range shows `Dates: Nov 1 – Nov 29, 2026 ×`, and "All dates" also shows a chip.
- **Naira currency:**
  - `payroll_money()` returns `₦` + amount (e.g. `₦152,000.00`), used in table cells, summary tiles, the Mark-as-Paid confirmation, and flash messages.
  - Amount inputs use a Bootstrap `input-group` with a `₦` prefix, and the live preview shows `₦` too (negatives show `-₦…`).
  - Currency is centralised in one constant (`PAYROLL_CURRENCY_SYMBOL = '₦'`) in `payroll.php`. Files are UTF-8, and output is escaped as usual.
- Positions/Departments receive only the filter and size changes. No functional changes there.

## Files Likely to Change
- `employees.php` (auto code, form order, filter UX, icon buttons)
- `attendance.php` (filter UX, sizes)
- `payroll.php` (Naira, filter UX, sizes)
- `departments.php`, `positions.php` (filter bar markup + labels, chips, sizes only)
- `includes/list_helpers.php` (new `list_render_filter_chips()` helper and a shared filter auto-apply script snippet `list_render_filter_script()`)
- `assets/css/style.css` (button/control sizing, `.filter-bar`, `.filter-chip`, `.btn-icon`, `.filter-count`)
- `ui-registry.md` (imprint: filter bar + chips, control sizes)

## Implementation Requirements
- `employees.php` create: stop reading `employee_code` from POST. Validation no longer requires it. Generate it in a transaction with retry and redirect with a flash naming the code.
- `employees.php` update: ignore any posted `employee_code`. The `UPDATE` no longer sets `employee_code`.
- Remove the client-side `data-employee-code` → input mapping. The edit modal header shows the code from the row's data attribute.
- Chips: helper signature `list_render_filter_chips(string $script, array $params, array $chips)`, where each chip is `['label' => 'Department: Finance', 'remove' => ['department_id']]`. Removal URLs are built with `list_url()` minus those keys, without `page`.
- Auto-apply script: attaches to `form.filter-bar`. On `change` of `select`, `input[type=date|month]`, call `form.requestSubmit()`. Debounced submit on search input, with the caret position not relevant after reload. Respect `prefers-reduced-motion` (no animation used anyway).
- Every list page keeps its existing GET parameter names, so bookmarks and pagination keep working.

## UI Reference & Visual Direction
- Filter bar: white-on-canvas strip (`bg-light-subtle`), 42px controls, 8px radius, indigo primary "Apply filters", outline-secondary "Clear all".
- Chips: pill (`999px`), `#EEF2FF` background, `#3730A3` text, `0.8rem`, a × icon with `aria-label="Remove filter: …"`, visible focus ring, and wrapping on mobile.
- Count badge: `badge rounded-pill` indigo tint next to the card title.
- Naira values: right-aligned `.tabular-num`. The `₦` uses the same weight as the number.
- Accessibility: labels stay visible above every filter control. Chips are real links with descriptive `aria-label`s. Auto-submit does not trap focus.

## Security Requirements
- Unchanged guarantees: PDO prepared statements, CSRF on all POSTs, `app_escape()` on all output (including chip labels and removal URLs), `auth_check.php`.
- Employee code is never accepted from the client, so it can't be tampered with.

## Acceptance Criteria
- [ ] Adding an employee without any code field creates `EMP-000N` sequentially. Two quick adds never collide (retry on `1062`).
- [ ] Editing an employee cannot change their code, even with a tampered POST.
- [ ] Add/Edit form order: names first, Status last (beside Position).
- [ ] Buttons, search inputs, and filter dropdowns are visibly larger on all list pages, and tables still fit in `.table-responsive` at 320–375px.
- [ ] "Filter"/"Reset" are replaced by "Apply filters"/"Clear all". Dropdowns/dates auto-apply. Chips show and remove individual filters.
- [ ] All payroll money (table, summary, preview, inputs, flash, confirm modal) shows `₦`.

## Checks to Run
- `php -l` on all changed PHP files.
- CLI-harness requests: create 2 employees (codes increment), a tampered code on create/update (ignored), filters + chip removal URLs on each page, payroll render shows `₦`.
- Check the Apache/PHP error log. Remove test data afterwards.

## Manual Test Steps
1. Open `employees.php` → **Add Employee**. Confirm there's no code input, the names come first and Status last, then save. The flash shows the assigned code (e.g. EMP-0001). Add another and confirm EMP-0002.
2. Edit an employee and confirm the code shows read-only.
3. On each list page, change a dropdown and confirm it applies immediately and a chip appears. Click × on a chip to remove just that filter, then use **Clear all**.
4. Confirm the buttons and filter controls are larger, and resize to mobile width.
5. Open `payroll.php`, record a payroll, and confirm `₦` in the inputs, preview, table, summary, and flash.
