<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/list_helpers.php';

$flash = app_take_flash();

$emptyValues = [
    'id' => '',
    'employee_code' => '',
    'first_name' => '',
    'last_name' => '',
    'email' => '',
    'phone' => '',
    'hire_date' => '',
    'department_id' => '',
    'position_id' => '',
    'status' => 'active',
];
$createValues = $emptyValues;
$editValues = $emptyValues;
$createError = null;
$editError = null;
$deleteError = null;
$reopenCreateModal = false;
$reopenEditModal = false;
$pageError = null;

$departments = [];
$positions = [];
$employees = [];
$suggestedCode = 'EMP-0001';

$statusLabels = ['active' => 'Active', 'inactive' => 'Inactive'];

// ---- List filters (GET) ----
$searchQuery = list_input_string($_GET, 'q');
if (mb_strlen($searchQuery) > 100) {
    $searchQuery = mb_substr($searchQuery, 0, 100);
}
$filterDepartmentId = list_positive_int(list_input_string($_GET, 'department_id'));
$filterStatus = list_input_string($_GET, 'status');
if (!array_key_exists($filterStatus, $statusLabels)) {
    $filterStatus = '';
}
$perPage = list_per_page($_GET);
$pageNumber = list_page_number($_GET);
$totalRows = 0;
$totalPages = 1;
$offset = 0;

$filterParams = [
    'q' => $searchQuery,
    'department_id' => $filterDepartmentId,
    'status' => $filterStatus,
    'per_page' => $perPage,
];
$redirectUrl = list_url('employees.php', $filterParams, $pageNumber);

/**
 * Validate employee form input.
 *
 * @param array<string, mixed> $post
 * @param array<int, array<string, mixed>> $departments
 * @param array<int, array<string, mixed>> $positions
 * @return array{values: array<string, string>, error: ?string, data: ?array<string, mixed>}
 */
function validate_employee_input(array $post, array $departments, array $positions): array
{
    $values = [
        'id' => list_input_string($post, 'employee_id'),
        'employee_code' => '', // System-assigned; never read from the client.
        'first_name' => list_input_string($post, 'first_name'),
        'last_name' => list_input_string($post, 'last_name'),
        'email' => strtolower(list_input_string($post, 'email')),
        'phone' => list_input_string($post, 'phone'),
        'hire_date' => list_input_string($post, 'hire_date'),
        'department_id' => list_input_string($post, 'department_id'),
        'position_id' => list_input_string($post, 'position_id'),
        'status' => list_input_string($post, 'status'),
    ];

    $fail = static fn (string $message): array => ['values' => $values, 'error' => $message, 'data' => null];

    if ($values['first_name'] === '' || $values['last_name'] === '') {
        return $fail('First name and last name are required.');
    }
    if (mb_strlen($values['first_name']) > 50 || mb_strlen($values['last_name']) > 50) {
        return $fail('First and last names must be 50 characters or fewer.');
    }
    if ($values['email'] === '') {
        return $fail('Email address is required.');
    }
    if (mb_strlen($values['email']) > 100 || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
        return $fail('Enter a valid email address (100 characters max).');
    }
    if ($values['phone'] !== '' && (mb_strlen($values['phone']) > 20 || preg_match('/\A[0-9+()\-\s]+\z/', $values['phone']) !== 1)) {
        return $fail('Phone may contain only digits, spaces, +, -, and parentheses (20 characters max).');
    }
    if ($values['hire_date'] === '' || !list_is_valid_date($values['hire_date'])) {
        return $fail('Enter a valid hire date.');
    }
    if ($values['hire_date'] > date('Y-m-d')) {
        return $fail('Hire date cannot be in the future.');
    }

    $departmentId = list_positive_int($values['department_id']);
    $departmentExists = false;
    foreach ($departments as $dept) {
        if ($departmentId !== null && (int) $dept['id'] === $departmentId) {
            $departmentExists = true;
            break;
        }
    }
    if (!$departmentExists) {
        return $fail('Select a valid department.');
    }

    $positionId = list_positive_int($values['position_id']);
    $position = null;
    foreach ($positions as $pos) {
        if ($positionId !== null && (int) $pos['id'] === $positionId) {
            $position = $pos;
            break;
        }
    }
    if ($position === null) {
        return $fail('Select a valid position.');
    }
    if ($position['department_id'] !== null && (int) $position['department_id'] !== $departmentId) {
        return $fail('The selected position does not belong to the selected department.');
    }

    if (!in_array($values['status'], ['active', 'inactive'], true)) {
        return $fail('Select a valid status.');
    }

    return [
        'values' => $values,
        'error' => null,
        'data' => [
            ':first_name' => $values['first_name'],
            ':last_name' => $values['last_name'],
            ':email' => $values['email'],
            ':phone' => $values['phone'] !== '' ? $values['phone'] : null,
            ':hire_date' => $values['hire_date'],
            ':department_id' => $departmentId,
            ':position_id' => $positionId,
            ':status' => $values['status'],
        ],
    ];
}

