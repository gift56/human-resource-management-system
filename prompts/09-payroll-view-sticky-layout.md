# Prompt: Payroll View Action + Sticky Header/Sidebar Layout

## Goal
1. Add a **View** action to each payroll record that opens a read-only payment breakdown (payslip-style) modal.
2. Fix the app shell so the **header stays fixed at the top** and the **desktop sidebar stays in view** (it does not scroll away with long pages). It should scroll internally only if its own content is taller than the screen.

## Skills Read
- `.agents/skills/architect`
- `.agents/skills/bootstrap-component`
- `.agents/skills/imprint`
- `.agents/skills/review`

## Existing Code / DB Inspected
- `payroll.php`: the history row "Actions" column only renders "Mark as Paid" for pending rows and `—` for paid rows. There is no way to view a record's details.
- `assets/css/style.css`:
  - `.topbar` is `position: relative` (scrolls away).
  - `.app-shell` is `display: flex; min-height: calc(100vh - 64px)`.
  - `.app-sidebar` (defined twice, latest at width 270px) is a normal flex item, so on long pages it scrolls off-screen. The user's screenshots show the empty dark sidebar column with no menu after scrolling.
- `includes/header.php`, `includes/sidebar.php` (`offcanvas-md offcanvas-start app-sidebar`): below `md` the sidebar is a Bootstrap offcanvas opened by the header toggle.
- `payroll` table columns: `pay_period_start`, `pay_period_end`, `pay_date`, `created_at`, amounts, `status`.

## Decisions & Assumptions
- **Payroll View modal** (`#viewPayrollModal`), populated from `data-*` attributes on a View icon button (`.btn-icon`, `fa-eye`), the same pattern as Employees View.
  - Header: employee name, code, status pill.
  - Details: department, position, pay month, pay period (`Nov 1 – Nov 30, 2026`), payment date, recorded on.
  - Breakdown table: Basic salary, + Allowances, − Deductions, then a bold **Net salary** total row. All values in `₦`, right-aligned `.tabular-num`.
  - The footer shows **Mark as Paid** for pending records (it opens the existing confirm modal) and Close.
  - Every row gets View. Pending rows also keep their Mark as Paid button.
  - The list query adds `p.pay_period_end`, `p.created_at`, `pos.title AS position_title` (join `positions`).
  - No print/PDF export (not requested).
- **Layout (CSS only, no markup restructuring):**
  - `.topbar`: `position: sticky; top: 0; z-index: 1030` (above page content, below Bootstrap modals at 1055 and offcanvas at 1045).
  - Desktop (`min-width: 768px`): `.app-sidebar` becomes `position: sticky; top: 64px; height: calc(100vh - 64px); align-self: flex-start; overflow-y: auto`. The page body scrolls and the sidebar stays put. A thin, subtle scrollbar appears only if the nav ever exceeds the viewport.
  - Mobile (`< 768px`): unchanged offcanvas behaviour (fixed, full height). Remove the conflicting `min-height: 100vh` only where it fights the offcanvas.
  - Anchor targets and modals unaffected. Add `scroll-padding-top: 64px` on `html` so focused/anchored elements aren't hidden under the sticky header.
- Applies to every page automatically, because they all share `includes/header.php` + `includes/sidebar.php` + `style.css`. Bump the CSS cache version to `v=9` on all pages (dashboard included).

## Files Likely to Change
- `payroll.php`
- `assets/css/style.css`
- `dashboard.php`, `employees.php`, `departments.php`, `positions.php`, `attendance.php` (CSS version bump only)
- `ui-registry.md` (imprint: app shell sticky rules, payslip modal)

## Implementation Requirements
- The View button has `aria-label="View payroll for {name}, {Month YYYY}"` and every `data-*` value is escaped with `app_escape()`.
- The modal uses `textContent` only (no `innerHTML`) when populating from attributes.
- The modal's Mark as Paid hands off to the existing `#markPaidModal` with the same id/label (hide view modal → show confirm modal). The POST + CSRF flow is unchanged.
- The sticky sidebar must not overlap the footer or cause horizontal overflow. The main column still scrolls normally, and wide tables keep their own horizontal scroll.

## UI Reference & Visual Direction
- Payslip modal: `modal-lg`, white card. A definition-list details grid (reuse `.employee-detail-list`) above a compact breakdown table. Light dividers (`--color-border`). The net row sits on an `#EEF2FF` tint with bold indigo-on-white contrast. Paid/Pending pills reuse `.status-pill--paid/--pending`.
- Sticky header keeps its white background and bottom border. A soft shadow is added once the page is scrolled (pure CSS: always `box-shadow: 0 1px 0 var(--color-border)`, no JS).

## Security Requirements
- No new endpoints and no state changes beyond the existing CSRF-protected `mark_paid`.
- All output escaped, auth guard unchanged, prepared statements unchanged.

## Acceptance Criteria
- [ ] Every payroll row has a View button. The modal shows correct employee, period, dates, status, and ₦ breakdown, and net equals basic + allowances − deductions.
- [ ] A pending record's modal offers Mark as Paid, which opens the confirmation and works. A paid record's modal shows no Mark as Paid.
- [ ] On desktop, scrolling a long page keeps the header pinned and the sidebar menu visible.
- [ ] On mobile (<768px) the hamburger/offcanvas works as before, and the header stays pinned.
- [ ] Modals and the offcanvas still appear above the sticky header.

## Checks to Run
- `php -l payroll.php`. Render payroll via the CLI harness with test data and verify the `data-*` attributes and modal markup. Remove test data afterwards.
- Grep that all pages reference `style.css?v=9`.
- Check the Apache/PHP error log.

## Manual Test Steps
1. Open `payroll.php` and click the eye icon on a record. Verify the details and ₦ breakdown. On a pending record, click **Mark as Paid** inside the modal and confirm.
2. On `attendance.php` (a long page), scroll to the bottom. The header stays at the top and the sidebar menu stays visible.
3. Repeat on `employees.php` and `dashboard.php`.
4. Narrow the browser below 768px. The hamburger opens the sidebar drawer, and the header stays pinned while scrolling.
