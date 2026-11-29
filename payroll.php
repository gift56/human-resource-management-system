<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/list_helpers.php';

$flash = app_take_flash();
$today = date('Y-m-d');
$currentMonth = date('Y-m');

const PAYROLL_MAX_CENTS = 999999999999; // DECIMAL(12,2) upper bound: 9,999,999,999.99
const PAYROLL_CURRENCY_SYMBOL = '₦'; // Nigerian Naira

$statusLabels = ['pending' => 'Pending', 'paid' => 'Paid'];
$statusPills = ['pending' => 'status-pill--pending', 'paid' => 'status-pill--paid'];

$pageError = null;
$createError = null;
$actionError = null;
$reopenCreateModal = false;
$createValues = [
    'employee_id' => '',
    'pay_month' => $currentMonth,
    'pay_date' => $today,
    'basic_salary' => '',
    'allowances' => '0.00',
    'deductions' => '0.00',
    'status' => 'pending',
];

$activeEmployees = [];
$allEmployees = [];
$payrollRows = [];
$summary = ['records' => 0, 'net' => '0.00', 'paid' => '0.00', 'pending' => '0.00'];

// ---- Filters ----
$filterEmployeeId = list_positive_int(list_input_string($_GET, 'employee_id'));
$filterMonth = list_input_string($_GET, 'pay_month');
$filterMonthStart = null;
if ($filterMonth !== '') {
    $filterMonthStart = payroll_month_start($filterMonth);
    if ($filterMonthStart === null) {
        $filterMonth = '';
    }
}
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
    'employee_id' => $filterEmployeeId,
    'pay_month' => $filterMonth,
    'status' => $filterStatus,
    'per_page' => $perPage,
];
$redirectUrl = list_url('payroll.php', $filterParams, $pageNumber);
$summaryMonth = $filterMonth !== '' ? $filterMonth : $currentMonth;

/**
 * Convert YYYY-MM to its first day (Y-m-d), or null if invalid.
 */
function payroll_month_start(string $month): ?string
{
    if (preg_match('/\A(\d{4})-(\d{2})\z/', $month, $m) !== 1) {
        return null;
    }

    $year = (int) $m[1];
    $mon = (int) $m[2];
    if ($year < 2000 || $year > 2100 || !checkdate($mon, 1, $year)) {
        return null;
    }

    return sprintf('%04d-%02d-01', $year, $mon);
}

/**
 * Parse a money string into integer cents. '' returns $emptyValue; invalid returns null.
 */
function payroll_cents(string $raw, ?int $emptyValue): ?int
{
    $raw = str_replace([',', ' '], '', $raw);
    if ($raw === '') {
        return $emptyValue;
    }

    if (preg_match('/\A(\d{1,10})(?:\.(\d{1,2}))?\z/', $raw, $m) !== 1) {
        return null;
    }

    $cents = ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');

    return $cents <= PAYROLL_MAX_CENTS ? $cents : null;
}

/**
 * Integer cents to a DECIMAL-safe string (e.g. 123450 -> "1234.50").
 */
