<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/list_helpers.php';

$currentAdmin = app_current_user();
$flash = app_take_flash();

$createValues = [
    'name' => '',
    'description' => '',
];
$editValues = [
    'id' => '',
    'name' => '',
    'description' => '',
];
$createError = null;
$editError = null;
$reopenCreateModal = false;
$reopenEditModal = false;
$pageError = null;
$departments = [];
$employeesByDepartment = [];

$allowedPageSizes = [5, 10, 25, 50];
$searchQuery = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$rawPerPage = isset($_GET['per_page']) && is_string($_GET['per_page']) ? trim($_GET['per_page']) : '';
$perPage = ctype_digit($rawPerPage) ? (int) $rawPerPage : 10;
if (!in_array($perPage, $allowedPageSizes, true)) {
    $perPage = 10;
}
$rawPage = isset($_GET['page']) && is_string($_GET['page']) ? trim($_GET['page']) : '';
$pageNumber = ctype_digit($rawPage) ? max(1, (int) $rawPage) : 1;
$totalRows = 0;
$totalPages = 1;
$offset = 0;

/**
 * Determine whether a PDOException represents a duplicate-key constraint violation.
 */
function is_duplicate_entry_exception(PDOException $exception): bool
{
    $sqlState = (string) $exception->getCode();
    $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : 0;

    return $sqlState === '23000' || $driverCode === 1062;
}

/**
 * Determine whether a PDOException represents a foreign-key constraint violation.
 */
function is_foreign_key_constraint_exception(PDOException $exception): bool
{
    $sqlState = (string) $exception->getCode();
    $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : 0;

    return $sqlState === '23000' || $driverCode === 1451;
}

/**
 * Escape LIKE wildcards using '!' as the escape character.
 */
function escape_like_term(string $term): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
}

/**
 * Build a URL for departments.php preserving active query parameters.
 *
 * @param array<string, string|int|null> $params
 */
function build_departments_url(array $params, int $targetPage): string
{
    $query = [];
    foreach ($params as $key => $value) {
        if ($value !== '' && $value !== null) {
            $query[$key] = $value;
        }
    }
    $query['page'] = $targetPage;

    return 'departments.php?' . http_build_query($query);
}

/**
 * Compute a compact list of page numbers (null indicates an ellipsis).
 *
 * @return array<int, int|null>
 */
function pagination_window(int $pageNumber, int $totalPages): array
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

$currentFilterParams = [
    'q' => $searchQuery,
    'per_page' => $perPage,
];
$redirectUrl = build_departments_url($currentFilterParams, $pageNumber);

