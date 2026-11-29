<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/list_helpers.php';

$currentAdmin = app_current_user();
$flash = app_take_flash();

$createValues = [
    'title' => '',
    'department_id' => '',
    'description' => '',
    'base_salary' => '',
];
$editValues = [
    'id' => '',
    'title' => '',
    'department_id' => '',
    'description' => '',
    'base_salary' => '',
];
$createError = null;
$editError = null;
$deleteError = null;

$reopenCreateModal = false;
$reopenEditModal = false;
$pageError = null;
$hasBaseSalary = false;
$departments = [];
$positions = [];

$allowedPageSizes = [5, 10, 25, 50];
$searchQuery = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$filterDepartmentRaw = isset($_GET['department_id']) && is_string($_GET['department_id'])
    ? trim($_GET['department_id'])
    : '';
$filterDepartmentId = preg_match('/\A[1-9][0-9]*\z/', $filterDepartmentRaw) === 1
    ? (int) $filterDepartmentRaw
    : null;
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
 * Escape LIKE wildcards using '!' as the escape character.
 */
function escape_like_term(string $term): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
}

/**
 * Build a pagination URL preserving active query parameters.
 *
 * @param array<string, string|int|null> $params
 */
function build_positions_url(array $params, int $targetPage): string
{
    $query = [];
    foreach ($params as $key => $value) {
        if ($value !== '' && $value !== null) {
            $query[$key] = $value;
        }
    }
    $query['page'] = $targetPage;

    return 'positions.php?' . http_build_query($query);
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

/**
 * Validate and normalize an optional department ID against available departments.
 *
 * @param array<int, array<string, mixed>> $departments
 * @return array{valid: bool, value: ?int, error: ?string}
 */
function normalize_department_id(string $rawDepartmentId, array $departments): array
{
    if ($rawDepartmentId === '') {
        return ['valid' => true, 'value' => null, 'error' => null];
    }

    if (preg_match('/\A[1-9][0-9]*\z/', $rawDepartmentId) !== 1) {
        return ['valid' => false, 'value' => null, 'error' => 'Selected department is invalid.'];
    }

    $deptId = (int) $rawDepartmentId;
    foreach ($departments as $dept) {
        if ((int) ($dept['id'] ?? 0) === $deptId) {
            return ['valid' => true, 'value' => $deptId, 'error' => null];
        }
    }

    return ['valid' => false, 'value' => null, 'error' => 'Selected department was not found.'];
}

/**
 * Validate and normalize a non-negative salary string when base_salary is enabled.
 *
 * @return array{valid: bool, value: float, error: ?string}
 */
function normalize_base_salary(string $rawSalary): array
{
    if ($rawSalary === '') {
        return ['valid' => true, 'value' => 0.0, 'error' => null];
    }

    if (!is_numeric($rawSalary)) {
        return ['valid' => false, 'value' => 0.0, 'error' => 'Base salary must be a valid number.'];
    }

    $salary = (float) $rawSalary;
    if ($salary < 0) {
        return ['valid' => false, 'value' => 0.0, 'error' => 'Base salary cannot be negative.'];
    }

    return ['valid' => true, 'value' => round($salary, 2), 'error' => null];
}

$currentFilterParams = [
    'q' => $searchQuery,
    'department_id' => $filterDepartmentId,
    'per_page' => $perPage,
];
$redirectUrl = build_positions_url($currentFilterParams, $pageNumber);

try {
    $pdo = require __DIR__ . '/config/db.php';

    $salaryColumnCheck = $pdo->query("SHOW COLUMNS FROM positions LIKE 'base_salary'");
    $hasBaseSalary = $salaryColumnCheck !== false && $salaryColumnCheck->fetch() !== false;

    $departmentsStatement = $pdo->query('SELECT id, name FROM departments ORDER BY name ASC, id ASC');
    $departmentRows = $departmentsStatement->fetchAll();
    if (is_array($departmentRows)) {
        $departments = $departmentRows;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrfToken = $_POST['csrf_token'] ?? null;
        $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : 'create';

        if (!app_is_valid_csrf_token($csrfToken)) {
            $tokenError = 'Your session form token expired. Please refresh and try again.';
            if ($action === 'update') {
                $editError = $tokenError;
                $reopenEditModal = true;
            } elseif ($action === 'delete') {
                $deleteError = $tokenError;
            } else {
                $createError = $tokenError;
                $reopenCreateModal = true;
            }
        } elseif ($action === 'update') {
            $rawId = isset($_POST['position_id']) && is_string($_POST['position_id']) ? trim($_POST['position_id']) : '';
            $title = isset($_POST['title']) && is_string($_POST['title']) ? trim($_POST['title']) : '';
            $rawDepartmentId = isset($_POST['department_id']) && is_string($_POST['department_id'])
                ? trim($_POST['department_id'])
                : '';
            $description = isset($_POST['description']) && is_string($_POST['description'])
                ? trim($_POST['description'])
                : '';
            $rawSalary = isset($_POST['base_salary']) && is_string($_POST['base_salary'])
                ? trim($_POST['base_salary'])
                : '';

            $editValues = [
                'id' => $rawId,
                'title' => $title,
                'department_id' => $rawDepartmentId,
                'description' => $description,
                'base_salary' => $rawSalary,
            ];
            $reopenEditModal = true;

            $deptResult = normalize_department_id($rawDepartmentId, $departments);
            $salaryResult = $hasBaseSalary
                ? normalize_base_salary($rawSalary)
                : ['valid' => true, 'value' => 0.0, 'error' => null];

            if (preg_match('/\A[1-9][0-9]*\z/', $rawId) !== 1) {
                $editError = 'Invalid position selected for update.';
            } elseif ($title === '') {
                $editError = 'Position title is required.';
            } elseif (mb_strlen($title) > 100) {
                $editError = 'Position title must be 100 characters or fewer.';
            } elseif (!$deptResult['valid']) {
                $editError = $deptResult['error'];
            } elseif (!$salaryResult['valid']) {
                $editError = $salaryResult['error'];
            } else {
                $positionId = (int) $rawId;
                $existsStatement = $pdo->prepare('SELECT id FROM positions WHERE id = :id LIMIT 1');
                $existsStatement->execute([':id' => $positionId]);

                if ($existsStatement->fetch() === false) {
                    $editError = 'The selected position no longer exists.';
                } else {
                    if ($hasBaseSalary) {
                        $updateStatement = $pdo->prepare(
                            'UPDATE positions
                            SET title = :title,
                                department_id = :department_id,
                                description = :description,
                                base_salary = :base_salary
                            WHERE id = :id'
                        );
                        $updateStatement->execute([
                            ':title' => $title,
                            ':department_id' => $deptResult['value'],
                            ':description' => $description !== '' ? $description : null,
                            ':base_salary' => $salaryResult['value'],
                            ':id' => $positionId,
                        ]);
                    } else {
                        $updateStatement = $pdo->prepare(
                            'UPDATE positions
                            SET title = :title,
                                department_id = :department_id,
                                description = :description
                            WHERE id = :id'
                        );
                        $updateStatement->execute([
                            ':title' => $title,
                            ':department_id' => $deptResult['value'],
                            ':description' => $description !== '' ? $description : null,
                            ':id' => $positionId,
                        ]);
                    }

                    app_set_flash('success', sprintf('Position "%s" was updated.', $title));
                    header('Location: ' . $redirectUrl);
                    exit();
                }
            }
        } elseif ($action === 'delete') {
            $rawId = isset($_POST['position_id']) && is_string($_POST['position_id']) ? trim($_POST['position_id']) : '';
            if (preg_match('/\A[1-9][0-9]*\z/', $rawId) !== 1) {
                $deleteError = 'Invalid position selected for deletion.';
            } else {
                $positionId = (int) $rawId;
                $lookupStatement = $pdo->prepare('SELECT title FROM positions WHERE id = :id LIMIT 1');
                $lookupStatement->execute([':id' => $positionId]);
                $deletedTitle = $lookupStatement->fetchColumn();

                if ($deletedTitle === false) {
                    $deleteError = 'The selected position no longer exists.';
                } else {
                    // employees.position_id uses ON DELETE SET NULL, so assigned staff become unassigned.
                    $delStmt = $pdo->prepare('DELETE FROM positions WHERE id = :id');
                    $delStmt->execute([':id' => $positionId]);
                    app_set_flash('success', sprintf('Position "%s" was deleted.', (string) $deletedTitle));
                    header('Location: ' . $redirectUrl);
                    exit();
                }
            }
        } else {
            // Create action
            $title = isset($_POST['title']) && is_string($_POST['title']) ? trim($_POST['title']) : '';
            $rawDepartmentId = isset($_POST['department_id']) && is_string($_POST['department_id'])
                ? trim($_POST['department_id'])
                : '';
            $description = isset($_POST['description']) && is_string($_POST['description'])
                ? trim($_POST['description'])
                : '';
            $rawSalary = isset($_POST['base_salary']) && is_string($_POST['base_salary'])
                ? trim($_POST['base_salary'])
                : '';

            $createValues = [
                'title' => $title,
                'department_id' => $rawDepartmentId,
                'description' => $description,
                'base_salary' => $rawSalary,
            ];
            $reopenCreateModal = true;

            $deptResult = normalize_department_id($rawDepartmentId, $departments);
            $salaryResult = $hasBaseSalary
                ? normalize_base_salary($rawSalary)
                : ['valid' => true, 'value' => 0.0, 'error' => null];

            if ($title === '') {
                $createError = 'Position title is required.';
            } elseif (mb_strlen($title) > 100) {
                $createError = 'Position title must be 100 characters or fewer.';
            } elseif (!$deptResult['valid']) {
                $createError = $deptResult['error'];
            } elseif (!$salaryResult['valid']) {
                $createError = $salaryResult['error'];
            } else {
                if ($hasBaseSalary) {
                    $insertStatement = $pdo->prepare(
                        'INSERT INTO positions (title, department_id, description, base_salary)
                        VALUES (:title, :department_id, :description, :base_salary)'
                    );
                    $insertStatement->execute([
                        ':title' => $title,
                        ':department_id' => $deptResult['value'],
                        ':description' => $description !== '' ? $description : null,
                        ':base_salary' => $salaryResult['value'],
                    ]);
                } else {
                    $insertStatement = $pdo->prepare(
                        'INSERT INTO positions (title, department_id, description)
                        VALUES (:title, :department_id, :description)'
                    );
                    $insertStatement->execute([
                        ':title' => $title,
                        ':department_id' => $deptResult['value'],
                        ':description' => $description !== '' ? $description : null,
                    ]);
                }

                app_set_flash('success', sprintf('Position "%s" was created.', $title));
                header('Location: ' . $redirectUrl);
                exit();
            }
        }
    }

    $whereConditions = [];
    $likeTerm = null;

    if ($searchQuery !== '') {
        $whereConditions[] = "(p.title LIKE :search_title ESCAPE '!' OR d.name LIKE :search_dept ESCAPE '!')";
        $likeTerm = '%' . escape_like_term($searchQuery) . '%';
    }

    if ($filterDepartmentId !== null) {
        $whereConditions[] = 'p.department_id = :filter_department_id';
    }

    $whereClause = $whereConditions !== [] ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

    $countStatement = $pdo->prepare(
        "SELECT COUNT(*)
        FROM positions p
        LEFT JOIN departments d ON d.id = p.department_id
        {$whereClause}"
    );
    if ($likeTerm !== null) {
        $countStatement->bindValue(':search_title', $likeTerm, PDO::PARAM_STR);
        $countStatement->bindValue(':search_dept', $likeTerm, PDO::PARAM_STR);
    }
    if ($filterDepartmentId !== null) {
        $countStatement->bindValue(':filter_department_id', $filterDepartmentId, PDO::PARAM_INT);
    }
    $countStatement->execute();
    $totalRows = (int) $countStatement->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $pageNumber = min($pageNumber, $totalPages);
    $offset = ($pageNumber - 1) * $perPage;

    $salarySelect = $hasBaseSalary ? 'p.base_salary,' : '';
    $salaryGroupBy = $hasBaseSalary ? ', p.base_salary' : '';

    $positionsStatement = $pdo->prepare(
        "SELECT
            p.id,
            p.title,
            p.department_id,
            p.description,
            {$salarySelect}
            p.is_active,
            p.created_at,
            d.name AS department_name,
            COUNT(e.id) AS employee_count
        FROM positions p
        LEFT JOIN departments d ON d.id = p.department_id
        LEFT JOIN employees e ON e.position_id = p.id
        {$whereClause}
        GROUP BY p.id, p.title, p.department_id, p.description{$salaryGroupBy}, p.is_active, p.created_at, d.name
        ORDER BY p.title ASC, p.id ASC
        LIMIT :limit OFFSET :offset"
    );
    if ($likeTerm !== null) {
        $positionsStatement->bindValue(':search_title', $likeTerm, PDO::PARAM_STR);
        $positionsStatement->bindValue(':search_dept', $likeTerm, PDO::PARAM_STR);
    }
    if ($filterDepartmentId !== null) {
        $positionsStatement->bindValue(':filter_department_id', $filterDepartmentId, PDO::PARAM_INT);
    }
    $positionsStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $positionsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $positionsStatement->execute();
    $positionRows = $positionsStatement->fetchAll();

    if (is_array($positionRows)) {
        $positions = $positionRows;
    }
} catch (PDOException $exception) {
    error_log('Positions page query failed: ' . $exception->getMessage());
    $pageError = 'Position records are temporarily unavailable. Please try again later.';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS | Positions</title>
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
                            <i class="fa-solid fa-briefcase" aria-hidden="true"></i>
                            Role catalog
                        </p>
                        <h1 class="dashboard-title">Positions</h1>
                        <p class="dashboard-subtitle">
                            Define job positions, update role descriptions, and track staff assignments.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="departments.php" class="btn btn-sm btn-outline-secondary">
                            <i class="fa-solid fa-building me-1" aria-hidden="true"></i>
                            Manage Departments
                        </a>
                        <button
                            type="button"
                            class="btn btn-sm btn-primary"
                            data-bs-toggle="modal"
                            data-bs-target="#createPositionModal"
                        >
                            <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>
                            New Position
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

                <?php if ($deleteError !== null): ?>
                    <div class="alert alert-danger dashboard-flash" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <?= app_escape($deleteError) ?>
                    </div>
                <?php endif; ?>

                <?php if ($pageError !== null): ?>
                    <div class="alert alert-danger dashboard-error" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <span><?= app_escape($pageError) ?></span>
                    </div>
                <?php else: ?>
                    <?php
                    $hasActiveFilters = $searchQuery !== '' || $filterDepartmentId !== null;
                    $positionChips = [];
                    if ($searchQuery !== '') {
                        $positionChips[] = ['label' => 'Search: "' . $searchQuery . '"', 'remove' => ['q']];
                    }
                    if ($filterDepartmentId !== null) {
                        $chipDepartment = '#' . $filterDepartmentId;
                        foreach ($departments as $dept) {
                            if ((int) ($dept['id'] ?? 0) === $filterDepartmentId) {
                                $chipDepartment = (string) $dept['name'];
                            }
                        }
                        $positionChips[] = ['label' => 'Department: ' . $chipDepartment, 'remove' => ['department_id']];
                    }
                    ?>
                    <section class="dashboard-activity card shadow-sm" aria-labelledby="positions-list-title">
                        <div class="dashboard-activity-header">
                            <div class="dashboard-activity-heading">
                                <span class="dashboard-activity-icon" aria-hidden="true">
                                    <i class="fa-solid fa-id-badge"></i>
                                </span>
                                <div>
                                    <h2 class="dashboard-activity-title" id="positions-list-title">All positions</h2>
                                    <p class="dashboard-activity-subtitle tabular-num">
                                        <?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'position' : 'positions' ?>
                                        <?= $hasActiveFilters ? 'found' : 'defined' ?>
                                        <?php list_render_filter_count(count($positionChips)); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <form method="get" action="positions.php" class="filter-bar p-3 border-bottom bg-light-subtle" role="search" aria-label="Filter positions">
                            <input type="hidden" name="per_page" value="<?= $perPage ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-6 col-md-5 col-lg-4">
                                    <label for="positions-search" class="form-label small fw-semibold text-secondary mb-1">
                                        Search
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white">
                                            <i class="fa-solid fa-magnifying-glass text-secondary" aria-hidden="true"></i>
                                        </span>
                                        <input
                                            type="search"
                                            id="positions-search"
                                            name="q"
                                            class="form-control"
                                            placeholder="Search by title or department"
                                            value="<?= app_escape($searchQuery) ?>"
                                        >
                                    </div>
                                </div>
                                <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                                    <label for="positions-filter-department" class="form-label small fw-semibold text-secondary mb-1">
                                        Department
                                    </label>
                                    <select
                                        id="positions-filter-department"
                                        name="department_id"
                                        class="form-select form-select-sm"
                                    >
                                        <option value="">All departments</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <?php $deptOptionId = (int) ($dept['id'] ?? 0); ?>
                                            <option
                                                value="<?= app_escape((string) $deptOptionId) ?>"
                                                <?= $filterDepartmentId === $deptOptionId ? 'selected' : '' ?>
                                            >
                                                <?= app_escape((string) ($dept['name'] ?? '')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-md-auto d-flex flex-wrap gap-2">
                                    <?php list_render_filter_actions($hasActiveFilters, list_url('positions.php', ['per_page' => $perPage])); ?>
                                </div>
                            </div>
                        </form>
                        <?php list_render_filter_chips('positions.php', $currentFilterParams, $positionChips); ?>

                        <?php if ($positions === []): ?>
                            <div class="dashboard-empty-state">
                                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                <?php if ($hasActiveFilters): ?>
                                    <p class="dashboard-empty-title">No positions match your filters</p>
                                    <p class="dashboard-empty-text">
                                        Try adjusting your search term or department filter.
                                    </p>
                                    <a
                                        href="<?= app_escape(build_positions_url(['per_page' => $perPage], 1)) ?>"
                                        class="btn btn-sm btn-outline-secondary mt-3"
                                    >
                                        Clear filters
                                    </a>
                                <?php else: ?>
                                    <p class="dashboard-empty-title">No positions yet</p>
                                    <p class="dashboard-empty-text">
                                        Click &ldquo;New Position&rdquo; to create your first job position.
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 dashboard-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Title</th>
                                            <th scope="col">Department</th>
                                            <th scope="col">Description</th>
                                            <?php if ($hasBaseSalary): ?>
                                                <th scope="col" class="text-end">Base Salary</th>
                                            <?php endif; ?>
                                            <th scope="col">Staff</th>
                                            <th scope="col" class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($positions as $position): ?>
                                            <?php
                                            $posId = (int) ($position['id'] ?? 0);
                                            $posTitle = (string) ($position['title'] ?? '');
                                            $posDeptId = isset($position['department_id']) && $position['department_id'] !== null
                                                ? (string) $position['department_id']
                                                : '';
                                            $posDeptName = isset($position['department_name']) && is_string($position['department_name']) && $position['department_name'] !== ''
                                                ? $position['department_name']
                                                : '';
                                            $posDescription = isset($position['description']) && is_string($position['description'])
                                                ? trim($position['description'])
                                                : '';
                                            $posSalary = $hasBaseSalary ? (float) ($position['base_salary'] ?? 0) : 0.0;
                                            $employeeCount = (int) ($position['employee_count'] ?? 0);
                                            ?>
                                            <tr>
                                                <td class="fw-semibold"><?= app_escape($posTitle) ?></td>
                                                <td class="text-secondary">
                                                    <?= $posDeptName !== '' ? app_escape($posDeptName) : '<span class="text-muted fst-italic">Unassigned</span>' ?>
                                                </td>
                                                <td class="text-secondary text-wrap">
                                                    <?= $posDescription !== '' ? app_escape($posDescription) : '<span class="text-muted">No description</span>' ?>
                                                </td>
                                                <?php if ($hasBaseSalary): ?>
                                                    <td class="tabular-num text-end"><?= number_format($posSalary, 2) ?></td>
                                                <?php endif; ?>
                                                <td>
                                                    <span class="status-pill status-pill--neutral tabular-num">
                                                        <?= number_format($employeeCount) ?>
                                                        <?= $employeeCount === 1 ? 'employee' : 'employees' ?>
                                                    </span>
                                                </td>
                                                <td class="text-end">
                                                    <div class="d-inline-flex gap-1">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-primary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#editPositionModal"
                                                            aria-label="Edit <?= app_escape($posTitle) ?>"
                                                            title="Edit position"
                                                            data-position-id="<?= app_escape((string) $posId) ?>"
                                                            data-position-title="<?= app_escape($posTitle) ?>"
                                                            data-position-department-id="<?= app_escape($posDeptId) ?>"
                                                            data-position-description="<?= app_escape($posDescription) ?>"
                                                            <?php if ($hasBaseSalary): ?>
                                                            data-position-salary="<?= app_escape(number_format($posSalary, 2, '.', '')) ?>"
                                                            <?php endif; ?>
                                                        >
                                                            <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-danger"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#deletePositionModal"
                                                            aria-label="Delete <?= app_escape($posTitle) ?>"
                                                            title="Delete position"
                                                            data-position-id="<?= app_escape((string) $posId) ?>"
                                                            data-position-title="<?= app_escape($posTitle) ?>"
                                                            data-position-count="<?= app_escape((string) $employeeCount) ?>"
                                                        >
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
                            $showingEnd = min($totalRows, $offset + count($positions));
                            $paginationParams = [
                                'q' => $searchQuery,
                                'department_id' => $filterDepartmentId,
                                'per_page' => $perPage,
                            ];
                            $pageWindow = pagination_window($pageNumber, $totalPages);
                            ?>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 px-3 py-3 border-top">
                                <div class="d-flex flex-wrap align-items-center gap-3">
                                    <p class="text-secondary small mb-0 tabular-num">
                                        Showing <?= number_format($showingStart) ?>&ndash;<?= number_format($showingEnd) ?>
                                        of <?= number_format($totalRows) ?>
                                    </p>
                                    <form method="get" action="positions.php" class="d-inline-flex align-items-center gap-2">
                                        <?php if ($searchQuery !== ''): ?>
                                            <input type="hidden" name="q" value="<?= app_escape($searchQuery) ?>">
                                        <?php endif; ?>
                                        <?php if ($filterDepartmentId !== null): ?>
                                            <input type="hidden" name="department_id" value="<?= app_escape((string) $filterDepartmentId) ?>">
                                        <?php endif; ?>
                                        <label for="positions-per-page" class="text-secondary small mb-0">
                                            Rows per page
                                        </label>
                                        <select
                                            id="positions-per-page"
                                            name="per_page"
                                            class="form-select form-select-sm w-auto tabular-num"
                                            onchange="this.form.submit()"
                                        >
                                            <?php foreach ($allowedPageSizes as $size): ?>
                                                <option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>>
                                                    <?= $size ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </div>

                                <?php if ($totalPages > 1): ?>
                                    <nav aria-label="Positions pagination">
                                        <ul class="pagination pagination-sm mb-0">
                                            <li class="page-item<?= $pageNumber <= 1 ? ' disabled' : '' ?>">
                                                <a
                                                    class="page-link"
                                                    href="<?= app_escape(build_positions_url($paginationParams, max(1, $pageNumber - 1))) ?>"
                                                    <?= $pageNumber <= 1 ? 'tabindex="-1" aria-disabled="true"' : '' ?>
                                                >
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
                                                            href="<?= app_escape(build_positions_url($paginationParams, $pageNum)) ?>"
                                                            <?= $pageNum === $pageNumber ? 'aria-current="page"' : '' ?>
                                                        >
                                                            <?= $pageNum ?>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                            <li class="page-item<?= $pageNumber >= $totalPages ? ' disabled' : '' ?>">
                                                <a
                                                    class="page-link"
                                                    href="<?= app_escape(build_positions_url($paginationParams, min($totalPages, $pageNumber + 1))) ?>"
                                                    <?= $pageNumber >= $totalPages ? 'tabindex="-1" aria-disabled="true"' : '' ?>
                                                >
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

    <?php
    $positionModals = [
        'create' => [
            'id' => 'createPositionModal',
            'title' => 'New Position',
            'prefix' => 'create-position',
            'values' => $createValues,
            'error' => $createError,
            'submitIcon' => 'fa-solid fa-plus',
            'submitLabel' => 'Create Position',
        ],
        'update' => [
            'id' => 'editPositionModal',
            'title' => 'Edit Position',
            'prefix' => 'edit-position',
            'values' => $editValues,
            'error' => $editError,
            'submitIcon' => 'fa-solid fa-floppy-disk',
            'submitLabel' => 'Save Changes',
        ],
    ];
    ?>
    <?php foreach ($positionModals as $modalAction => $modal): ?>
        <?php $prefix = $modal['prefix']; ?>
        <div
            class="modal fade"
            id="<?= $modal['id'] ?>"
            tabindex="-1"
            aria-labelledby="<?= $modal['id'] ?>Label"
            aria-hidden="true"
        >
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="post" action="<?= app_escape($redirectUrl) ?>" novalidate>
                        <div class="modal-header">
                            <h2 class="modal-title fs-5 fw-bold" id="<?= $modal['id'] ?>Label"><?= app_escape($modal['title']) ?></h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                            <input type="hidden" name="action" value="<?= $modalAction ?>">
                            <?php if ($modalAction === 'update'): ?>
                                <input type="hidden" name="position_id" id="edit-position-id" value="<?= app_escape((string) $modal['values']['id']) ?>">
                            <?php endif; ?>

                            <?php if ($modal['error'] !== null): ?>
                                <div class="alert alert-danger d-flex align-items-start gap-2 mb-3" id="<?= $prefix ?>-error" role="alert">
                                    <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                                    <span><?= app_escape($modal['error']) ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="<?= $prefix ?>-title" class="form-label fw-semibold">
                                    Position Title <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="<?= $prefix ?>-title"
                                    name="title"
                                    class="form-control"
                                    maxlength="100"
                                    required
                                    placeholder="e.g., HR Officer"
                                    value="<?= app_escape((string) $modal['values']['title']) ?>"
                                >
                            </div>

                            <div class="mb-3">
                                <label for="<?= $prefix ?>-department" class="form-label fw-semibold">
                                    Department
                                </label>
                                <select id="<?= $prefix ?>-department" name="department_id" class="form-select">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <?php $deptOptionId = (string) ($dept['id'] ?? ''); ?>
                                        <option
                                            value="<?= app_escape($deptOptionId) ?>"
                                            <?= (string) $modal['values']['department_id'] === $deptOptionId ? 'selected' : '' ?>
                                        >
                                            <?= app_escape((string) ($dept['name'] ?? '')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php if ($hasBaseSalary): ?>
                                <div class="mb-3">
                                    <label for="<?= $prefix ?>-salary" class="form-label fw-semibold">
                                        Base Salary
                                    </label>
                                    <input
                                        type="number"
                                        id="<?= $prefix ?>-salary"
                                        name="base_salary"
                                        class="form-control tabular-num"
                                        min="0"
                                        step="0.01"
                                        value="<?= app_escape((string) $modal['values']['base_salary']) ?>"
                                    >
                                </div>
                            <?php endif; ?>

                            <div class="mb-0">
                                <label for="<?= $prefix ?>-description" class="form-label fw-semibold">
                                    Description
                                </label>
                                <textarea
                                    id="<?= $prefix ?>-description"
                                    name="description"
                                    class="form-control"
                                    rows="3"
                                    placeholder="Optional summary of responsibilities"
                                ><?= app_escape((string) $modal['values']['description']) ?></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">
                                <i class="<?= $modal['submitIcon'] ?> me-1" aria-hidden="true"></i>
                                <?= app_escape($modal['submitLabel']) ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div
        class="modal fade"
        id="deletePositionModal"
        tabindex="-1"
        aria-labelledby="deletePositionModalLabel"
        aria-hidden="true"
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="deletePositionModalLabel">Delete Position</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="position_id" id="delete-position-id" value="">
                        <p class="mb-2">
                            Are you sure you want to delete <strong id="delete-position-title">this position</strong>?
                        </p>
                        <p class="text-secondary small mb-0" id="delete-position-note">
                            This action cannot be undone.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fa-regular fa-trash-can me-1" aria-hidden="true"></i>
                            Delete Position
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php list_render_filter_script(); ?>
    <script>
        (function () {
            function hideError(id) {
                const el = document.getElementById(id);
                if (el) {
                    el.classList.add('d-none');
                }
            }

            const createModalEl = document.getElementById('createPositionModal');
            if (createModalEl) {
                createModalEl.addEventListener('show.bs.modal', function (event) {
                    if (event.relatedTarget) {
                        hideError('create-position-error');
                    }
                });

                <?php if ($reopenCreateModal): ?>
                new bootstrap.Modal(createModalEl).show();
                <?php endif; ?>
            }

            const editModalEl = document.getElementById('editPositionModal');
            if (editModalEl) {
                const idInput = document.getElementById('edit-position-id');
                const titleInput = document.getElementById('edit-position-title');
                const deptSelect = document.getElementById('edit-position-department');
                const descInput = document.getElementById('edit-position-description');
                const salaryInput = document.getElementById('edit-position-salary');

                editModalEl.addEventListener('show.bs.modal', function (event) {
                    const trigger = event.relatedTarget;
                    if (!trigger) {
                        return;
                    }

                    idInput.value = trigger.getAttribute('data-position-id') || '';
                    titleInput.value = trigger.getAttribute('data-position-title') || '';
                    deptSelect.value = trigger.getAttribute('data-position-department-id') || '';
                    descInput.value = trigger.getAttribute('data-position-description') || '';
                    if (salaryInput) {
                        salaryInput.value = trigger.getAttribute('data-position-salary') || '';
                    }

                    hideError('edit-position-error');
                });

                <?php if ($reopenEditModal): ?>
                new bootstrap.Modal(editModalEl).show();
                <?php endif; ?>
            }

            const deleteModalEl = document.getElementById('deletePositionModal');
            if (deleteModalEl) {
                const deleteIdInput = document.getElementById('delete-position-id');
                const deleteTitleEl = document.getElementById('delete-position-title');
                const deleteNoteEl = document.getElementById('delete-position-note');

                deleteModalEl.addEventListener('show.bs.modal', function (event) {
                    const trigger = event.relatedTarget;
                    if (!trigger) {
                        return;
                    }

                    const empCount = parseInt(trigger.getAttribute('data-position-count') || '0', 10);
                    deleteIdInput.value = trigger.getAttribute('data-position-id') || '';
                    deleteTitleEl.textContent = trigger.getAttribute('data-position-title') || 'this position';

                    if (empCount > 0) {
                        deleteNoteEl.textContent =
                            empCount + (empCount === 1 ? ' employee holds' : ' employees hold') +
                            ' this position and will become unassigned (no position). This action cannot be undone.';
                        deleteNoteEl.className = 'text-danger small mb-0';
                    } else {
                        deleteNoteEl.textContent = 'This action cannot be undone.';
                        deleteNoteEl.className = 'text-secondary small mb-0';
                    }
                });
            }
        })();
    </script>
</body>

</html>
