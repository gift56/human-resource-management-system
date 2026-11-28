# Prompt: Dashboard UI Refresh and Live Summary Cards

## Goal
Refresh the authenticated HRMS dashboard to feel modern and premium on desktop and mobile. Add Font Awesome icons, clear live summary cards using existing HRMS data, improve the shared sidebar/navigation and compact mobile header, and make the sidebar's visible X button reliably close its off-canvas drawer.

## Skills Read
- `.agents/skills/bootstrap-component` -- Use existing Bootstrap 5 markup and responsive utilities.
- `.agents/skills/imprint` -- Match the saved HRMS visual patterns and update `ui-registry.md` after the UI changes.
- `.agents/skills/php-pro` -- Use PDO safely for dashboard metrics and preserve strict PHP behavior.
- `.agents/skills/review` -- Review responsive behavior, accessibility, and layout against the approved scope.

## Existing Code / DB Inspected
- `AGENTS.md` -- HRMS product requirements, stack, security standards, and prompt-before-implementation workflow.
- `ui-registry.md` -- Existing HRMS light canvas, white cards, indigo/teal accents, and dark sidebar patterns.
- `dashboard.php` -- Protected dashboard currently shows a welcome message and a generic placeholder card only.
- `includes/header.php` -- Shared header with the mobile menu toggle, admin greeting, and POST logout form.
- `includes/sidebar.php` -- Shared responsive offcanvas navigation and existing close button.
- `includes/auth_check.php` -- Authenticated route guard.
- `assets/css/style.css` -- Existing design tokens and shell styles.
- `config/db.php` and `database/schema.sql` -- PDO configuration and existing employees, departments, and attendance tables.
- User screenshots -- Desktop and 320px-wide mobile screenshots showing insufficient dashboard content, low-contrast sidebar links, a cramped mobile header, and the requested X close affordance.
- `README.md` -- Current documented dashboard status is a placeholder and will need a directly related update.

## Decisions & Assumptions
- “Premium” means a high-contrast dark slate sidebar, light canvas, elevated white cards, and restrained indigo/teal accents consistent with `ui-registry.md`.
- Dashboard cards will show live, database-derived values, not sample/demo numbers:
  - Total employees.
  - Total departments.
  - Present today.
  - Late today.
  - Absent today.
- Attendance counts use the server's current date (`CURDATE()`), matching the database date.
- Keep the dashboard scoped to existing schema data. Do not invent recent activity, payroll summaries, or employee-management pages that are not implemented.
- Font Awesome icons will load from a version-pinned public CDN, consistent with the existing Bootstrap CDN setup.
- At mobile widths, preserve access to the menu and logout without wrapping/clipping the admin greeting; the X, backdrop, and Escape key close the Bootstrap offcanvas.
- Continue using the existing shared header/sidebar/footer; do not build a parallel dashboard-only shell.

## Files Likely to Change
- `dashboard.php` -- Load and render live summary metrics and replace the placeholder with a polished dashboard hierarchy.
- `includes/header.php` -- Improve compact mobile header layout and accessible icon labels while keeping POST+CSRF logout.
- `includes/sidebar.php` -- Improve navigation icon markup, active state, and accessible offcanvas close affordance.
- `assets/css/style.css` -- Add dashboard metric/card styles and refine desktop/mobile sidebar and header styling.
- `README.md` -- Update the current dashboard status to describe live summary cards while retaining the distinction that other feature modules are not implemented.
- `ui-registry.md` -- Record dashboard cards and refined app-shell visual patterns.