try {
    $pdo = require __DIR__ . '/config/db.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrfToken = $_POST['csrf_token'] ?? null;
        $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : 'create';

        if (!app_is_valid_csrf_token($csrfToken)) {
            $tokenError = 'Your session form token expired. Please refresh and try again.';
            if ($action === 'update') {
                $editError = $tokenError;
                $reopenEditModal = true;
            } elseif ($action === 'delete') {
                app_set_flash('danger', $tokenError);
                header('Location: ' . $redirectUrl);
                exit();
            } else {
                $createError = $tokenError;
                $reopenCreateModal = true;
            }
        } elseif ($action === 'update') {
            $rawId = isset($_POST['department_id']) && is_string($_POST['department_id'])
                ? trim($_POST['department_id'])
                : '';
            $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
            $description = isset($_POST['description']) && is_string($_POST['description'])
                ? trim($_POST['description'])
                : '';

            $editValues = [
                'id' => $rawId,
                'name' => $name,
                'description' => $description,
            ];
            $reopenEditModal = true;

            if (preg_match('/\A[1-9][0-9]*\z/', $rawId) !== 1) {
                $editError = 'Invalid department selected for update.';
            } elseif ($name === '') {
                $editError = 'Department name is required.';
            } elseif (mb_strlen($name) > 100) {
                $editError = 'Department name must be 100 characters or fewer.';
            } else {
                $deptId = (int) $rawId;
                $existsStatement = $pdo->prepare('SELECT id FROM departments WHERE id = :id LIMIT 1');
                $existsStatement->execute([':id' => $deptId]);

                if ($existsStatement->fetch() === false) {
                    $editError = 'The selected department no longer exists.';
                } else {
                    $duplicateStatement = $pdo->prepare(
                        'SELECT id FROM departments WHERE name = :name AND id <> :id LIMIT 1'
                    );
                    $duplicateStatement->execute([
                        ':name' => $name,
                        ':id' => $deptId,
                    ]);

                    if ($duplicateStatement->fetch() !== false) {
                        $editError = sprintf('Another department named "%s" already exists.', $name);
                    } else {
                        try {
                            $updateStatement = $pdo->prepare(
                                'UPDATE departments SET name = :name, description = :description WHERE id = :id'
                            );
                            $updateStatement->execute([
                                ':name' => $name,
                                ':description' => $description !== '' ? $description : null,
                                ':id' => $deptId,
                            ]);

                            app_set_flash('success', sprintf('Department "%s" was updated.', $name));
                            header('Location: ' . $redirectUrl);
                            exit();
                        } catch (PDOException $updateException) {
                            if (is_duplicate_entry_exception($updateException)) {
                                $editError = sprintf('Another department named "%s" already exists.', $name);
                            } else {
                                error_log('Department update failed: ' . $updateException->getMessage());
                                $editError = 'Unable to update the department right now. Please try again.';
                            }
                        }
                    }
                }
            }
        } elseif ($action === 'delete') {
            $rawId = isset($_POST['department_id']) && is_string($_POST['department_id'])
                ? trim($_POST['department_id'])
                : '';

            if (preg_match('/\A[1-9][0-9]*\z/', $rawId) !== 1) {
                app_set_flash('danger', 'Invalid department selected for deletion.');
                header('Location: ' . $redirectUrl);
                exit();
            }

            $deptId = (int) $rawId;
            $deptStatement = $pdo->prepare('SELECT name FROM departments WHERE id = :id LIMIT 1');
            $deptStatement->execute([':id' => $deptId]);
            $deptRow = $deptStatement->fetch();

            if (!is_array($deptRow)) {
                app_set_flash('danger', 'The selected department was not found.');
                header('Location: ' . $redirectUrl);
                exit();
            }

            $deptName = (string) ($deptRow['name'] ?? 'Department');
            $assignedCountStatement = $pdo->prepare(
                'SELECT COUNT(*) FROM employees WHERE department_id = :id'
            );
            $assignedCountStatement->execute([':id' => $deptId]);
            $assignedCount = (int) $assignedCountStatement->fetchColumn();

            if ($assignedCount > 0) {
                app_set_flash(
                    'danger',
                    sprintf(
                        'Cannot delete "%s" because %d %s still assigned to it.',
                        $deptName,
                        $assignedCount,
                        $assignedCount === 1 ? 'employee is' : 'employees are'
                    )
                );
                header('Location: ' . $redirectUrl);
                exit();
            }

            try {
                $deleteStatement = $pdo->prepare('DELETE FROM departments WHERE id = :id');
                $deleteStatement->execute([':id' => $deptId]);
                app_set_flash('success', sprintf('Department "%s" was deleted.', $deptName));
            } catch (PDOException $deleteException) {
                if (is_foreign_key_constraint_exception($deleteException)) {
                    app_set_flash(
                        'danger',
                        sprintf('Cannot delete "%s" because employees are still assigned to it.', $deptName)
                    );
                } else {
                    error_log('Department delete failed: ' . $deleteException->getMessage());
                    app_set_flash('danger', 'Unable to delete the department right now. Please try again.');
                }
            }

            header('Location: ' . $redirectUrl);
            exit();
        } else {
            $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
            $description = isset($_POST['description']) && is_string($_POST['description'])
                ? trim($_POST['description'])
                : '';

            $createValues['name'] = $name;
            $createValues['description'] = $description;
            $reopenCreateModal = true;

            if ($name === '') {
                $createError = 'Department name is required.';
            } elseif (mb_strlen($name) > 100) {
                $createError = 'Department name must be 100 characters or fewer.';
            } else {
                $checkStatement = $pdo->prepare('SELECT id FROM departments WHERE name = :name LIMIT 1');
                $checkStatement->execute([':name' => $name]);

                if ($checkStatement->fetch() !== false) {
                    $createError = sprintf('A department named "%s" already exists.', $name);
                } else {
                    try {
                        $insertStatement = $pdo->prepare(
                            'INSERT INTO departments (name, description) VALUES (:name, :description)'
                        );
                        $insertStatement->execute([
                            ':name' => $name,
                            ':description' => $description !== '' ? $description : null,
                        ]);

                        app_set_flash('success', sprintf('Department "%s" was created.', $name));
                        header('Location: ' . build_departments_url(['per_page' => $perPage], 1));
                        exit();
                    } catch (PDOException $insertException) {
                        if (is_duplicate_entry_exception($insertException)) {
                            $createError = sprintf('A department named "%s" already exists.', $name);
                        } else {
                            error_log('Department insert failed: ' . $insertException->getMessage());
                            $createError = 'Unable to save the department right now. Please try again.';
                        }
                    }
                }
            }
        }
    }

    $whereClause = '';
    $likeTerm = null;

    if ($searchQuery !== '') {
        $whereClause = "WHERE d.name LIKE :search ESCAPE '!'";
        $likeTerm = '%' . escape_like_term($searchQuery) . '%';
    }

    $countStatement = $pdo->prepare("SELECT COUNT(*) FROM departments d {$whereClause}");
    if ($likeTerm !== null) {
        $countStatement->bindValue(':search', $likeTerm, PDO::PARAM_STR);
    }
    $countStatement->execute();
    $totalRows = (int) $countStatement->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $pageNumber = min($pageNumber, $totalPages);
    $offset = ($pageNumber - 1) * $perPage;

    $departmentsStatement = $pdo->prepare(
        "SELECT
            d.id,
            d.name,
            d.description,
            d.is_active,
            d.created_at,
            COUNT(e.id) AS employee_count
        FROM departments d
        LEFT JOIN employees e ON e.department_id = d.id
        {$whereClause}
        GROUP BY d.id, d.name, d.description, d.is_active, d.created_at
        ORDER BY d.name ASC, d.id ASC
        LIMIT :limit OFFSET :offset"
    );
    if ($likeTerm !== null) {
        $departmentsStatement->bindValue(':search', $likeTerm, PDO::PARAM_STR);
    }
    $departmentsStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $departmentsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $departmentsStatement->execute();
    $departmentRows = $departmentsStatement->fetchAll();

    if (is_array($departmentRows)) {
        $departments = $departmentRows;
    }

    $visibleDepartmentIds = [];
    foreach ($departments as $deptRow) {
        $deptId = (int) ($deptRow['id'] ?? 0);
        if ($deptId > 0) {
            $visibleDepartmentIds[] = $deptId;
        }
    }

    if ($visibleDepartmentIds !== []) {
        $placeholders = implode(', ', array_fill(0, count($visibleDepartmentIds), '?'));
        $employeesStatement = $pdo->prepare(
            "SELECT
                e.id,
                e.department_id,
                e.first_name,
                e.last_name,
                e.email,
                e.status,
                p.title AS position_title
            FROM employees e
            LEFT JOIN positions p ON p.id = e.position_id
            WHERE e.department_id IN ({$placeholders})
            ORDER BY e.first_name ASC, e.last_name ASC, e.id ASC"
        );
        $employeesStatement->execute($visibleDepartmentIds);
        $employeeRows = $employeesStatement->fetchAll();

        if (is_array($employeeRows)) {
            foreach ($employeeRows as $employeeRow) {
                $deptId = (int) ($employeeRow['department_id'] ?? 0);
                if ($deptId <= 0) {
                    continue;
                }

                $fullName = trim(
                    (string) ($employeeRow['first_name'] ?? '') . ' ' . (string) ($employeeRow['last_name'] ?? '')
                );
                $positionTitle = isset($employeeRow['position_title']) && is_string($employeeRow['position_title']) && $employeeRow['position_title'] !== ''
                    ? $employeeRow['position_title']
                    : 'Unassigned';
                $status = strtolower((string) ($employeeRow['status'] ?? 'active')) === 'inactive'
                    ? 'inactive'
                    : 'active';

                $employeesByDepartment[(string) $deptId][] = [
                    'name' => $fullName !== '' ? $fullName : 'Unknown Employee',
                    'position' => $positionTitle,
                    'email' => (string) ($employeeRow['email'] ?? ''),
                    'status' => $status,
                ];
            }
        }
    }
} catch (PDOException $exception) {
    error_log('Departments page query failed: ' . $exception->getMessage());
    $pageError = 'Department records are temporarily unavailable. Please try again later.';
}

