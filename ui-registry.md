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