## Implementation Requirements
- Keep the existing PHP auth guard at the top of the protected dashboard.
- Query real counts from `employees`, `departments`, and today's `attendance` statuses using PDO. Prefer a small number of aggregate queries; no user-controlled SQL or data.
- Render valid zero values for empty tables. Do not use fake fallback counts. If a database query fails, log a generic error without credentials/SQL details and show an explicit, safe dashboard error state rather than invented metrics or a blank success-shaped panel.
- Use semantic headings and a responsive Bootstrap 5 grid: 1 column on small phones, 2 columns on tablet, and an appropriate multi-column layout on desktop. Cards must remain readable without horizontal scrolling at 320px.
- Give each metric card a Font Awesome icon with an accessible text label; icons are decorative (`aria-hidden="true"`). Do not rely on color alone to convey status.
- Improve visual hierarchy with a concise greeting/title area, metric values, clear labels, light borders, consistent spacing/radius/shadows, and restrained accent colors aligned with `ui-registry.md`.
- Make sidebar items high contrast against the dark background and keep a distinct keyboard-visible focus style and active-page indicator.
- Keep the sidebar collapsed as an offcanvas below the existing `md` breakpoint and persistent at wider viewports.
- Ensure the visible X button has an accessible name and `data-bs-dismiss="offcanvas"` and that the required Bootstrap 5 JavaScript bundle is present. Verify close by X, backdrop, and Escape.
- At narrow widths, prevent the brand, menu button, greeting, and logout control from overlapping or wrapping awkwardly. Keep logout available and accessible; do not weaken its POST method or CSRF token.
- Preserve `htmlspecialchars`/`app_escape` for dynamic values and the existing authentication/CSRF behavior.
- Avoid unrelated work on login or other feature modules.

## UI Reference & Visual Direction
- **Layout:** Existing top bar with compact brand/actions; dark vertical sidebar on desktop; spacious dashboard content with a page heading followed by metric cards.
- **Palette:** Use existing `--color-canvas`, `--color-sidebar`, `--color-primary`, `--color-secondary`, `--color-card`, `--color-border`, `--color-text`, and `--color-text-light`.
- **Cards:** White surface, subtle border/shadow, consistent 8px radius, clear large tabular metric, small uppercase/eyebrow label, and colored icon tile.
- **Sidebar:** Deep slate background, high-contrast light text, subtle hover, and a clear active state with indigo accent.
- **Typography/spacing:** Existing system font stack; strong page and metric hierarchy; comfortable Bootstrap spacing on both mobile and desktop.
- **Responsive behavior:** Validate at 320px mobile, 390px mobile, tablet, and desktop sizes. No content should require horizontal scrolling.
- **Accessibility:** Semantic landmarks, descriptive headings, accessible menu and close controls, visible keyboard focus, sufficient contrast, and decorative icons hidden from assistive technology.
- **Bootstrap reference:** https://getbootstrap.com/docs/5.3/components/offcanvas/

## Security Requirements
- Use the existing authentication guard; dashboard data remains administrator-only.
- Use PDO for database access and avoid raw user-controlled SQL.
- Keep logout as POST with the existing CSRF token.
- Escape dynamic dashboard values and flash messages.
- Do not expose SQL exceptions, credentials, or database connection strings to users or logs.

## Acceptance Criteria
- [ ] Dashboard presents a clear modern hierarchy and database-backed employee, department, and attendance summary cards.
- [ ] Empty tables show accurate zero values; no fake or stale metrics appear.
- [ ] Sidebar labels and icons have strong contrast and a clear active/focus state.
- [ ] The menu opens on mobile and the X, backdrop, and Escape close it.
- [ ] Header controls remain usable and unclipped at 320px and 390px widths.
- [ ] The dashboard displays correctly at mobile, tablet, and desktop widths without horizontal overflow.
- [ ] Existing authentication, greeting, flash alert, and CSRF-protected logout behavior remain intact.
- [ ] README accurately describes the dashboard as containing live summary cards while noting other modules remain planned.
- [ ] `ui-registry.md` captures the final dashboard-card and app-shell patterns.

## Checks to Run
- Run PHP syntax checks on changed PHP files using XAMPP PHP.
- Verify PDO metrics against the running MariaDB schema; include zero-data behavior.
- Run authenticated browser checks at 320px, 390px, tablet, and desktop widths.
- Verify offcanvas open/close via X, backdrop, and Escape; verify logout token remains present.
- Check Apache/PHP logs for warnings and confirm no horizontal overflow or browser console errors.

## Manual Test Steps
1. Sign in at `http://localhost/hrms/index.php` and open the dashboard.
2. Compare employee/department/attendance card values with corresponding phpMyAdmin counts for today's date.
3. Use a fresh/empty database and verify cards show zero rather than placeholder values.
4. Resize to a 320px mobile viewport, open the navigation, and close it with the X, backdrop, and Escape.
5. Test at tablet and desktop widths; confirm the sidebar remains visible and the active Dashboard item is distinguishable.
6. Submit the logout form and verify it still returns to login and blocks dashboard access afterward.