/**
 * Next sequential employee code (EMP-0001, EMP-0002, ...), based on existing EMP-#### codes.
 */
function employee_next_code(PDO $pdo): string
{
    $next = (int) $pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(employee_code, 5) AS UNSIGNED)), 0) + 1
        FROM employees
        WHERE employee_code REGEXP '^EMP-[0-9]+$'"
    )->fetchColumn();

    return sprintf('EMP-%04d', $next);
}

function employee_is_code_collision(PDOException $exception): bool
{
    $info = $exception->errorInfo;

    return is_array($info)
        && (int) ($info[1] ?? 0) === 1062
        && str_contains((string) ($info[2] ?? ''), 'uk_employee_code');
}

/**
 * Map a duplicate-key PDOException to a friendly message, or null if not a duplicate.
 */
function employee_duplicate_message(PDOException $exception): ?string
{
    $info = $exception->errorInfo;
    if (!is_array($info) || (int) ($info[1] ?? 0) !== 1062) {
        return null;
    }

    $message = (string) ($info[2] ?? '');
    if (str_contains($message, 'uk_employee_code')) {
        return 'Could not assign a unique employee code. Please try again.';
    }
    if (str_contains($message, 'email')) {
        return 'That email address is already registered to another employee.';
    }

    return 'An employee with these details already exists.';
}