function payroll_decimal(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

/**
 * Format a DECIMAL string for display with thousands separators, without float rounding.
 */
function payroll_money(string $decimal): string
{
    [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '00');

    return PAYROLL_CURRENCY_SYMBOL . number_format((int) $whole) . '.' . str_pad(substr($fraction, 0, 2), 2, '0');
}

try {
    $pdo = require __DIR__ . '/config/db.php';

    $salaryColumn = $pdo->query("SHOW COLUMNS FROM positions LIKE 'base_salary'");
    $hasBaseSalary = $salaryColumn !== false && $salaryColumn->fetch() !== false;

    // Active employees for the form, with a suggested basic salary.
    $activeEmployees = $pdo->query(
        "SELECT e.id, e.employee_code, e.first_name, e.last_name,
            d.name AS department_name, p.title AS position_title,
            " . ($hasBaseSalary ? 'p.base_salary' : 'NULL') . " AS position_salary,
            (SELECT pr.basic_salary FROM payroll pr
                WHERE pr.employee_id = e.id
                ORDER BY pr.pay_period_start DESC, pr.id DESC LIMIT 1) AS last_basic
        FROM employees e
        LEFT JOIN departments d ON d.id = e.department_id
        LEFT JOIN positions p ON p.id = e.position_id
        WHERE e.status = 'active'
        ORDER BY e.last_name ASC, e.first_name ASC, e.id ASC"
    )->fetchAll();
    $activeById = [];
    foreach ($activeEmployees as $emp) {
        $activeById[(int) $emp['id']] = $emp;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = list_input_string($_POST, 'action');

        if ($action === 'mark_paid') {
            $payrollId = list_positive_int(list_input_string($_POST, 'payroll_id'));
            if (!app_is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
                $actionError = 'Your session form token expired. Please refresh and try again.';
            } elseif ($payrollId === null) {
                $actionError = 'Invalid payroll record selected.';
            } else {
                $update = $pdo->prepare("UPDATE payroll SET status = 'paid' WHERE id = :id AND status = 'pending'");
                $update->execute([':id' => $payrollId]);

                if ($update->rowCount() === 1) {
                    $lookup = $pdo->prepare(
                        'SELECT e.first_name, e.last_name, p.pay_period_start
                        FROM payroll p JOIN employees e ON e.id = p.employee_id WHERE p.id = :id'
                    );
                    $lookup->execute([':id' => $payrollId]);
                    $row = $lookup->fetch();
                    app_set_flash('success', sprintf(
                        'Payroll for %s (%s) marked as paid.',
                        trim($row['first_name'] . ' ' . $row['last_name']),
                        list_format_date((string) $row['pay_period_start'], 'M Y')
                    ));
                    header('Location: ' . $redirectUrl);
                    exit();
                }

                $actionError = 'That payroll record is already paid or no longer exists.';
            }
        } else {
            $reopenCreateModal = true;
            $createValues = [
                'employee_id' => list_input_string($_POST, 'employee_id'),
                'pay_month' => list_input_string($_POST, 'pay_month'),
                'pay_date' => list_input_string($_POST, 'pay_date'),
                'basic_salary' => list_input_string($_POST, 'basic_salary'),
                'allowances' => list_input_string($_POST, 'allowances'),
                'deductions' => list_input_string($_POST, 'deductions'),
                'status' => list_input_string($_POST, 'status'),
            ];

            $employeeId = list_positive_int($createValues['employee_id']);
            $periodStart = payroll_month_start($createValues['pay_month']);
            $basic = payroll_cents($createValues['basic_salary'], null);
            $allowances = payroll_cents($createValues['allowances'], 0);
            $deductions = payroll_cents($createValues['deductions'], 0);

            if (!app_is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
                $createError = 'Your session form token expired. Please refresh and try again.';
            } elseif ($employeeId === null || !isset($activeById[$employeeId])) {
                $createError = 'Select a valid active employee.';
            } elseif ($periodStart === null) {
                $createError = 'Select a valid pay month.';
            } elseif (!list_is_valid_date($createValues['pay_date'])) {
                $createError = 'Enter a valid payment date.';
            } elseif ($createValues['pay_date'] < $periodStart) {
                $createError = 'Payment date cannot be before the start of the pay month.';
            } elseif ($basic === null || $allowances === null || $deductions === null) {
                $createError = 'Amounts must be non-negative numbers with at most 2 decimal places (e.g. 150000 or 150000.50).';
            } elseif ($basic <= 0) {
                $createError = 'Basic salary must be greater than zero.';
            } elseif ($deductions > $basic + $allowances) {
                $createError = 'Deductions cannot exceed basic salary plus allowances (net salary would be negative).';
            } elseif ($basic + $allowances - $deductions > PAYROLL_MAX_CENTS) {
                $createError = 'Net salary exceeds the maximum amount that can be stored.';
            } elseif (!array_key_exists($createValues['status'], $statusLabels)) {
                $createError = 'Select a valid payment status.';
            } else {
                $net = $basic + $allowances - $deductions;
                $periodEnd = (new DateTimeImmutable($periodStart))->format('Y-m-t');
                $employee = $activeById[$employeeId];
                $employeeName = trim($employee['first_name'] . ' ' . $employee['last_name']);
                $monthLabel = list_format_date($periodStart, 'M Y');

                $pdo->beginTransaction();
                try {
                    $exists = $pdo->prepare(
                        'SELECT id FROM payroll WHERE employee_id = :employee_id AND pay_period_start = :start FOR UPDATE'
                    );
                    $exists->execute([':employee_id' => $employeeId, ':start' => $periodStart]);

                    if ($exists->fetch() !== false) {
                        $pdo->rollBack();
                        $createError = sprintf('A payroll record for %s in %s already exists.', $employeeName, $monthLabel);
                    } else {
                        $insert = $pdo->prepare(
                            'INSERT INTO payroll
                                (employee_id, basic_salary, allowances, deductions, net_salary,
                                 pay_period_start, pay_period_end, pay_date, status)
                            VALUES
                                (:employee_id, :basic, :allowances, :deductions, :net,
                                 :start, :end, :pay_date, :status)'
                        );
                        $insert->execute([
                            ':employee_id' => $employeeId,
                            ':basic' => payroll_decimal($basic),
                            ':allowances' => payroll_decimal($allowances),
                            ':deductions' => payroll_decimal($deductions),
                            ':net' => payroll_decimal($net),
                            ':start' => $periodStart,
                            ':end' => $periodEnd,
                            ':pay_date' => $createValues['pay_date'],
                            ':status' => $createValues['status'],
                        ]);
                        $pdo->commit();

                        app_set_flash('success', sprintf(
                            'Payroll recorded for %s (%s): net %s.',
                            $employeeName,
                            $monthLabel,
                            payroll_money(payroll_decimal($net))
                        ));
                        header('Location: ' . $redirectUrl);
                        exit();
                    }
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                        throw $exception;
                    }
                    $createError = sprintf('A payroll record for %s in %s already exists.', $employeeName, $monthLabel);
                }
            }
        }
    }

    $allEmployees = $pdo->query(
        'SELECT id, employee_code, first_name, last_name, status FROM employees ORDER BY last_name ASC, first_name ASC, id ASC'
    )->fetchAll();

    // ---- Summary for the selected (or current) month ----
    $summaryStatement = $pdo->prepare(
        "SELECT
            COUNT(*) AS records,
            COALESCE(SUM(net_salary), 0) AS net,
            COALESCE(SUM(CASE WHEN status = 'paid' THEN net_salary ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN net_salary ELSE 0 END), 0) AS pending
        FROM payroll
        WHERE pay_period_start = :start"
    );
    $summaryStatement->execute([':start' => payroll_month_start($summaryMonth)]);
    $summaryRow = $summaryStatement->fetch();
    if ($summaryRow !== false) {
        $summary = [
            'records' => (int) $summaryRow['records'],
            'net' => (string) $summaryRow['net'],
            'paid' => (string) $summaryRow['paid'],
            'pending' => (string) $summaryRow['pending'],
        ];
    }

    // ---- History ----
    $where = [];
    $bindings = [];
    if ($filterEmployeeId !== null) {
        $where[] = 'p.employee_id = :employee_id';
        $bindings[':employee_id'] = [$filterEmployeeId, PDO::PARAM_INT];
    }
    if ($filterMonthStart !== null) {
        $where[] = 'p.pay_period_start = :start';
        $bindings[':start'] = [$filterMonthStart, PDO::PARAM_STR];
    }
    if ($filterStatus !== '') {
        $where[] = 'p.status = :status';
        $bindings[':status'] = [$filterStatus, PDO::PARAM_STR];
    }
    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $count = $pdo->prepare("SELECT COUNT(*) FROM payroll p {$whereSql}");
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
            p.id, p.basic_salary, p.allowances, p.deductions, p.net_salary,
            p.pay_period_start, p.pay_period_end, p.pay_date, p.status, p.created_at,
            e.employee_code, e.first_name, e.last_name,
            d.name AS department_name,
            pos.title AS position_title
        FROM payroll p
        JOIN employees e ON e.id = p.employee_id
        LEFT JOIN departments d ON d.id = e.department_id
        LEFT JOIN positions pos ON pos.id = e.position_id
        {$whereSql}
        ORDER BY p.pay_period_start DESC, p.pay_date DESC, p.id DESC
        LIMIT :limit OFFSET :offset"
    );
    foreach ($bindings as $name => [$value, $type]) {
        $list->bindValue($name, $value, $type);
    }
    $list->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $list->bindValue(':offset', $offset, PDO::PARAM_INT);
    $list->execute();
    $payrollRows = $list->fetchAll();
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Payroll page query failed: ' . $exception->getMessage());
    $pageError = 'Payroll records are temporarily unavailable. Please try again later.';
}