$employeesJson = json_encode($employeesByDepartment, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($employeesJson === false) {
    $employeesJson = '{}';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS | Departments</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=9" rel="stylesheet">
    <link
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
        rel="stylesheet">
</head>

<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="app-shell">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <div class="app-main">
            <main class="app-content container-fluid">
                <div class="dashboard-heading">
                    <div>
                        <p class="page-eyebrow">
                            <i class="fa-solid fa-building" aria-hidden="true"></i>
                            Organization structure
                        </p>
                        <h1 class="dashboard-title">Departments</h1>
                        <p class="dashboard-subtitle">
                            Create departments, track headcount, and inspect assigned staff.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="positions.php" class="btn btn-sm btn-outline-secondary">
                            <i class="fa-solid fa-briefcase me-1" aria-hidden="true"></i>
                            Manage Positions
                        </a>
                        <button
                            type="button"
                            class="btn btn-sm btn-primary"
                            data-bs-toggle="modal"
                            data-bs-target="#createDepartmentModal">
                            <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>
                            New Department
                        </button>
                    </div>
                </div>

                <?php if ($flash !== null): ?>
                    <div class="alert alert-<?= app_escape($flash['type']) ?> dashboard-flash" role="status">
                        <?php if ($flash['type'] === 'success'): ?>
                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <?php elseif ($flash['type'] === 'danger'): ?>
                            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <?php endif; ?>
                        <?= app_escape($flash['message']) ?>
                    </div>
                <?php endif; ?>

                <?php if ($pageError !== null): ?>
                    <div class="alert alert-danger dashboard-error" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <span><?= app_escape($pageError) ?></span>
                    </div>
                <?php else: ?>
                    <section class="dashboard-activity card shadow-sm" aria-labelledby="departments-list-title">
                        <div class="dashboard-activity-header">
                            <div class="dashboard-activity-heading">
                                <span class="dashboard-activity-icon" aria-hidden="true">
                                    <i class="fa-solid fa-sitemap"></i>
                                </span>
                                <div>
                                    <h2 class="dashboard-activity-title" id="departments-list-title">All departments</h2>
                                    <p class="dashboard-activity-subtitle tabular-num">
                                        <?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'department' : 'departments' ?>
                                        <?= $searchQuery !== '' ? 'found' : 'registered' ?>
                                        <?php list_render_filter_count($searchQuery !== '' ? 1 : 0); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <form method="get" action="departments.php" class="filter-bar p-3 border-bottom bg-light-subtle" role="search" aria-label="Filter departments">
                            <input type="hidden" name="per_page" value="<?= $perPage ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-7 col-md-5 col-lg-4">
                                    <label for="departments-search" class="form-label small fw-semibold text-secondary mb-1">
                                        Search
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white">
                                            <i class="fa-solid fa-magnifying-glass text-secondary" aria-hidden="true"></i>
                                        </span>
                                        <input
                                            type="search"
                                            id="departments-search"
                                            name="q"
                                            class="form-control"
                                            placeholder="Search by department name"
                                            value="<?= app_escape($searchQuery) ?>">
                                    </div>
                                </div>
                                <div class="col-12 col-sm-5 col-md-4 d-flex gap-2">
                                    <?php list_render_filter_actions($searchQuery !== '', list_url('departments.php', ['per_page' => $perPage])); ?>
                                </div>
                            </div>
                        </form>
                        <?php list_render_filter_chips(
                            'departments.php',
                            $currentFilterParams,
                            $searchQuery !== '' ? [['label' => 'Search: "' . $searchQuery . '"', 'remove' => ['q']]] : []
                        ); ?>

                        <?php if ($departments === []): ?>
                            <div class="dashboard-empty-state">
                                <i class="fa-regular fa-building" aria-hidden="true"></i>
                                <?php if ($searchQuery !== ''): ?>
                                    <p class="dashboard-empty-title">No departments match your search</p>
                                    <p class="dashboard-empty-text">
                                        No department names matched &ldquo;<?= app_escape($searchQuery) ?>&rdquo;.
                                    </p>
                                    <a
                                        href="<?= app_escape(build_departments_url(['per_page' => $perPage], 1)) ?>"
                                        class="btn btn-sm btn-outline-secondary mt-3">
                                        Clear search
                                    </a>
                                <?php else: ?>
                                    <p class="dashboard-empty-title">No departments yet</p>
                                    <p class="dashboard-empty-text">
                                        Click &ldquo;New Department&rdquo; to create your first organizational unit.
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 dashboard-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Department</th>
                                            <th scope="col">Description</th>
                                            <th scope="col">Staff</th>
                                            <th scope="col" class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($departments as $department): ?>
                                            <?php
                                            $deptId = (int) ($department['id'] ?? 0);
                                            $deptName = (string) ($department['name'] ?? '');
                                            $deptDescription = isset($department['description']) && is_string($department['description'])
                                                ? trim($department['description'])
                                                : '';
                                            $employeeCount = (int) ($department['employee_count'] ?? 0);
                                            $rawCreatedAt = (string) ($department['created_at'] ?? '');
                                            $createdTimestamp = $rawCreatedAt !== '' ? strtotime($rawCreatedAt) : false;
                                            $formattedCreated = $createdTimestamp !== false ? date('M j, Y', $createdTimestamp) : '—';
                                            ?>
                                            <tr>
                                                <td class="fw-semibold"><?= app_escape($deptName) ?></td>
                                                <td class="text-secondary text-wrap">
                                                    <?= $deptDescription !== '' ? app_escape($deptDescription) : '<span class="text-muted">No description</span>' ?>
                                                </td>
                                                <td class="tabular-num">
                                                    <span class="status-pill status-pill--neutral tabular-num">
                                                        <?= number_format($employeeCount) ?>
                                                        <?= $employeeCount === 1 ? 'employee' : 'employees' ?>
                                                    </span>
                                                </td>
                                                <td class="text-end">
                                                    <div class="d-inline-flex align-items-center gap-1">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-secondary"
                                                            title="View details and staff"
                                                            aria-label="View details and staff for <?= app_escape($deptName) ?>"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#departmentDetailsModal"
                                                            data-department-id="<?= app_escape((string) $deptId) ?>"
                                                            data-department-name="<?= app_escape($deptName) ?>"
                                                            data-department-description="<?= app_escape($deptDescription) ?>"
                                                            data-department-created="<?= app_escape($formattedCreated) ?>"
                                                            data-department-count="<?= app_escape((string) $employeeCount) ?>">
                                                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-primary"
                                                            title="Edit department"
                                                            aria-label="Edit <?= app_escape($deptName) ?>"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#editDepartmentModal"
                                                            data-department-id="<?= app_escape((string) $deptId) ?>"
                                                            data-department-name="<?= app_escape($deptName) ?>"
                                                            data-department-description="<?= app_escape($deptDescription) ?>">
                                                            <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-danger"
                                                            title="Delete department"
                                                            aria-label="Delete <?= app_escape($deptName) ?>"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#deleteDepartmentModal"
                                                            data-department-id="<?= app_escape((string) $deptId) ?>"
                                                            data-department-name="<?= app_escape($deptName) ?>"
                                                            data-department-count="<?= app_escape((string) $employeeCount) ?>">
                                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php
                            $showingStart = $offset + 1;
                            $showingEnd = min($totalRows, $offset + count($departments));
                            $paginationParams = ['q' => $searchQuery, 'per_page' => $perPage];
                            $pageWindow = pagination_window($pageNumber, $totalPages);
                            ?>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 px-3 py-3 border-top">
                                <div class="d-flex flex-wrap align-items-center gap-3">
                                    <p class="text-secondary small mb-0 tabular-num">
                                        Showing <?= number_format($showingStart) ?>&ndash;<?= number_format($showingEnd) ?>
                                        of <?= number_format($totalRows) ?>
                                    </p>
                                    <form method="get" action="departments.php" class="d-inline-flex align-items-center gap-2">
                                        <?php if ($searchQuery !== ''): ?>
                                            <input type="hidden" name="q" value="<?= app_escape($searchQuery) ?>">
                                        <?php endif; ?>
                                        <label for="departments-per-page" class="text-secondary small mb-0">
                                            Rows per page
                                        </label>
                                        <select
                                            id="departments-per-page"
                                            name="per_page"
                                            class="form-select form-select-sm w-auto tabular-num"
                                            onchange="this.form.submit()">
                                            <?php foreach ($allowedPageSizes as $size): ?>
                                                <option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>>
                                                    <?= $size ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </div>

                                <?php if ($totalPages > 1): ?>
                                    <nav aria-label="Departments pagination">
                                        <ul class="pagination pagination-sm mb-0">
                                            <li class="page-item<?= $pageNumber <= 1 ? ' disabled' : '' ?>">
                                                <a
                                                    class="page-link"
                                                    href="<?= app_escape(build_departments_url($paginationParams, max(1, $pageNumber - 1))) ?>"
                                                    <?= $pageNumber <= 1 ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                                    Previous
                                                </a>
                                            </li>
                                            <?php foreach ($pageWindow as $pageNum): ?>
                                                <?php if ($pageNum === null): ?>
                                                    <li class="page-item disabled">
                                                        <span class="page-link">&hellip;</span>
                                                    </li>
                                                <?php else: ?>
                                                    <li class="page-item<?= $pageNum === $pageNumber ? ' active' : '' ?>">
                                                        <a
                                                            class="page-link tabular-num"
                                                            href="<?= app_escape(build_departments_url($paginationParams, $pageNum)) ?>"
                                                            <?= $pageNum === $pageNumber ? 'aria-current="page"' : '' ?>>
                                                            <?= $pageNum ?>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                            <li class="page-item<?= $pageNumber >= $totalPages ? ' disabled' : '' ?>">
                                                <a
                                                    class="page-link"
                                                    href="<?= app_escape(build_departments_url($paginationParams, min($totalPages, $pageNumber + 1))) ?>"
                                                    <?= $pageNumber >= $totalPages ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                                    Next
                                                </a>
                                            </li>
                                        </ul>
                                    </nav>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </main>

            <?php include __DIR__ . '/includes/footer.php'; ?>
        </div>
    </div>

    <div
        class="modal fade"
        id="createDepartmentModal"
        tabindex="-1"
        aria-labelledby="createDepartmentModalLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>" novalidate>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="createDepartmentModalLabel">New Department</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="create">

                        <?php if ($createError !== null): ?>
                            <div class="alert alert-danger d-flex align-items-start gap-2 mb-3" id="create-department-error" role="alert">
                                <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                                <span><?= app_escape($createError) ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="create-department-name" class="form-label fw-semibold">
                                Department Name <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="create-department-name"
                                name="name"
                                class="form-control"
                                maxlength="100"
                                required
                                placeholder="e.g., Human Resources"
                                value="<?= app_escape($createValues['name']) ?>">
                        </div>

                        <div class="mb-0">
                            <label for="create-department-description" class="form-label fw-semibold">
                                Description
                            </label>
                            <textarea
                                id="create-department-description"
                                name="description"
                                class="form-control"
                                rows="3"
                                placeholder="Optional summary of responsibilities"><?= app_escape($createValues['description']) ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-building-circle-check me-1" aria-hidden="true"></i>
                            Create Department
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="editDepartmentModal"
        tabindex="-1"
        aria-labelledby="editDepartmentModalLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>" novalidate>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="editDepartmentModalLabel">Edit Department</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="department_id" id="edit-department-id" value="<?= app_escape($editValues['id']) ?>">

                        <?php if ($editError !== null): ?>
                            <div class="alert alert-danger d-flex align-items-start gap-2 mb-3" id="edit-department-error" role="alert">
                                <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                                <span><?= app_escape($editError) ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="edit-department-name" class="form-label fw-semibold">
                                Department Name <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="edit-department-name"
                                name="name"
                                class="form-control"
                                maxlength="100"
                                required
                                value="<?= app_escape($editValues['name']) ?>">
                        </div>

                        <div class="mb-0">
                            <label for="edit-department-description" class="form-label fw-semibold">
                                Description
                            </label>
                            <textarea
                                id="edit-department-description"
                                name="description"
                                class="form-control"
                                rows="3"><?= app_escape($editValues['description']) ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="deleteDepartmentModal"
        tabindex="-1"
        aria-labelledby="deleteDepartmentModalLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="deleteDepartmentModalLabel">Delete Department</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="department_id" id="delete-department-id" value="">

                        <p class="mb-2">
                            Are you sure you want to delete <strong id="delete-department-name">this department</strong>?
                        </p>
                        <p class="text-secondary small mb-0" id="delete-department-note">
                            Linked positions will become unassigned. This action cannot be undone.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fa-regular fa-trash-can me-1" aria-hidden="true"></i>
                            Delete Department
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="departmentDetailsModal"
        tabindex="-1"
        aria-labelledby="departmentDetailsModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5 fw-bold" id="departmentDetailsModalLabel">Department Details</h2>
                        <p class="text-secondary small mb-0" id="modalDepartmentMeta"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-4">
                        <h3 class="fs-6 fw-semibold text-secondary text-uppercase small mb-1">Description</h3>
                        <p class="mb-0" id="modalDepartmentDescription"></p>
                    </div>

                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h3 class="fs-6 fw-semibold text-secondary text-uppercase small mb-0">Assigned Staff</h3>
                            <span class="status-pill status-pill--neutral tabular-num" id="modalDepartmentCount">0 employees</span>
                        </div>

                        <div id="modalDepartmentEmpty" class="dashboard-empty-state border rounded py-4 d-none">
                            <i class="fa-regular fa-user" aria-hidden="true"></i>
                            <p class="dashboard-empty-title">No assigned employees</p>
                            <p class="dashboard-empty-text">
                                Employees assigned to this department will appear here.
                            </p>
                        </div>

                        <div id="modalDepartmentTableWrap" class="table-responsive border rounded d-none">
                            <table class="table table-hover align-middle mb-0 dashboard-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Employee</th>
                                        <th scope="col">Position</th>
                                        <th scope="col">Email</th>
                                        <th scope="col">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="modalDepartmentEmployeesBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php list_render_filter_script(); ?>
    <script>
        (function() {
            const employeesByDepartment = <?= $employeesJson ?>;

            const detailsModalEl = document.getElementById('departmentDetailsModal');
            if (detailsModalEl) {
                const titleEl = document.getElementById('departmentDetailsModalLabel');
                const metaEl = document.getElementById('modalDepartmentMeta');
                const descEl = document.getElementById('modalDepartmentDescription');
                const countEl = document.getElementById('modalDepartmentCount');
                const emptyEl = document.getElementById('modalDepartmentEmpty');
                const tableWrapEl = document.getElementById('modalDepartmentTableWrap');
                const tbodyEl = document.getElementById('modalDepartmentEmployeesBody');

                detailsModalEl.addEventListener('show.bs.modal', function(event) {
                    const trigger = event.relatedTarget;
                    if (!trigger) {
                        return;
                    }

                    const deptId = trigger.getAttribute('data-department-id') || '';
                    const deptName = trigger.getAttribute('data-department-name') || 'Department';
                    const deptDescription = trigger.getAttribute('data-department-description') || '';
                    const deptCreated = trigger.getAttribute('data-department-created') || '—';
                    const deptCount = parseInt(trigger.getAttribute('data-department-count') || '0', 10);

                    titleEl.textContent = deptName;
                    metaEl.textContent = 'Created ' + deptCreated;
                    descEl.textContent = deptDescription !== '' ? deptDescription : 'No description provided.';
                    descEl.classList.toggle('text-muted', deptDescription === '');
                    countEl.textContent = deptCount + (deptCount === 1 ? ' employee' : ' employees');

                    const staff = Array.isArray(employeesByDepartment[deptId]) ? employeesByDepartment[deptId] : [];
                    tbodyEl.innerHTML = '';

                    if (staff.length === 0) {
                        emptyEl.classList.remove('d-none');
                        tableWrapEl.classList.add('d-none');
                        return;
                    }

                    emptyEl.classList.add('d-none');
                    tableWrapEl.classList.remove('d-none');

                    staff.forEach(function(member) {
                        const tr = document.createElement('tr');

                        const nameTd = document.createElement('td');
                        nameTd.className = 'fw-medium';
                        nameTd.textContent = member.name || 'Unknown Employee';

                        const posTd = document.createElement('td');
                        posTd.className = 'text-secondary';
                        posTd.textContent = member.position || 'Unassigned';

                        const emailTd = document.createElement('td');
                        emailTd.className = 'text-secondary';
                        emailTd.textContent = member.email || '—';

                        const statusTd = document.createElement('td');
                        const statusPill = document.createElement('span');
                        const isInactive = member.status === 'inactive';
                        statusPill.className = 'status-pill ' + (isInactive ? 'status-pill--absent' : 'status-pill--present');
                        statusPill.textContent = isInactive ? 'Inactive' : 'Active';
                        statusTd.appendChild(statusPill);

                        tr.appendChild(nameTd);
                        tr.appendChild(posTd);
                        tr.appendChild(emailTd);
                        tr.appendChild(statusTd);
                        tbodyEl.appendChild(tr);
                    });
                });
            }

            const editModalEl = document.getElementById('editDepartmentModal');
            if (editModalEl) {
                const editIdInput = document.getElementById('edit-department-id');
                const editNameInput = document.getElementById('edit-department-name');
                const editDescInput = document.getElementById('edit-department-description');

                editModalEl.addEventListener('show.bs.modal', function(event) {
                    const trigger = event.relatedTarget;
                    if (!trigger) {
                        return;
                    }

                    editIdInput.value = trigger.getAttribute('data-department-id') || '';
                    editNameInput.value = trigger.getAttribute('data-department-name') || '';
                    editDescInput.value = trigger.getAttribute('data-department-description') || '';

                    const editErrorEl = document.getElementById('edit-department-error');
                    if (editErrorEl) {
                        editErrorEl.classList.add('d-none');
                    }
                });

                <?php if ($reopenEditModal): ?>
                    new bootstrap.Modal(editModalEl).show();
                <?php endif; ?>
            }

            const createModalEl = document.getElementById('createDepartmentModal');
            if (createModalEl) {
                createModalEl.addEventListener('show.bs.modal', function(event) {
                    if (!event.relatedTarget) {
                        return;
                    }
                    const createErrorEl = document.getElementById('create-department-error');
                    if (createErrorEl) {
                        createErrorEl.classList.add('d-none');
                    }
                });

                <?php if ($reopenCreateModal): ?>
                    new bootstrap.Modal(createModalEl).show();
                <?php endif; ?>
            }

            const deleteModalEl = document.getElementById('deleteDepartmentModal');
            if (deleteModalEl) {
                const deleteIdInput = document.getElementById('delete-department-id');
                const deleteNameEl = document.getElementById('delete-department-name');
                const deleteNoteEl = document.getElementById('delete-department-note');

                deleteModalEl.addEventListener('show.bs.modal', function(event) {
                    const trigger = event.relatedTarget;
                    if (!trigger) {
                        return;
                    }

                    const deptId = trigger.getAttribute('data-department-id') || '';
                    const deptName = trigger.getAttribute('data-department-name') || 'this department';
                    const empCount = parseInt(trigger.getAttribute('data-department-count') || '0', 10);

                    deleteIdInput.value = deptId;
                    deleteNameEl.textContent = deptName;

                    if (empCount > 0) {
                        deleteNoteEl.textContent =
                            'Warning: ' + empCount + (empCount === 1 ? ' employee is' : ' employees are') +
                            ' currently assigned to this department. Reassign them before deleting.';
                        deleteNoteEl.className = 'text-danger small mb-0';
                    } else {
                        deleteNoteEl.textContent =
                            'Linked positions will become unassigned. This action cannot be undone.';
                        deleteNoteEl.className = 'text-secondary small mb-0';
                    }
                });
            }
        })();
    </script>
</body>

</html>