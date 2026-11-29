# UI Registry

### HRMS Admin Shell and Login

File: `assets/css/style.css`
Last updated: 2026-11-28

| Property         | Class / token                                      |
| ---------------- | -------------------------------------------------- |
| Background       | `--color-canvas` (`#F8FAFC`); cards use `--color-card` |
| Border           | `--color-border` (`#E2E8F0`)                       |
| Border radius    | `--radius-md` (`8px`); compact controls use `--radius-sm` |
| Text — primary   | `--color-text` (`#0F172A`)                         |
| Text — secondary | `--color-text-light` (`#64748B`)                   |
| Spacing          | Bootstrap 5 spacing utilities; shell uses `1.25rem`–`2.5rem` |
| Hover state      | Primary controls use `--color-primary-hover`; sidebar links use a subtle white overlay |
| Shadow           | Bootstrap `shadow-sm` on cards                      |
| Accent usage     | `--color-primary` (`#3730A3`) for primary actions and brand; `--color-secondary` (`#0F766E`) for supporting labels |

**Pattern notes:**
Use the light slate canvas, white surfaces, and restrained indigo/teal accents for HRMS pages. Keep rounded corners consistent at 8px, use visible focus rings for keyboard interaction, and pair status colors with readable text. The dark sidebar uses slate backgrounds, light labels, and an indigo active marker; keep active text light for contrast. The login form is a centered white card with a maximum width of 420px.

### Dashboard Metric Cards

File: `assets/css/style.css`
Last updated: 2026-11-28

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | `--color-card` (`#FFFFFF`)                                  |
| Border           | `--color-border` (`#E2E8F0`)                                |
| Border radius    | `--radius-md` (`8px`)                                       |
| Text — primary   | `--color-text` (`#0F172A`)                                  |
| Text — secondary | `--color-text-light` (`#64748B`)                            |
| Spacing          | Bootstrap 5 grid gap with `1.25rem` card padding            |
| Hover state      | Subtle lift and shadow increase; no interactive affordance  |
| Shadow           | Soft elevated white card                                    |
| Accent usage     | Indigo, teal, green, amber, and rose icon tiles for metric grouping |

**Pattern notes:**
Metric values are actual database counts, shown in a clear hierarchy with a text label and a short description. Use the accent tint for decorative icon tiles rather than as the only status cue. Keep cards equal-height and responsive, with a single column on narrow phones, two columns on wider phones/tablets, and a compact multi-column row on desktop.

### Data Table Card and Status Pills

File: `assets/css/style.css`
Last updated: 2026-11-29

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | `--color-card` (`#FFFFFF`); table header uses `--color-canvas` (`#F8FAFC`) |
| Border           | `--color-border` (`#E2E8F0`)                                |
| Border radius    | `--radius-md` (`8px`) on card; `999px` on `.status-pill`   |
| Text — primary   | `--color-text` (`#0F172A`)                                  |
| Text — secondary | `--color-text-light` (`#64748B`)                            |
| Spacing          | `1.15rem 1.25rem` card header; `0.75rem 1.25rem` / `0.85rem 1.25rem` table cells |
| Hover state      | Bootstrap `.table-hover` row highlight                      |
| Shadow           | Bootstrap `shadow-sm` on `.dashboard-activity.card`         |
| Accent usage     | Semantic tinted `.status-pill--present` (green), `--late` (amber), `--absent` (rose) with high-contrast text |

**Pattern notes:**
Wrap data tables in `.table-responsive` so mobile viewports (`320px`, `375px`) scroll cleanly without page overflow. Use `.tabular-num` for dates, times, and numeric columns, and always include a clean `.dashboard-empty-state` when zero rows exist.

### Summary Strip Tiles

File: `assets/css/style.css` (used in `attendance.php`, `payroll.php`)
Last updated: 2026-11-29

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | `--color-card` (`#FFFFFF`)                                  |
| Border           | `--color-border` with a 4px semantic left border (`.summary-tile--green/amber/rose/slate/indigo/teal`) |
| Border radius    | `--radius-md` (`8px`)                                       |
| Text — primary   | `--color-text`, `1.45rem` / 700, `.tabular-num`              |
| Text — secondary | `--color-text-light`, `0.76rem` uppercase label             |
| Spacing          | `0.85rem 1rem` padding; `0.75rem` grid gap; 2 columns mobile, 4 from `md` |
| Hover state      | None (informational)                                        |
| Shadow           | None                                                        |
| Accent usage     | Left border colour only; the label always names the metric |

**Pattern notes:**
Use for compact per-page totals above a list card. It is lighter than dashboard metric cards and needs no icon tiles.

### Attendance Marking Toggles

File: `attendance.php`
Last updated: 2026-11-29

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | Bootstrap `btn-check` + `btn-outline-success` / `-warning` / `-danger` in `btn-group-sm` |
| Border           | Bootstrap outline button borders                            |
| Border radius    | Bootstrap group radius                                      |
| Text — primary   | Visible text labels (Present / Late / Absent), not icon-only |
| Spacing          | Table cell padding from `.dashboard-table`                  |
| Hover state      | Bootstrap outline hover/checked fill                        |
| Accent usage     | Green present, amber late, rose absent, matching `.status-pill--*`; invalid rows tinted `#FFF1F2` |