$hasActiveFilters = $filterEmployeeId !== null || $filterMonth !== '' || $filterStatus !== '';
$canCreate = $activeEmployees !== [];

$filterChips = [];
if ($filterEmployeeId !== null) {
    $employeeLabel = '#' . $filterEmployeeId;
    foreach ($allEmployees as $emp) {
        if ((int) $emp['id'] === $filterEmployeeId) {
            $employeeLabel = trim($emp['first_name'] . ' ' . $emp['last_name']);
        }
    }
    $filterChips[] = ['label' => 'Employee: ' . $employeeLabel, 'remove' => ['employee_id']];
}
if ($filterMonth !== '') {
    $filterChips[] = ['label' => 'Month: ' . list_format_date($filterMonth . '-01', 'F Y'), 'remove' => ['pay_month']];
}
if ($filterStatus !== '') {
    $filterChips[] = ['label' => 'Status: ' . $statusLabels[$filterStatus], 'remove' => ['status']];
}
$summaryMonthLabel = list_format_date($summaryMonth . '-01', 'F Y');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS | Payroll</title>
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
                            <i class="fa-solid fa-wallet" aria-hidden="true"></i>
                            Compensation
                        </p>
                        <h1 class="dashboard-title">Payroll</h1>
                        <p class="dashboard-subtitle">
                            Record monthly salaries, apply allowances and deductions, and track payment status.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-primary"
                            data-bs-toggle="modal"
                            data-bs-target="#createPayrollModal"
                            <?= $canCreate ? '' : 'disabled aria-disabled="true"' ?>
                        >
                            <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>
                            Record Payroll
                        </button>
                    </div>
                </div>

                <?php list_render_flash($flash); ?>

                <?php if ($actionError !== null): ?>
                    <div class="alert alert-danger dashboard-flash" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <?= app_escape($actionError) ?>
                    </div>
                <?php endif; ?>

                <?php if ($pageError === null && !$canCreate): ?>
                    <div class="alert alert-info dashboard-flash" role="status">
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        There are no active employees. <a href="employees.php">Register or activate an employee</a> to record payroll.
                    </div>
                <?php endif; ?>

                <?php if ($pageError !== null): ?>
                    <div class="alert alert-danger dashboard-error" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <span><?= app_escape($pageError) ?></span>
                    </div>
                <?php else: ?>
                    <p class="text-secondary small fw-semibold text-uppercase mb-2">
                        <?= app_escape($summaryMonthLabel) ?> summary
                    </p>
                    <div class="summary-strip mb-4" aria-label="Payroll summary for <?= app_escape($summaryMonthLabel) ?>">
                        <div class="summary-tile summary-tile--indigo">
                            <p class="summary-tile-label">Records</p>
                            <p class="summary-tile-value tabular-num"><?= number_format($summary['records']) ?></p>
                        </div>
                        <div class="summary-tile summary-tile--slate">
                            <p class="summary-tile-label">Total net</p>
                            <p class="summary-tile-value tabular-num"><?= app_escape(payroll_money($summary['net'])) ?></p>
                        </div>
                        <div class="summary-tile summary-tile--teal">
                            <p class="summary-tile-label">Paid</p>
                            <p class="summary-tile-value tabular-num"><?= app_escape(payroll_money($summary['paid'])) ?></p>
                        </div>
                        <div class="summary-tile summary-tile--amber">
                            <p class="summary-tile-label">Pending</p>
                            <p class="summary-tile-value tabular-num"><?= app_escape(payroll_money($summary['pending'])) ?></p>
                        </div>
                    </div>

                    <section class="dashboard-activity card shadow-sm" aria-labelledby="payroll-list-title">
                        <div class="dashboard-activity-header">
                            <div class="dashboard-activity-heading">
                                <span class="dashboard-activity-icon" aria-hidden="true">
                                    <i class="fa-solid fa-receipt"></i>
                                </span>
                                <div>
                                    <h2 class="dashboard-activity-title" id="payroll-list-title">Payment records</h2>
                                    <p class="dashboard-activity-subtitle tabular-num">
                                        <?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'record' : 'records' ?>
                                        <?= $hasActiveFilters ? 'found' : 'in total' ?>
                                        <?php list_render_filter_count(count($filterChips)); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <form method="get" action="payroll.php" class="filter-bar p-3 border-bottom bg-light-subtle" role="search" aria-label="Filter payment records">
                            <input type="hidden" name="per_page" value="<?= $perPage ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-6 col-lg-4">
                                    <label for="payroll-filter-employee" class="form-label small fw-semibold text-secondary mb-1">Employee</label>
                                    <select id="payroll-filter-employee" name="employee_id" class="form-select form-select-sm">
                                        <option value="">All employees</option>
                                        <?php foreach ($allEmployees as $emp): ?>
                                            <option value="<?= (int) $emp['id'] ?>" <?= $filterEmployeeId === (int) $emp['id'] ? 'selected' : '' ?>>
                                                <?= app_escape(trim($emp['first_name'] . ' ' . $emp['last_name'])) ?>
                                                (<?= app_escape((string) $emp['employee_code']) ?>)<?= $emp['status'] === 'inactive' ? ' — inactive' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6 col-sm-3 col-lg-2">
                                    <label for="payroll-filter-month" class="form-label small fw-semibold text-secondary mb-1">Pay month</label>
                                    <input type="month" id="payroll-filter-month" name="pay_month" class="form-control form-control-sm tabular-num"
                                        value="<?= app_escape($filterMonth) ?>">
                                </div>
                                <div class="col-6 col-sm-3 col-lg-2">
                                    <label for="payroll-filter-status" class="form-label small fw-semibold text-secondary mb-1">Status</label>
                                    <select id="payroll-filter-status" name="status" class="form-select form-select-sm">
                                        <option value="">All</option>
                                        <?php foreach ($statusLabels as $value => $label): ?>
                                            <option value="<?= $value ?>" <?= $filterStatus === $value ? 'selected' : '' ?>><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-lg-4 d-flex flex-wrap gap-2">
                                    <?php list_render_filter_actions($hasActiveFilters, list_url('payroll.php', ['per_page' => $perPage])); ?>
                                </div>
                            </div>
                        </form>
                        <?php list_render_filter_chips('payroll.php', $filterParams, $filterChips); ?>

                        <?php if ($payrollRows === []): ?>
                            <div class="dashboard-empty-state">
                                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                                <?php if ($hasActiveFilters): ?>
                                    <p class="dashboard-empty-title">No records match your filters</p>
                                    <p class="dashboard-empty-text">Try another employee, month, or status.</p>
                                    <a href="<?= app_escape(list_url('payroll.php', ['per_page' => $perPage])) ?>" class="btn btn-sm btn-outline-secondary mt-3">Clear filters</a>
                                <?php else: ?>
                                    <p class="dashboard-empty-title">No payroll records yet</p>
                                    <p class="dashboard-empty-text">Click &ldquo;Record Payroll&rdquo; to add the first salary payment.</p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 dashboard-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Employee</th>
                                            <th scope="col">Pay month</th>
                                            <th scope="col">Pay date</th>
                                            <th scope="col" class="text-end">Basic</th>
                                            <th scope="col" class="text-end">Allowances</th>
                                            <th scope="col" class="text-end">Deductions</th>
                                            <th scope="col" class="text-end">Net salary</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($payrollRows as $row): ?>
                                            <?php
                                            $name = trim($row['first_name'] . ' ' . $row['last_name']);
                                            $status = (string) $row['status'];
                                            $monthLabel = list_format_date((string) $row['pay_period_start'], 'M Y');
                                            $paidLabel = $name . ' — ' . $monthLabel . ' (net ' . payroll_money((string) $row['net_salary']) . ')';
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold"><?= app_escape($name) ?></div>
                                                    <div class="small text-secondary tabular-num">
                                                        <?= app_escape((string) $row['employee_code']) ?>
                                                        <?php if (!empty($row['department_name'])): ?>
                                                            &middot; <?= app_escape((string) $row['department_name']) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="tabular-num"><?= app_escape($monthLabel) ?></td>
                                                <td class="tabular-num"><?= app_escape(list_format_date((string) $row['pay_date'])) ?></td>
                                                <td class="tabular-num text-end"><?= app_escape(payroll_money((string) $row['basic_salary'])) ?></td>
                                                <td class="tabular-num text-end"><?= app_escape(payroll_money((string) $row['allowances'])) ?></td>
                                                <td class="tabular-num text-end"><?= app_escape(payroll_money((string) $row['deductions'])) ?></td>
                                                <td class="tabular-num text-end fw-bold"><?= app_escape(payroll_money((string) $row['net_salary'])) ?></td>
                                                <td>
                                                    <span class="status-pill <?= $statusPills[$status] ?? 'status-pill--neutral' ?>">
                                                        <?= app_escape($statusLabels[$status] ?? ucfirst($status)) ?>
                                                    </span>
                                                </td>
                                                <td class="text-end">
                                                    <div class="d-inline-flex align-items-center gap-1">
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-icon btn-outline-secondary"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#viewPayrollModal"
                                                        aria-label="View payroll for <?= app_escape($name) ?>, <?= app_escape($monthLabel) ?>"
                                                        title="View details"
                                                        data-payroll-id="<?= (int) $row['id'] ?>"
                                                        data-payroll-label="<?= app_escape($paidLabel) ?>"
                                                        data-name="<?= app_escape($name) ?>"
                                                        data-code="<?= app_escape((string) $row['employee_code']) ?>"
                                                        data-department="<?= app_escape((string) ($row['department_name'] ?? '')) ?>"
                                                        data-position="<?= app_escape((string) ($row['position_title'] ?? '')) ?>"
                                                        data-month="<?= app_escape(list_format_date((string) $row['pay_period_start'], 'F Y')) ?>"
                                                        data-period="<?= app_escape(list_format_date((string) $row['pay_period_start'], 'M j') . ' – ' . list_format_date((string) $row['pay_period_end'], 'M j, Y')) ?>"
                                                        data-pay-date="<?= app_escape(list_format_date((string) $row['pay_date'])) ?>"
                                                        data-created="<?= app_escape(list_format_date((string) $row['created_at'], 'M j, Y g:i A')) ?>"
                                                        data-status="<?= app_escape($status) ?>"
                                                        data-status-label="<?= app_escape($statusLabels[$status] ?? ucfirst($status)) ?>"
                                                        data-basic="<?= app_escape(payroll_money((string) $row['basic_salary'])) ?>"
                                                        data-allowances="<?= app_escape(payroll_money((string) $row['allowances'])) ?>"
                                                        data-deductions="<?= app_escape(payroll_money((string) $row['deductions'])) ?>"
                                                        data-net="<?= app_escape(payroll_money((string) $row['net_salary'])) ?>"
                                                    >
                                                        <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                    </button>
                                                    <?php if ($status === 'pending'): ?>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-success"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#markPaidModal"
                                                            data-payroll-id="<?= (int) $row['id'] ?>"
                                                            data-payroll-label="<?= app_escape($paidLabel) ?>"
                                                            aria-label="Mark payroll for <?= app_escape($name) ?>, <?= app_escape($monthLabel) ?> as paid"
                                                        >
                                                            <i class="fa-solid fa-check me-1" aria-hidden="true"></i>
                                                            Mark as Paid
                                                        </button>
                                                    <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php list_render_pagination_footer(
                                'payroll.php',
                                'payroll',
                                'Payroll pagination',
                                $filterParams,
                                $pageNumber,
                                $totalPages,
                                $totalRows,
                                $offset,
                                count($payrollRows)
                            ); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </main>

            <?php include __DIR__ . '/includes/footer.php'; ?>
        </div>
    </div>

    <div class="modal fade" id="createPayrollModal" tabindex="-1" aria-labelledby="createPayrollModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>" novalidate>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="createPayrollModalLabel">Record Payroll</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="create">

                        <?php if ($createError !== null): ?>
                            <div class="alert alert-danger d-flex align-items-start gap-2 mb-3" id="create-payroll-error" role="alert">
                                <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                                <span><?= app_escape($createError) ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="row g-3">
                            <div class="col-12">
                                <label for="payroll-employee" class="form-label fw-semibold">Employee <span class="text-danger">*</span></label>
                                <select id="payroll-employee" name="employee_id" class="form-select" required>
                                    <option value="">Select employee</option>
                                    <?php foreach ($activeEmployees as $emp): ?>
                                        <?php
                                        $suggested = $emp['position_salary'] !== null && (float) $emp['position_salary'] > 0
                                            ? (string) $emp['position_salary']
                                            : (string) ($emp['last_basic'] ?? '');
                                        $details = array_filter([(string) ($emp['department_name'] ?? ''), (string) ($emp['position_title'] ?? '')]);
                                        ?>
                                        <option
                                            value="<?= (int) $emp['id'] ?>"
                                            data-basic-salary="<?= app_escape($suggested) ?>"
                                            <?= $createValues['employee_id'] === (string) $emp['id'] ? 'selected' : '' ?>
                                        >
                                            <?= app_escape(trim($emp['first_name'] . ' ' . $emp['last_name'])) ?>
                                            (<?= app_escape((string) $emp['employee_code']) ?>)<?= $details !== [] ? ' — ' . app_escape(implode(' · ', $details)) : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text" id="payroll-basic-hint">
                                    Basic salary is pre-filled from the position&rsquo;s base salary or the employee&rsquo;s most recent payroll when available; you can change it.
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label for="payroll-month" class="form-label fw-semibold">Pay month <span class="text-danger">*</span></label>
                                <input type="month" id="payroll-month" name="pay_month" class="form-control tabular-num" required
                                    value="<?= app_escape($createValues['pay_month']) ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="payroll-date" class="form-label fw-semibold">Payment date <span class="text-danger">*</span></label>
                                <input type="date" id="payroll-date" name="pay_date" class="form-control tabular-num" required
                                    value="<?= app_escape($createValues['pay_date']) ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="payroll-status" class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                                <select id="payroll-status" name="status" class="form-select" required>
                                    <?php foreach ($statusLabels as $value => $label): ?>
                                        <option value="<?= $value ?>" <?= $createValues['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="payroll-basic" class="form-label fw-semibold">Basic salary <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text" aria-hidden="true">₦</span>
                                    <input type="text" inputmode="decimal" id="payroll-basic" name="basic_salary" class="form-control tabular-num text-end js-money"
                                    required autocomplete="off" placeholder="0.00" value="<?= app_escape($createValues['basic_salary']) ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label for="payroll-allowances" class="form-label fw-semibold">Allowances</label>
                                <div class="input-group">
                                    <span class="input-group-text" aria-hidden="true">₦</span>
                                    <input type="text" inputmode="decimal" id="payroll-allowances" name="allowances" class="form-control tabular-num text-end js-money"
                                    autocomplete="off" placeholder="0.00" value="<?= app_escape($createValues['allowances']) ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label for="payroll-deductions" class="form-label fw-semibold">Deductions</label>
                                <div class="input-group">
                                    <span class="input-group-text" aria-hidden="true">₦</span>
                                    <input type="text" inputmode="decimal" id="payroll-deductions" name="deductions" class="form-control tabular-num text-end js-money"
                                    autocomplete="off" placeholder="0.00" value="<?= app_escape($createValues['deductions']) ?>">
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="net-preview" id="net-preview" aria-live="polite">
                                    <div>
                                        <p class="net-preview-label">Net salary</p>
                                        <p class="net-preview-hint">Preview &mdash; calculated on save as basic + allowances &minus; deductions</p>
                                    </div>
                                    <p class="net-preview-value tabular-num" id="net-preview-value">₦0.00</p>
                                </div>
                                <p class="text-danger small mt-2 mb-0 d-none" id="net-preview-warning" role="alert">
                                    Deductions exceed basic salary plus allowances. Net salary cannot be negative.
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                            Save Payroll
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="viewPayrollModal" tabindex="-1" aria-labelledby="viewPayrollModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="viewPayrollModalLabel">Payment Details</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center flex-wrap gap-3 mb-3">
                        <span class="employee-avatar" id="view-payroll-initials" aria-hidden="true"></span>
                        <div>
                            <p class="fs-5 fw-bold mb-0" id="view-payroll-name"></p>
                            <p class="text-secondary small mb-0 tabular-num" id="view-payroll-code"></p>
                        </div>
                        <span class="status-pill ms-auto" id="view-payroll-status"></span>
                    </div>

                    <dl class="row employee-detail-list mb-3">
                        <dt class="col-sm-4">Department</dt>
                        <dd class="col-sm-8" id="view-payroll-department"></dd>
                        <dt class="col-sm-4">Position</dt>
                        <dd class="col-sm-8" id="view-payroll-position"></dd>
                        <dt class="col-sm-4">Pay month</dt>
                        <dd class="col-sm-8" id="view-payroll-month"></dd>
                        <dt class="col-sm-4">Pay period</dt>
                        <dd class="col-sm-8 tabular-num" id="view-payroll-period"></dd>
                        <dt class="col-sm-4">Payment date</dt>
                        <dd class="col-sm-8 tabular-num" id="view-payroll-pay-date"></dd>
                        <dt class="col-sm-4">Recorded on</dt>
                        <dd class="col-sm-8 tabular-num mb-0" id="view-payroll-created"></dd>
                    </dl>

                    <table class="table payslip-table mb-0">
                        <caption class="visually-hidden">Salary breakdown</caption>
                        <tbody>
                            <tr>
                                <th scope="row">Basic salary</th>
                                <td class="tabular-num text-end" id="view-payroll-basic"></td>
                            </tr>
                            <tr>
                                <th scope="row"><span class="payslip-sign" aria-hidden="true">+</span> Allowances</th>
                                <td class="tabular-num text-end" id="view-payroll-allowances"></td>
                            </tr>
                            <tr>
                                <th scope="row"><span class="payslip-sign" aria-hidden="true">&minus;</span> Deductions</th>
                                <td class="tabular-num text-end" id="view-payroll-deductions"></td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="payslip-net">
                                <th scope="row">Net salary</th>
                                <td class="tabular-num text-end" id="view-payroll-net"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-success d-none" id="view-payroll-mark-paid">
                        <i class="fa-solid fa-check me-1" aria-hidden="true"></i>
                        Mark as Paid
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="markPaidModal" tabindex="-1" aria-labelledby="markPaidModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="markPaidModalLabel">Mark as Paid</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="mark_paid">
                        <input type="hidden" name="payroll_id" id="mark-paid-id" value="">
                        <p class="mb-2">Confirm payment for <strong id="mark-paid-label">this record</strong>?</p>
                        <p class="text-secondary small mb-0">Paid records are final and cannot be changed back to pending.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fa-solid fa-check me-1" aria-hidden="true"></i>
                            Mark as Paid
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
            // Parse money input to integer cents (null when invalid), mirroring server rules.
            function toCents(value, emptyValue) {
                const raw = (value || '').replace(/[,\s]/g, '');
                if (raw === '') {
                    return emptyValue;
                }
                const m = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(raw);
                if (!m) {
                    return null;
                }
                return parseInt(m[1], 10) * 100 + parseInt((m[2] || '0').padEnd(2, '0'), 10);
            }

            function formatCents(cents) {
                const sign = cents < 0 ? '-' : '';
                const abs = Math.abs(cents);
                const whole = Math.floor(abs / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                return sign + '₦' + whole + '.' + String(abs % 100).padStart(2, '0');
            }

            const basic = document.getElementById('payroll-basic');
            const allowances = document.getElementById('payroll-allowances');
            const deductions = document.getElementById('payroll-deductions');
            const preview = document.getElementById('net-preview');
            const previewValue = document.getElementById('net-preview-value');
            const warning = document.getElementById('net-preview-warning');
            const employee = document.getElementById('payroll-employee');

            function updatePreview() {
                const b = toCents(basic.value, 0);
                const a = toCents(allowances.value, 0);
                const d = toCents(deductions.value, 0);
                if (b === null || a === null || d === null) {
                    previewValue.textContent = '—';
                    preview.classList.remove('net-preview--negative');
                    warning.classList.add('d-none');
                    return;
                }
                const net = b + a - d;
                previewValue.textContent = formatCents(net);
                preview.classList.toggle('net-preview--negative', net < 0);
                warning.classList.toggle('d-none', net >= 0);
            }

            if (basic && allowances && deductions) {
                [basic, allowances, deductions].forEach(function (input) {
                    input.addEventListener('input', updatePreview);
                });
                updatePreview();
            }

            let lastSuggested = '';
            if (employee) {
                employee.addEventListener('change', function () {
                    const option = employee.selectedOptions[0];
                    const suggested = option ? (option.getAttribute('data-basic-salary') || '') : '';
                    if (basic.value === '' || basic.value === lastSuggested) {
                        basic.value = suggested;
                        lastSuggested = suggested;
                        updatePreview();
                    }
                });
            }

            const createModalEl = document.getElementById('createPayrollModal');
            if (createModalEl) {
                createModalEl.addEventListener('show.bs.modal', function (event) {
                    if (event.relatedTarget) {
                        const err = document.getElementById('create-payroll-error');
                        if (err) {
                            err.classList.add('d-none');
                        }
                    }
                });
                <?php if ($reopenCreateModal): ?>
                new bootstrap.Modal(createModalEl).show();
                <?php endif; ?>
            }

            const viewModalEl = document.getElementById('viewPayrollModal');
            if (viewModalEl) {
                const markPaidBtn = document.getElementById('view-payroll-mark-paid');
                const setText = function (id, value, fallback) {
                    document.getElementById(id).textContent = value !== '' ? value : (fallback || '—');
                };

                viewModalEl.addEventListener('show.bs.modal', function (event) {
                    const t = event.relatedTarget;
                    if (!t) {
                        return;
                    }
                    const get = function (name) {
                        return t.getAttribute(name) || '';
                    };
                    const name = get('data-name');
                    setText('view-payroll-name', name);
                    document.getElementById('view-payroll-initials').textContent = name
                        .split(/\s+/).filter(Boolean).slice(0, 2)
                        .map(function (part) { return part.charAt(0); }).join('').toUpperCase();
                    setText('view-payroll-code', get('data-code'));
                    setText('view-payroll-department', get('data-department'), 'Unassigned');
                    setText('view-payroll-position', get('data-position'), 'Unassigned');
                    setText('view-payroll-month', get('data-month'));
                    setText('view-payroll-period', get('data-period'));
                    setText('view-payroll-pay-date', get('data-pay-date'));
                    setText('view-payroll-created', get('data-created'));
                    setText('view-payroll-basic', get('data-basic'));
                    setText('view-payroll-allowances', get('data-allowances'));
                    setText('view-payroll-deductions', get('data-deductions'));
                    setText('view-payroll-net', get('data-net'));

                    const status = get('data-status');
                    const statusEl = document.getElementById('view-payroll-status');
                    statusEl.textContent = get('data-status-label');
                    statusEl.className = 'status-pill ms-auto ' + (status === 'paid' ? 'status-pill--paid' : 'status-pill--pending');

                    markPaidBtn.classList.toggle('d-none', status !== 'pending');
                    markPaidBtn.setAttribute('data-payroll-id', get('data-payroll-id'));
                    markPaidBtn.setAttribute('data-payroll-label', get('data-payroll-label'));
                });

                // Hand off to the existing CSRF-protected confirmation modal.
                markPaidBtn.addEventListener('click', function () {
                    viewModalEl.addEventListener('hidden.bs.modal', function handoff() {
                        viewModalEl.removeEventListener('hidden.bs.modal', handoff);
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('markPaidModal')).show(markPaidBtn);
                    });
                    bootstrap.Modal.getInstance(viewModalEl).hide();
                });
            }

            const paidModalEl = document.getElementById('markPaidModal');
            if (paidModalEl) {
                paidModalEl.addEventListener('show.bs.modal', function (event) {
                    const t = event.relatedTarget;
                    if (!t) {
                        return;
                    }
                    document.getElementById('mark-paid-id').value = t.getAttribute('data-payroll-id') || '';
                    document.getElementById('mark-paid-label').textContent = t.getAttribute('data-payroll-label') || 'this record';
                });
            }
        })();
    </script>
</body>

</html>
