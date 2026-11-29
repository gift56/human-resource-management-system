<?php

declare(strict_types=1);

/**
 * Shared helpers for filtered, paginated list pages
 * (employees.php, attendance.php, payroll.php).
 *
 * Requires config/session.php (for app_escape) to be loaded first.
 */

const LIST_PAGE_SIZES = [5, 10, 25, 50];
const LIST_DEFAULT_PAGE_SIZE = 10;

/**
 * Escape LIKE wildcards using '!' as the escape character (pair with ESCAPE '!').
 */
function list_escape_like(string $term): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
}

/**
 * Read a trimmed string from an input array (GET/POST), never an array.
 *
 * @param array<string, mixed> $source
 */
function list_input_string(array $source, string $key): string
{
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : '';
}

/**
 * Parse a strictly positive integer string, otherwise null.
 */
function list_positive_int(string $raw): ?int
{
    return preg_match('/\A[1-9][0-9]{0,9}\z/', $raw) === 1 ? (int) $raw : null;
}

/**
 * Validate a Y-m-d date string (real calendar date).
 */
function list_is_valid_date(string $raw): bool
{
    if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $raw) !== 1) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

    return $date !== false && $date->format('Y-m-d') === $raw;
}

/**
 * Format a Y-m-d (or datetime) string for display; returns '' on failure.
 */
function list_format_date(?string $raw, string $format = 'M j, Y'): string
{
    if ($raw === null || $raw === '') {
        return '';
    }

    try {
        return (new DateTimeImmutable($raw))->format($format);
    } catch (Exception) {
        return '';
    }
}

/**
 * Resolve per_page from the request against the allow-list.
 *
 * @param array<string, mixed> $source
 */
function list_per_page(array $source): int
{
    $raw = list_input_string($source, 'per_page');
    $value = ctype_digit($raw) ? (int) $raw : LIST_DEFAULT_PAGE_SIZE;

    return in_array($value, LIST_PAGE_SIZES, true) ? $value : LIST_DEFAULT_PAGE_SIZE;
}

/**
 * Resolve the requested page number (>= 1; clamp to total pages later).
 *
 * @param array<string, mixed> $source
 */
function list_page_number(array $source): int
{
    $raw = list_input_string($source, 'page');

    return ctype_digit($raw) && strlen($raw) <= 9 ? max(1, (int) $raw) : 1;
}

/**
 * Build a URL preserving non-empty query parameters.
 *
 * @param array<string, string|int|null> $params
 */
function list_url(string $script, array $params, ?int $targetPage = null): string
{
    $query = [];
    foreach ($params as $key => $value) {
        if ($value !== '' && $value !== null) {
            $query[$key] = $value;
        }
    }

    if ($targetPage !== null) {
        $query['page'] = $targetPage;
    }

    return $query === [] ? $script : $script . '?' . http_build_query($query);
}

/**
 * Compact list of page numbers (null = ellipsis).
 *
 * @return array<int, int|null>
 */
function list_pagination_window(int $pageNumber, int $totalPages): array
{
    if ($totalPages <= 7) {
        return range(1, $totalPages);
    }

    $pages = [1];
    $start = max(2, $pageNumber - 1);
    $end = min($totalPages - 1, $pageNumber + 1);

    if ($start > 2) {
        $pages[] = null;
    }

    for ($i = $start; $i <= $end; $i++) {
        $pages[] = $i;
    }

    if ($end < $totalPages - 1) {
        $pages[] = null;
    }

    $pages[] = $totalPages;

    return $pages;
}

/**
 * Render the "Showing X–Y of Z" + rows-per-page + pagination footer.
 *
 * @param array<string, string|int|null> $params Active filters INCLUDING per_page.
 */