try {
    $pdo = require __DIR__ . '/config/db.php';

    $departments = $pdo->query('SELECT id, name FROM departments ORDER BY name ASC, id ASC')->fetchAll();
    $positions = $pdo->query('SELECT id, title, department_id FROM positions ORDER BY title ASC, id ASC')->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = list_input_string($_POST, 'action');
        if (!in_array($action, ['create', 'update', 'delete'], true)) {
            $action = 'create';
        }

        if (!app_is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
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
        } elseif ($action === 'delete') {
            $employeeId = list_positive_int(list_input_string($_POST, 'employee_id'));
            if ($employeeId === null) {
                $deleteError = 'Invalid employee selected for deletion.';
            } else {
                $lookup = $pdo->prepare('SELECT first_name, last_name FROM employees WHERE id = :id LIMIT 1');
                $lookup->execute([':id' => $employeeId]);
                $target = $lookup->fetch();

                if ($target === false) {
                    $deleteError = 'The selected employee no longer exists.';
                } else {
                    $fullName = trim($target['first_name'] . ' ' . $target['last_name']);
                    $payrollCheck = $pdo->prepare('SELECT COUNT(*) FROM payroll WHERE employee_id = :id');
                    $payrollCheck->execute([':id' => $employeeId]);

                    if ((int) $payrollCheck->fetchColumn() > 0) {
                        $deleteError = sprintf(
                            '%s has payroll records and cannot be deleted. Set their status to Inactive instead.',
                            $fullName
                        );
                    } else {
                        try {
                            // attendance rows are removed by ON DELETE CASCADE.
                            $delete = $pdo->prepare('DELETE FROM employees WHERE id = :id');
                            $delete->execute([':id' => $employeeId]);
                            app_set_flash('success', sprintf('Employee "%s" was deleted.', $fullName));
                            header('Location: ' . $redirectUrl);
                            exit();
                        } catch (PDOException $exception) {
                            if ((int) ($exception->errorInfo[1] ?? 0) === 1451) {
                                $deleteError = sprintf(
                                    '%s has related records and cannot be deleted. Set their status to Inactive instead.',
                                    $fullName
                                );
                            } else {
                                throw $exception;
                            }
                        }
                    }
                }
            }
        } else {
            $result = validate_employee_input($_POST, $departments, $positions);
            $isUpdate = $action === 'update';

            if ($isUpdate) {
                $editValues = $result['values'];
                $reopenEditModal = true;
            } else {
                $createValues = $result['values'];
                $reopenCreateModal = true;
            }

            $formError = $result['error'];
            $employeeId = $isUpdate ? list_positive_int($result['values']['id']) : null;

            if ($formError === null && $isUpdate && $employeeId === null) {
                $formError = 'Invalid employee selected for update.';
            }

            if ($isUpdate && $employeeId !== null) {
                // Keep the permanent code for the read-only badge if the modal reopens.
                $exists = $pdo->prepare('SELECT employee_code FROM employees WHERE id = :id LIMIT 1');
                $exists->execute([':id' => $employeeId]);
                $existingCode = $exists->fetchColumn();
                if ($existingCode === false) {
                    $formError ??= 'The selected employee no longer exists.';
                } else {
                    $editValues['employee_code'] = (string) $existingCode;
                }
            }

            if ($formError === null && $result['data'] !== null) {
                try {
                    if ($isUpdate) {
                        // employee_code is intentionally not updatable.
                        $statement = $pdo->prepare(
                            'UPDATE employees
                            SET first_name = :first_name,
                                last_name = :last_name,
                                email = :email,
                                phone = :phone,
                                hire_date = :hire_date,
                                department_id = :department_id,
                                position_id = :position_id,
                                status = :status
                            WHERE id = :id'
                        );
                        $statement->execute($result['data'] + [':id' => $employeeId]);
                        $flashMessage = sprintf(
                            'Employee "%s %s" was updated.',
                            $result['values']['first_name'],
                            $result['values']['last_name']
                        );
                    } else {
                        $insert = $pdo->prepare(
                            'INSERT INTO employees
                                (employee_code, first_name, last_name, email, phone, hire_date, department_id, position_id, status)
                            VALUES
                                (:employee_code, :first_name, :last_name, :email, :phone, :hire_date, :department_id, :position_id, :status)'
                        );
                        $assignedCode = null;
                        for ($attempt = 1; $attempt <= 5 && $assignedCode === null; $attempt++) {
                            $pdo->beginTransaction();
                            try {
                                $candidate = employee_next_code($pdo);
                                $insert->execute($result['data'] + [':employee_code' => $candidate]);
                                $pdo->commit();
                                $assignedCode = $candidate;
                            } catch (PDOException $exception) {
                                $pdo->rollBack();
                                // Another request took this code first: regenerate and retry.
                                if (!employee_is_code_collision($exception) || $attempt === 5) {
                                    throw $exception;
                                }
                            }
                        }
                        $flashMessage = sprintf(
                            'Employee "%s %s" was registered as %s.',
                            $result['values']['first_name'],
                            $result['values']['last_name'],
                            (string) $assignedCode
                        );
                    }

                    app_set_flash('success', $flashMessage);
                    header('Location: ' . $redirectUrl);
                    exit();
                } catch (PDOException $exception) {
                    $duplicate = employee_duplicate_message($exception);
                    if ($duplicate === null) {
                        throw $exception;
                    }
                    $formError = $duplicate;
                }
            }

            if ($isUpdate) {
                $editError = $formError;
            } else {
                $createError = $formError;
            }
        }
    }

    // Preview of the next code (the real one is assigned at insert time).
    $suggestedCode = employee_next_code($pdo);

    // ---- List query ----
    $where = [];
    $bindings = [];
    if ($searchQuery !== '') {
        $where[] = "(CONCAT(e.first_name, ' ', e.last_name) LIKE :q_name ESCAPE '!'
            OR e.employee_code LIKE :q_code ESCAPE '!'
            OR e.email LIKE :q_email ESCAPE '!')";
        $like = '%' . list_escape_like($searchQuery) . '%';
        $bindings[':q_name'] = [$like, PDO::PARAM_STR];
        $bindings[':q_code'] = [$like, PDO::PARAM_STR];
        $bindings[':q_email'] = [$like, PDO::PARAM_STR];
    }
    if ($filterDepartmentId !== null) {
        $where[] = 'e.department_id = :department_id';
        $bindings[':department_id'] = [$filterDepartmentId, PDO::PARAM_INT];
    }
    if ($filterStatus !== '') {
        $where[] = 'e.status = :status';
        $bindings[':status'] = [$filterStatus, PDO::PARAM_STR];
    }
    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $count = $pdo->prepare("SELECT COUNT(*) FROM employees e {$whereSql}");
    foreach ($bindings as $name => [$value, $type]) {
        $count->bindValue($name, $value, $type);
    }
    $count->execute();
    $totalRows = (int) $count->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $pageNumber = min($pageNumber, $totalPages);
    $offset = ($pageNumber - 1) * $perPage;

    $list = $pdo->prepare(
        "SELECT
            e.id, e.employee_code, e.first_name, e.last_name, e.email, e.phone,
            e.hire_date, e.department_id, e.position_id, e.status, e.created_at,
            d.name AS department_name,
            p.title AS position_title,
            (SELECT COUNT(*) FROM attendance a WHERE a.employee_id = e.id) AS attendance_count,
            (SELECT COUNT(*) FROM payroll pr WHERE pr.employee_id = e.id) AS payroll_count
        FROM employees e
        LEFT JOIN departments d ON d.id = e.department_id
        LEFT JOIN positions p ON p.id = e.position_id
        {$whereSql}
        ORDER BY e.last_name ASC, e.first_name ASC, e.id ASC
        LIMIT :limit OFFSET :offset"
    );
    foreach ($bindings as $name => [$value, $type]) {
        $list->bindValue($name, $value, $type);
    }
    $list->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $list->bindValue(':offset', $offset, PDO::PARAM_INT);
    $list->execute();
    $employees = $list->fetchAll();
} catch (PDOException $exception) {
    error_log('Employees page query failed: ' . $exception->getMessage());
    $pageError = 'Employee records are temporarily unavailable. Please try again later.';
}