**Pattern notes:**
Each group has `role="group"` and an `aria-label` naming the employee. Row inputs use visually-hidden labels. Choosing Absent disables the time inputs.

### Payroll Net Preview and Payment Pills

File: `assets/css/style.css`, `payroll.php`
Last updated: 2026-11-29

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | `.net-preview` `#EEF2FF` (indigo tint); `--negative` `#FFF1F2` |
| Border           | `#C7D2FE`; negative `#FECDD3`                                |
| Border radius    | `--radius-md` (`8px`)                                       |
| Text — primary   | `1.6rem` / 700 tabular value; negative uses `#9F1239`        |
| Text — secondary | Indigo uppercase label + light hint                        |
| Spacing          | `1rem 1.25rem`                                              |
| Accent usage     | `.status-pill--paid` teal (`#CCFBF1` / `#115E59`), `.status-pill--pending` amber (`#FEF3C7` / `#92400E`) |

**Pattern notes:**
The preview is for UX only; the server computes net. Currency columns are right-aligned `.tabular-num` with net in bold, and no currency symbol is hard-coded. Employee status pills reuse `--present` (Active) and `--neutral` (Inactive).

### Filter Bar, Active-Filter Chips, and Control Sizes

File: `assets/css/style.css`, `includes/list_helpers.php` (used on all list pages)
Last updated: 2026-11-29

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | `form.filter-bar` on `bg-light-subtle`; chips row `--color-card`; chips `#EEF2FF` |
| Border           | Chips `1px solid #C7D2FE` (hover `--color-primary`)         |
| Border radius    | Controls `--radius-md`; chips and `.filter-count` `999px`  |
| Text — primary   | Chips `--color-primary`, `0.8rem` / 600                     |
| Text — secondary | `.filter-chips-label` `--color-text-light` `0.78rem`        |
| Spacing          | Filter controls min-height `42px`; `.btn` `0.5rem 1rem`; `.btn-sm` `0.45rem 0.9rem` (min `38px`); `.btn-icon` `36px` square |
| Hover state      | Chip background `#E0E7FF`; focus ring `2px solid --color-primary` |
| Accent usage     | Primary "Apply filters" (`fa-sliders`), outline "Clear all" (`fa-xmark`) |

**Pattern notes:**
Build filter bars with `list_render_filter_actions()`, `list_render_filter_chips()`, `list_render_filter_count()` and include `list_render_filter_script()` once per page. Selects and complete date/month inputs auto-apply, and search auto-applies after a 400ms pause (≥2 characters or empty). Each chip is a link that removes one filter and resets to page 1. Keep visible labels above every filter control. Use `.btn-icon` for icon-only row actions, always with an `aria-label`.

### Auto-assigned Employee Code

File: `employees.php`, `assets/css/style.css`
Last updated: 2026-11-29

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | `.auto-code-note` `#F8FAFF`; `.employee-code-badge` `#EEF2FF` |
| Border           | Note `1px dashed #C7D2FE`                                    |
| Border radius    | Note `--radius-md`; badge `999px`                           |
| Text — primary   | Badge `--color-primary` `0.8rem` / 700 tabular              |
| Accent usage     | Indigo icon in note; badge sits beside the Edit modal title |

**Pattern notes:**
System-generated identifiers are never shown as editable inputs. Preview the next value in a dashed note on create, and show the permanent value as a read-only badge on edit. Currency: payroll amounts are prefixed with `₦` (`PAYROLL_CURRENCY_SYMBOL`), including `input-group-text` prefixes on amount inputs.

### Sticky App Shell and Payslip Modal

File: `assets/css/style.css`, `payroll.php`
Last updated: 2026-11-29

| Property         | Class / token                                               |
| ---------------- | ----------------------------------------------------------- |
| Background       | `.topbar` `--color-card`; `.payslip-net` row `#EEF2FF`       |
| Border           | `.topbar` `box-shadow: 0 1px 0 --color-border`; `.payslip-table` `1px --color-border` |
| Border radius    | `.payslip-table` `--radius-md`                              |
| Text — primary   | Net row `--color-primary` `1.05rem` / 700 tabular           |
| Text — secondary | Breakdown labels `--color-text-light` / 600 with `+` / `−` signs |
| Spacing          | Payslip cells `0.75rem 1rem`                                |
| Accent usage     | Status pill beside the employee name; Mark as Paid (success) only for pending |

**Pattern notes:**
The header is `position: sticky; top: 0; z-index: 1030`. On `md+` the sidebar is sticky at `top: 64px` with `height: calc(100vh - 64px)` and its own thin scrollbar. Below `md` it stays a Bootstrap offcanvas. `html { scroll-padding-top: 64px }` keeps anchored and focused content clear of the header. Detail ("view") modals reuse `.employee-avatar` + `.employee-detail-list` and are populated with `textContent` from escaped `data-*` attributes. Actions that change state hand off to the existing CSRF confirmation modal.