function list_render_pagination_footer(
    string $script,
    string $idPrefix,
    string $ariaLabel,
    array $params,
    int $pageNumber,
    int $totalPages,
    int $totalRows,
    int $offset,
    int $rowsOnPage
): void {
    $perPage = (int) ($params['per_page'] ?? LIST_DEFAULT_PAGE_SIZE);
    $showingStart = $totalRows > 0 ? $offset + 1 : 0;
    $showingEnd = min($totalRows, $offset + $rowsOnPage);
    ?>
    <div class="list-footer d-flex flex-wrap align-items-center justify-content-between gap-3 px-3 py-3 border-top">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <p class="text-secondary small mb-0 tabular-num">
                Showing <?= number_format($showingStart) ?>&ndash;<?= number_format($showingEnd) ?>
                of <?= number_format($totalRows) ?>
            </p>
            <form method="get" action="<?= app_escape($script) ?>" class="d-inline-flex align-items-center gap-2">
                <?php foreach ($params as $key => $value): ?>
                    <?php if ($key !== 'per_page' && $key !== 'page' && $value !== '' && $value !== null): ?>
                        <input type="hidden" name="<?= app_escape((string) $key) ?>" value="<?= app_escape((string) $value) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <label for="<?= app_escape($idPrefix) ?>-per-page" class="text-secondary small mb-0">Rows per page</label>
                <select
                    id="<?= app_escape($idPrefix) ?>-per-page"
                    name="per_page"
                    class="form-select form-select-sm w-auto tabular-num"
                    onchange="this.form.submit()"
                >
                    <?php foreach (LIST_PAGE_SIZES as $size): ?>
                        <option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>><?= $size ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Apply</button></noscript>
            </form>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav aria-label="<?= app_escape($ariaLabel) ?>">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item<?= $pageNumber <= 1 ? ' disabled' : '' ?>">
                        <a
                            class="page-link"
                            href="<?= app_escape(list_url($script, $params, max(1, $pageNumber - 1))) ?>"
                            <?= $pageNumber <= 1 ? 'tabindex="-1" aria-disabled="true"' : '' ?>
                        >Previous</a>
                    </li>
                    <?php foreach (list_pagination_window($pageNumber, $totalPages) as $pageNum): ?>
                        <?php if ($pageNum === null): ?>
                            <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                        <?php else: ?>
                            <li class="page-item<?= $pageNum === $pageNumber ? ' active' : '' ?>">
                                <a
                                    class="page-link tabular-num"
                                    href="<?= app_escape(list_url($script, $params, $pageNum)) ?>"
                                    <?= $pageNum === $pageNumber ? 'aria-current="page"' : '' ?>
                                ><?= $pageNum ?></a>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <li class="page-item<?= $pageNumber >= $totalPages ? ' disabled' : '' ?>">
                        <a
                            class="page-link"
                            href="<?= app_escape(list_url($script, $params, min($totalPages, $pageNumber + 1))) ?>"
                            <?= $pageNumber >= $totalPages ? 'tabindex="-1" aria-disabled="true"' : '' ?>
                        >Next</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Render the standard flash alert.
 *
 * @param array{type: string, message: string}|null $flash
 */
function list_render_flash(?array $flash): void
{
    if ($flash === null) {
        return;
    }

    $icon = match ($flash['type']) {
        'success' => 'fa-circle-check',
        'danger' => 'fa-triangle-exclamation',
        default => 'fa-circle-info',
    };
    ?>
    <div class="alert alert-<?= app_escape($flash['type']) ?> dashboard-flash" role="status">
        <i class="fa-solid <?= $icon ?>" aria-hidden="true"></i>
        <?= app_escape($flash['message']) ?>
    </div>
    <?php
}

/**
 * Render "Apply filters" / "Clear all" actions for a filter bar.
 */
function list_render_filter_actions(bool $hasActiveFilters, string $clearUrl): void
{
    ?>
    <button type="submit" class="btn btn-primary filter-apply">
        <i class="fa-solid fa-sliders me-1" aria-hidden="true"></i>
        Apply filters
    </button>
    <?php if ($hasActiveFilters): ?>
        <a href="<?= app_escape($clearUrl) ?>" class="btn btn-outline-secondary">
            <i class="fa-solid fa-xmark me-1" aria-hidden="true"></i>
            Clear all
        </a>
    <?php endif; ?>
    <?php
}

/**
 * Render a pill showing how many filters are active (nothing when zero).
 */
function list_render_filter_count(int $count): void
{
    if ($count < 1) {
        return;
    }
    ?>
    <span class="filter-count tabular-num"><?= $count ?> <?= $count === 1 ? 'filter' : 'filters' ?> active</span>
    <?php
}

/**
 * Render removable chips for the active filters.
 *
 * @param array<string, string|int|null> $params All current query params (including per_page).
 * @param array<int, array{label: string, remove: array<int, string>}> $chips
 */
function list_render_filter_chips(string $script, array $params, array $chips): void
{
    if ($chips === []) {
        return;
    }
    ?>
    <div class="filter-chips px-3 py-2 border-bottom" aria-label="Active filters">
        <span class="filter-chips-label">Active:</span>
        <?php foreach ($chips as $chip): ?>
            <?php
            $remaining = $params;
            foreach ($chip['remove'] as $key) {
                unset($remaining[$key]);
            }
            unset($remaining['page']);
            ?>
            <a
                class="filter-chip"
                href="<?= app_escape(list_url($script, $remaining)) ?>"
                aria-label="Remove filter: <?= app_escape($chip['label']) ?>"
            >
                <span><?= app_escape($chip['label']) ?></span>
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Auto-apply behaviour for every form.filter-bar on the page:
 * selects and complete date/month values submit on change; search submits after typing pauses.
 */
function list_render_filter_script(): void
{
    ?>
    <script>
        (function () {
            function submitForm(form) {
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }

            function isCompleteDate(input) {
                if (input.value === '') {
                    return true;
                }
                const year = parseInt(input.value.slice(0, 4), 10);
                return year >= 1970 && year <= 2100;
            }

            const refocusKey = 'hrms-refocus-search';
            const refocusId = sessionStorage.getItem(refocusKey);
            if (refocusId) {
                sessionStorage.removeItem(refocusKey);
                const target = document.getElementById(refocusId);
                if (target) {
                    target.focus();
                    const end = target.value.length;
                    try { target.setSelectionRange(end, end); } catch (e) { /* not supported for this type */ }
                }
            }

            document.querySelectorAll('form.filter-bar').forEach(function (form) {
                form.addEventListener('change', function (event) {
                    const el = event.target;
                    if (el.matches('select')) {
                        submitForm(form);
                    } else if (el.matches('input[type="date"], input[type="month"]') && isCompleteDate(el)) {
                        submitForm(form);
                    }
                });

                form.querySelectorAll('input[type="search"]').forEach(function (search) {
                    const initial = search.value.trim();
                    let timer = null;
                    search.addEventListener('input', function () {
                        clearTimeout(timer);
                        timer = setTimeout(function () {
                            const value = search.value.trim();
                            if (value !== initial && (value.length >= 2 || value === '')) {
                                if (search.id) {
                                    sessionStorage.setItem(refocusKey, search.id);
                                }
                                submitForm(form);
                            }
                        }, 400);
                    });
                });
            });
        })();
    </script>
    <?php
}