$hasActiveFilters = $searchQuery !== '' || $filterDepartmentId !== null || $filterStatus !== '';
$canCreate = $departments !== [] && $positions !== [];

$filterChips = [];
if ($searchQuery !== '') {
    $filterChips[] = ['label' => 'Search: "' . $searchQuery . '"', 'remove' => ['q']];
}
if ($filterDepartmentId !== null) {
    $departmentName = '#' . $filterDepartmentId;
    foreach ($departments as $dept) {
        if ((int) $dept['id'] === $filterDepartmentId) {
            $departmentName = (string) $dept['name'];
        }
    }
    $filterChips[] = ['label' => 'Department: ' . $departmentName, 'remove' => ['department_id']];
}
if ($filterStatus !== '') {
    $filterChips[] = ['label' => 'Status: ' . $statusLabels[$filterStatus], 'remove' => ['status']];
}
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS | Employees</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=9" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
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
                            <i class="fa-solid fa-users" aria-hidden="true"></i>
                            People directory
                        </p>
                        <h1 class="dashboard-title">Employees</h1>
                        <p class="dashboard-subtitle">
                            Register staff, keep their details current, and manage department and position assignments.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-primary"
                            data-bs-toggle="modal"
                            data-bs-target="#createEmployeeModal"
                            <?= $canCreate ? '' : 'disabled aria-disabled="true"' ?>
                        >
                            <i class="fa-solid fa-user-plus me-1" aria-hidden="true"></i>
                            Add Employee
                        </button>
                    </div>
                </div>

                <?php list_render_flash($flash); ?>

                <?php if ($deleteError !== null): ?>
                    <div class="alert alert-danger dashboard-flash" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <?= app_escape($deleteError) ?>
                    </div>
                <?php endif; ?>

                <?php if ($pageError === null && !$canCreate): ?>
                    <div class="alert alert-info dashboard-flash" role="status">
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        Create at least one <a href="departments.php">department</a> and
                        <a href="positions.php">position</a> before registering employees.
                    </div>
                <?php endif; ?>

                <?php if ($pageError !== null): ?>
                    <div class="alert alert-danger dashboard-error" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <span><?= app_escape($pageError) ?></span>
                    </div>
                <?php else: ?>
                    <section class="dashboard-activity card shadow-sm" aria-labelledby="employees-list-title">
                        <div class="dashboard-activity-header">
                            <div class="dashboard-activity-heading">
                                <span class="dashboard-activity-icon" aria-hidden="true">
                                    <i class="fa-solid fa-address-book"></i>
                                </span>
                                <div>
                                    <h2 class="dashboard-activity-title" id="employees-list-title">All employees</h2>
                                    <p class="dashboard-activity-subtitle tabular-num">
                                        <?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'employee' : 'employees' ?>
                                        <?= $hasActiveFilters ? 'found' : 'registered' ?>
                                        <?php list_render_filter_count(count($filterChips)); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <form method="get" action="employees.php" class="filter-bar p-3 border-bottom bg-light-subtle" role="search" aria-label="Filter employees">
                            <input type="hidden" name="per_page" value="<?= $perPage ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-6 col-lg-4">
                                    <label for="employees-search" class="form-label small fw-semibold text-secondary mb-1">
                                        Search
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white">
                                            <i class="fa-solid fa-magnifying-glass text-secondary" aria-hidden="true"></i>
                                        </span>
                                        <input
                                            type="search"
                                            id="employees-search"
                                            name="q"
                                            class="form-control"
                                            maxlength="100"
                                            placeholder="Search by name, code, or email"
                                            value="<?= app_escape($searchQuery) ?>"
                                        >
                                    </div>
                                </div>
                                <div class="col-12 col-sm-6 col-lg-3">
                                    <label for="employees-filter-department" class="form-label small fw-semibold text-secondary mb-1">
                                        Department
                                    </label>
                                    <select id="employees-filter-department" name="department_id" class="form-select form-select-sm">
                                        <option value="">All departments</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option
                                                value="<?= (int) $dept['id'] ?>"
                                                <?= $filterDepartmentId === (int) $dept['id'] ? 'selected' : '' ?>
                                            ><?= app_escape((string) $dept['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6 col-lg-2">
                                    <label for="employees-filter-status" class="form-label small fw-semibold text-secondary mb-1">
                                        Status
                                    </label>
                                    <select id="employees-filter-status" name="status" class="form-select form-select-sm">
                                        <option value="">All statuses</option>
                                        <?php foreach ($statusLabels as $value => $label): ?>
                                            <option value="<?= $value ?>" <?= $filterStatus === $value ? 'selected' : '' ?>><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6 col-lg-3 d-flex gap-2">
                                    <?php list_render_filter_actions($hasActiveFilters, list_url('employees.php', ['per_page' => $perPage])); ?>
                                </div>
                            </div>
                        </form>
                        <?php list_render_filter_chips('employees.php', $filterParams, $filterChips); ?>

                        <?php if ($employees === []): ?>
                            <div class="dashboard-empty-state">
                                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                <?php if ($hasActiveFilters): ?>
                                    <p class="dashboard-empty-title">No employees match your filters</p>
                                    <p class="dashboard-empty-text">Try a different search term, department, or status.</p>
                                    <a href="<?= app_escape(list_url('employees.php', ['per_page' => $perPage])) ?>" class="btn btn-sm btn-outline-secondary mt-3">Clear all filters</a>
                                <?php else: ?>
                                    <p class="dashboard-empty-title">No employees yet</p>
                                    <p class="dashboard-empty-text">Click &ldquo;Add Employee&rdquo; to register your first staff member.</p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 dashboard-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Code</th>
                                            <th scope="col">Employee</th>
                                            <th scope="col">Department</th>
                                            <th scope="col">Position</th>
                                            <th scope="col">Hire date</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($employees as $employee): ?>
                                            <?php
                                            $empId = (int) $employee['id'];
                                            $fullName = trim($employee['first_name'] . ' ' . $employee['last_name']);
                                            $deptName = (string) ($employee['department_name'] ?? '');
                                            $posTitle = (string) ($employee['position_title'] ?? '');
                                            $status = (string) ($employee['status'] ?? 'active');
                                            $statusLabel = $statusLabels[$status] ?? 'Unknown';
                                            $pillClass = $status === 'active' ? 'status-pill--present' : 'status-pill--neutral';
                                            $hireDisplay = list_format_date((string) $employee['hire_date']);
                                            $dataAttrs = sprintf(
                                                'data-employee-id="%s" data-employee-code="%s" data-first-name="%s" data-last-name="%s" '
                                                . 'data-email="%s" data-phone="%s" data-hire-date="%s" data-hire-display="%s" '
                                                . 'data-department-id="%s" data-department-name="%s" data-position-id="%s" '
                                                . 'data-position-title="%s" data-status="%s" data-status-label="%s" data-created="%s"',
                                                $empId,
                                                app_escape((string) $employee['employee_code']),
                                                app_escape((string) $employee['first_name']),
                                                app_escape((string) $employee['last_name']),
                                                app_escape((string) $employee['email']),
                                                app_escape((string) ($employee['phone'] ?? '')),
                                                app_escape((string) $employee['hire_date']),
                                                app_escape($hireDisplay),
                                                app_escape((string) ($employee['department_id'] ?? '')),
                                                app_escape($deptName),
                                                app_escape((string) ($employee['position_id'] ?? '')),
                                                app_escape($posTitle),
                                                app_escape($status),
                                                app_escape($statusLabel),
                                                app_escape(list_format_date((string) $employee['created_at']))
                                            );
                                            ?>
                                            <tr>
                                                <td class="tabular-num fw-semibold"><?= app_escape((string) $employee['employee_code']) ?></td>
                                                <td>
                                                    <div class="fw-semibold"><?= app_escape($fullName) ?></div>
                                                    <div class="small text-secondary"><?= app_escape((string) $employee['email']) ?></div>
                                                </td>
                                                <td class="text-secondary">
                                                    <?= $deptName !== '' ? app_escape($deptName) : '<span class="text-muted fst-italic">Unassigned</span>' ?>
                                                </td>
                                                <td class="text-secondary">
                                                    <?= $posTitle !== '' ? app_escape($posTitle) : '<span class="text-muted fst-italic">Unassigned</span>' ?>
                                                </td>
                                                <td class="tabular-num"><?= app_escape($hireDisplay) ?></td>
                                                <td><span class="status-pill <?= $pillClass ?>"><?= app_escape($statusLabel) ?></span></td>
                                                <td class="text-end">
                                                    <div class="d-inline-flex gap-1">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-secondary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#viewEmployeeModal"
                                                            aria-label="View details for <?= app_escape($fullName) ?>"
                                                            title="View details"
                                                            <?= $dataAttrs ?>
                                                        >
                                                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-primary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#editEmployeeModal"
                                                            aria-label="Edit <?= app_escape($fullName) ?>"
                                                            title="Edit employee"
                                                            <?= $dataAttrs ?>
                                                        >
                                                            <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-icon btn-outline-danger"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#deleteEmployeeModal"
                                                            aria-label="Delete <?= app_escape($fullName) ?>"
                                                            title="Delete employee"
                                                            data-employee-id="<?= $empId ?>"
                                                            data-employee-name="<?= app_escape($fullName) ?>"
                                                            data-attendance-count="<?= (int) $employee['attendance_count'] ?>"
                                                            data-payroll-count="<?= (int) $employee['payroll_count'] ?>"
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

                            <?php list_render_pagination_footer(
                                'employees.php',
                                'employees',
                                'Employees pagination',
                                $filterParams,
                                $pageNumber,
                                $totalPages,
                                $totalRows,
                                $offset,
                                count($employees)
                            ); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </main>

            <?php include __DIR__ . '/includes/footer.php'; ?>
        </div>
    </div>

    <?php
    $employeeModals = [
        'create' => [
            'id' => 'createEmployeeModal',
            'title' => 'Add Employee',
            'prefix' => 'create-employee',
            'values' => $createValues,
            'error' => $createError,
            'submitIcon' => 'fa-solid fa-user-plus',
            'submitLabel' => 'Register Employee',
        ],
        'update' => [
            'id' => 'editEmployeeModal',
            'title' => 'Edit Employee',
            'prefix' => 'edit-employee',
            'values' => $editValues,
            'error' => $editError,
            'submitIcon' => 'fa-solid fa-floppy-disk',
            'submitLabel' => 'Save Changes',
        ],
    ];
    ?>
    <?php foreach ($employeeModals as $modalAction => $modal): ?>
        <?php $prefix = $modal['prefix']; $v = $modal['values']; ?>
        <div class="modal fade" id="<?= $modal['id'] ?>" tabindex="-1" aria-labelledby="<?= $modal['id'] ?>Label" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <form method="post" action="<?= app_escape($redirectUrl) ?>" novalidate>
                        <div class="modal-header">
                            <h2 class="modal-title fs-5 fw-bold d-flex align-items-center flex-wrap gap-2" id="<?= $modal['id'] ?>Label">
                                <?= app_escape($modal['title']) ?>
                                <?php if ($modalAction === 'update'): ?>
                                    <span class="employee-code-badge tabular-num" id="edit-employee-code-badge" title="Employee code (permanent)"><?= app_escape((string) $v['employee_code']) ?></span>
                                <?php endif; ?>
                            </h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                            <input type="hidden" name="action" value="<?= $modalAction ?>">
                            <?php if ($modalAction === 'update'): ?>
                                <input type="hidden" name="employee_id" id="edit-employee-id" value="<?= app_escape((string) $v['id']) ?>">
                            <?php endif; ?>

                            <?php if ($modal['error'] !== null): ?>
                                <div class="alert alert-danger d-flex align-items-start gap-2 mb-3" id="<?= $prefix ?>-error" role="alert">
                                    <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                                    <span><?= app_escape($modal['error']) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($modalAction === 'create'): ?>
                                <div class="auto-code-note mb-3">
                                    <i class="fa-solid fa-id-card" aria-hidden="true"></i>
                                    <span>Employee code will be assigned automatically (next: <strong class="tabular-num"><?= app_escape($suggestedCode) ?></strong>).</span>
                                </div>
                            <?php endif; ?>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-first-name" class="form-label fw-semibold">First Name <span class="text-danger">*</span></label>
                                    <input type="text" id="<?= $prefix ?>-first-name" name="first_name" class="form-control" maxlength="50" required
                                        autocomplete="off" value="<?= app_escape((string) $v['first_name']) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-last-name" class="form-label fw-semibold">Last Name <span class="text-danger">*</span></label>
                                    <input type="text" id="<?= $prefix ?>-last-name" name="last_name" class="form-control" maxlength="50" required
                                        autocomplete="off" value="<?= app_escape((string) $v['last_name']) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-email" class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                                    <input type="email" id="<?= $prefix ?>-email" name="email" class="form-control" maxlength="100" required
                                        autocomplete="off" value="<?= app_escape((string) $v['email']) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-phone" class="form-label fw-semibold">Phone</label>
                                    <input type="tel" id="<?= $prefix ?>-phone" name="phone" class="form-control tabular-num" maxlength="20"
                                        autocomplete="off" value="<?= app_escape((string) $v['phone']) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-hire-date" class="form-label fw-semibold">Hire Date <span class="text-danger">*</span></label>
                                    <input type="date" id="<?= $prefix ?>-hire-date" name="hire_date" class="form-control tabular-num" required
                                        max="<?= $today ?>" value="<?= app_escape((string) $v['hire_date']) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-department" class="form-label fw-semibold">Department <span class="text-danger">*</span></label>
                                    <select id="<?= $prefix ?>-department" name="department_id" class="form-select js-department-select" required
                                        data-position-target="<?= $prefix ?>-position">
                                        <option value="">Select department</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?= (int) $dept['id'] ?>" <?= (string) $v['department_id'] === (string) $dept['id'] ? 'selected' : '' ?>>
                                                <?= app_escape((string) $dept['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-position" class="form-label fw-semibold">Position <span class="text-danger">*</span></label>
                                    <select id="<?= $prefix ?>-position" name="position_id" class="form-select" required>
                                        <option value="">Select position</option>
                                        <?php foreach ($positions as $pos): ?>
                                            <option
                                                value="<?= (int) $pos['id'] ?>"
                                                data-department-id="<?= app_escape((string) ($pos['department_id'] ?? '')) ?>"
                                                <?= (string) $v['position_id'] === (string) $pos['id'] ? 'selected' : '' ?>
                                            ><?= app_escape((string) $pos['title']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Only positions for the selected department are listed.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="<?= $prefix ?>-status" class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                                    <select id="<?= $prefix ?>-status" name="status" class="form-select" required>
                                        <?php foreach ($statusLabels as $value => $label): ?>
                                            <option value="<?= $value ?>" <?= (string) $v['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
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

    <div class="modal fade" id="viewEmployeeModal" tabindex="-1" aria-labelledby="viewEmployeeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="viewEmployeeModalLabel">Employee Details</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="employee-avatar" id="view-employee-initials" aria-hidden="true"></span>
                        <div>
                            <p class="fs-5 fw-bold mb-0" id="view-employee-name"></p>
                            <p class="text-secondary small mb-0 tabular-num" id="view-employee-code"></p>
                        </div>
                        <span class="status-pill ms-auto" id="view-employee-status"></span>
                    </div>
                    <dl class="row employee-detail-list mb-0">
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8"><a id="view-employee-email" href="#"></a></dd>
                        <dt class="col-sm-4">Phone</dt>
                        <dd class="col-sm-8 tabular-num" id="view-employee-phone"></dd>
                        <dt class="col-sm-4">Department</dt>
                        <dd class="col-sm-8" id="view-employee-department"></dd>
                        <dt class="col-sm-4">Position</dt>
                        <dd class="col-sm-8" id="view-employee-position"></dd>
                        <dt class="col-sm-4">Hire date</dt>
                        <dd class="col-sm-8 tabular-num" id="view-employee-hire"></dd>
                        <dt class="col-sm-4">Record created</dt>
                        <dd class="col-sm-8 tabular-num mb-0" id="view-employee-created"></dd>
                    </dl>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="deleteEmployeeModal" tabindex="-1" aria-labelledby="deleteEmployeeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="deleteEmployeeModalLabel">Delete Employee</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="employee_id" id="delete-employee-id" value="">
                        <p class="mb-2">Are you sure you want to delete <strong id="delete-employee-name">this employee</strong>?</p>
                        <p class="text-secondary small mb-0" id="delete-employee-note">This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger" id="delete-employee-submit">
                            <i class="fa-regular fa-trash-can me-1" aria-hidden="true"></i>
                            Delete Employee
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

            // Narrow the position list to the chosen department (plus global positions).
            function syncPositions(deptSelect, keepSelection) {
                const posSelect = document.getElementById(deptSelect.getAttribute('data-position-target'));
                if (!posSelect) {
                    return;
                }
                const deptId = deptSelect.value;
                Array.prototype.forEach.call(posSelect.options, function (option) {
                    if (option.value === '') {
                        return;
                    }
                    const optDept = option.getAttribute('data-department-id') || '';
                    const visible = deptId !== '' && (optDept === '' || optDept === deptId);
                    option.hidden = !visible;
                    option.disabled = !visible;
                });
                const selected = posSelect.selectedOptions[0];
                if (!keepSelection || (selected && selected.disabled)) {
                    posSelect.value = '';
                }
            }

            document.querySelectorAll('.js-department-select').forEach(function (select) {
                syncPositions(select, true);
                select.addEventListener('change', function () {
                    syncPositions(select, false);
                });
            });

            const createModalEl = document.getElementById('createEmployeeModal');
            if (createModalEl) {
                createModalEl.addEventListener('show.bs.modal', function (event) {
                    if (event.relatedTarget) {
                        hideError('create-employee-error');
                    }
                });
                <?php if ($reopenCreateModal): ?>
                new bootstrap.Modal(createModalEl).show();
                <?php endif; ?>
            }

            const editModalEl = document.getElementById('editEmployeeModal');
            if (editModalEl) {
                const fieldMap = {
                    'edit-employee-id': 'data-employee-id',
                    'edit-employee-first-name': 'data-first-name',
                    'edit-employee-last-name': 'data-last-name',
                    'edit-employee-email': 'data-email',
                    'edit-employee-phone': 'data-phone',
                    'edit-employee-hire-date': 'data-hire-date',
                    'edit-employee-status': 'data-status',
                    'edit-employee-department': 'data-department-id'
                };
                editModalEl.addEventListener('show.bs.modal', function (event) {
                    const trigger = event.relatedTarget;
                    if (!trigger) {
                        return;
                    }
                    Object.keys(fieldMap).forEach(function (id) {
                        const input = document.getElementById(id);
                        if (input) {
                            input.value = trigger.getAttribute(fieldMap[id]) || '';
                        }
                    });
                    document.getElementById('edit-employee-code-badge').textContent = trigger.getAttribute('data-employee-code') || '';
                    const deptSelect = document.getElementById('edit-employee-department');
                    syncPositions(deptSelect, false);
                    document.getElementById('edit-employee-position').value = trigger.getAttribute('data-position-id') || '';
                    hideError('edit-employee-error');
                });
                <?php if ($reopenEditModal): ?>
                new bootstrap.Modal(editModalEl).show();
                <?php endif; ?>
            }

            const viewModalEl = document.getElementById('viewEmployeeModal');
            if (viewModalEl) {
                viewModalEl.addEventListener('show.bs.modal', function (event) {
                    const t = event.relatedTarget;
                    if (!t) {
                        return;
                    }
                    const get = function (name, fallback) {
                        const value = t.getAttribute(name) || '';
                        return value !== '' ? value : (fallback || '—');
                    };
                    const first = t.getAttribute('data-first-name') || '';
                    const last = t.getAttribute('data-last-name') || '';
                    document.getElementById('view-employee-name').textContent = (first + ' ' + last).trim();
                    document.getElementById('view-employee-initials').textContent =
                        (first.charAt(0) + last.charAt(0)).toUpperCase();
                    document.getElementById('view-employee-code').textContent = get('data-employee-code');
                    const email = t.getAttribute('data-email') || '';
                    const emailLink = document.getElementById('view-employee-email');
                    emailLink.textContent = email;
                    emailLink.setAttribute('href', 'mailto:' + email);
                    document.getElementById('view-employee-phone').textContent = get('data-phone', 'Not provided');
                    document.getElementById('view-employee-department').textContent = get('data-department-name', 'Unassigned');
                    document.getElementById('view-employee-position').textContent = get('data-position-title', 'Unassigned');
                    document.getElementById('view-employee-hire').textContent = get('data-hire-display');
                    document.getElementById('view-employee-created').textContent = get('data-created');
                    const statusEl = document.getElementById('view-employee-status');
                    statusEl.textContent = get('data-status-label');
                    statusEl.className = 'status-pill ms-auto ' +
                        (t.getAttribute('data-status') === 'active' ? 'status-pill--present' : 'status-pill--neutral');
                });
            }

            const deleteModalEl = document.getElementById('deleteEmployeeModal');
            if (deleteModalEl) {
                deleteModalEl.addEventListener('show.bs.modal', function (event) {
                    const t = event.relatedTarget;
                    if (!t) {
                        return;
                    }
                    const attendance = parseInt(t.getAttribute('data-attendance-count') || '0', 10);
                    const payroll = parseInt(t.getAttribute('data-payroll-count') || '0', 10);
                    const note = document.getElementById('delete-employee-note');
                    const submit = document.getElementById('delete-employee-submit');
                    document.getElementById('delete-employee-id').value = t.getAttribute('data-employee-id') || '';
                    document.getElementById('delete-employee-name').textContent = t.getAttribute('data-employee-name') || 'this employee';

                    if (payroll > 0) {
                        note.textContent = 'This employee has ' + payroll + ' payroll ' + (payroll === 1 ? 'record' : 'records') +
                            ' and cannot be deleted. Edit the employee and set their status to Inactive instead.';
                        note.className = 'text-danger small mb-0';
                        submit.disabled = true;
                    } else if (attendance > 0) {
                        note.textContent = attendance + ' attendance ' + (attendance === 1 ? 'record' : 'records') +
                            ' for this employee will also be permanently deleted. This action cannot be undone.';
                        note.className = 'text-danger small mb-0';
                        submit.disabled = false;
                    } else {
                        note.textContent = 'This action cannot be undone.';
                        note.className = 'text-secondary small mb-0';
                        submit.disabled = false;
                    }
                });
            }
        })();
    </script>
</body>

</html>
