<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/list_helpers.php';

$flash = app_take_flash();
$today = date('Y-m-d');

$statusLabels = ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent'];
$statusPills = ['present' => 'status-pill--present', 'late' => 'status-pill--late', 'absent' => 'status-pill--absent'];

$pageError = null;
$sheetError = null;
$sheetRowErrors = [];
$submittedEntries = null;
$editError = null;
$reopenEditModal = false;
$editValues = ['id' => '', 'employee' => '', 'date' => '', 'status' => '', 'check_in' => '', 'check_out' => '', 'notes' => ''];

$departments = [];
$allEmployees = [];
$sheetRows = [];
$historyRows = [];
$summary = ['present' => 0, 'late' => 0, 'absent' => 0, 'unmarked' => 0];

// ---- Marking sheet params ----
$sheetDate = list_input_string($_GET, 'date');
if (!list_is_valid_date($sheetDate) || $sheetDate > $today) {
    $sheetDate = $today;
}
$sheetDepartmentId = list_positive_int(list_input_string($_GET, 'mark_department_id'));

// ---- History params ----
// Date range: explicit from/to win; both cleared (or all_dates=1) means all history;
// otherwise default to the last 30 days (default is not written into URLs).
$historyFrom = list_input_string($_GET, 'from');
$historyTo = list_input_string($_GET, 'to');
$historyFrom = list_is_valid_date($historyFrom) ? $historyFrom : '';
$historyTo = list_is_valid_date($historyTo) ? $historyTo : '';
if ($historyFrom !== '' && $historyTo !== '' && $historyFrom > $historyTo) {
    [$historyFrom, $historyTo] = [$historyTo, $historyFrom];
}
$dateKeysSubmitted = array_key_exists('from', $_GET) || array_key_exists('to', $_GET);
$allDates = ($historyFrom === '' && $historyTo === '')
    && (list_input_string($_GET, 'all_dates') === '1' || $dateKeysSubmitted);
$datesDefaulted = $historyFrom === '' && $historyTo === '' && !$allDates;
$historyQueryFrom = $datesDefaulted ? date('Y-m-d', strtotime('-29 days')) : $historyFrom;
$historyQueryTo = $datesDefaulted ? $today : $historyTo;
$historyEmployeeId = list_positive_int(list_input_string($_GET, 'employee_id'));
$historyDepartmentId = list_positive_int(list_input_string($_GET, 'department_id'));
$historyStatus = list_input_string($_GET, 'status');
if (!array_key_exists($historyStatus, $statusLabels)) {
    $historyStatus = '';
}
$perPage = list_per_page($_GET);
$pageNumber = list_page_number($_GET);
$totalRows = 0;
$totalPages = 1;
$offset = 0;

$sheetParams = ['date' => $sheetDate === $today ? '' : $sheetDate, 'mark_department_id' => $sheetDepartmentId];
$historyParams = [
    'from' => $historyFrom,
    'to' => $historyTo,
    'all_dates' => $allDates ? '1' : '',
    'employee_id' => $historyEmployeeId,
    'department_id' => $historyDepartmentId,
    'status' => $historyStatus,
    'per_page' => $perPage,
];
$allParams = $sheetParams + $historyParams;
$redirectUrl = list_url('attendance.php', $allParams, $pageNumber);

/**
 * Normalize an optional HH:MM[:SS] time to HH:MM:00, '' when empty, or null when invalid.
 */
function attendance_time(string $raw): ?string
{
    if ($raw === '') {
        return '';
    }

    if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?\z/', $raw, $m) !== 1) {
        return null;
    }

    return sprintf('%s:%s:00', $m[1], $m[2]);
}

/**
 * Validate one attendance entry. Returns [error|null, clean values].
 *
 * @return array{0: ?string, 1: array{status: string, check_in: ?string, check_out: ?string, notes: ?string}}
 */
function attendance_validate_entry(string $status, string $checkIn, string $checkOut, string $notes): array
{
    $clean = ['status' => $status, 'check_in' => null, 'check_out' => null, 'notes' => null];

    if (!in_array($status, ['present', 'late', 'absent'], true)) {
        return ['Choose Present, Late, or Absent.', $clean];
    }

    if (mb_strlen($notes) > 255) {
        return ['Notes must be 255 characters or fewer.', $clean];
    }
    $clean['notes'] = $notes !== '' ? $notes : null;

    if ($status === 'absent') {
        return [null, $clean];
    }

    $in = attendance_time($checkIn);
    $out = attendance_time($checkOut);
    if ($in === null || $out === null) {
        return ['Enter times in HH:MM format.', $clean];
    }
    if ($in !== '' && $out !== '' && $out <= $in) {
        return ['Check-out must be later than check-in.', $clean];
    }

    $clean['check_in'] = $in !== '' ? $in : null;
    $clean['check_out'] = $out !== '' ? $out : null;

    return [null, $clean];
}

function attendance_short_time(?string $time): string
{
    return $time !== null && $time !== '' ? substr($time, 0, 5) : '';
}

try {
    $pdo = require __DIR__ . '/config/db.php';

    $departments = $pdo->query('SELECT id, name FROM departments ORDER BY name ASC, id ASC')->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = list_input_string($_POST, 'action');

        if ($action === 'save_day') {
            $postDate = list_input_string($_POST, 'date');
            $rawEntries = isset($_POST['entries']) && is_array($_POST['entries']) ? $_POST['entries'] : [];
            $submittedEntries = [];

            if (!app_is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
                $sheetError = 'Your session form token expired. Please refresh and try again.';
            } elseif (!list_is_valid_date($postDate)) {
                $sheetError = 'Select a valid attendance date.';
            } elseif ($postDate > $today) {
                $sheetError = 'Attendance cannot be recorded for a future date.';
            } else {
                $sheetDate = $postDate;
                $sheetParams['date'] = $sheetDate === $today ? '' : $sheetDate;
                $allParams = $sheetParams + $historyParams;
                $redirectUrl = list_url('attendance.php', $allParams, $pageNumber);

                $activeStatement = $pdo->query(
                    "SELECT id, first_name, last_name FROM employees WHERE status = 'active'"
                );
                $activeNames = [];
                foreach ($activeStatement->fetchAll() as $row) {
                    $activeNames[(int) $row['id']] = trim($row['first_name'] . ' ' . $row['last_name']);
                }

                $toSave = [];
                $unmarked = 0;
                foreach ($rawEntries as $rawId => $entry) {
                    $employeeId = list_positive_int((string) $rawId);
                    if ($employeeId === null || !is_array($entry)) {
                        $sheetError = 'The attendance sheet contained an invalid employee. Please reload and try again.';
                        break;
                    }

                    $status = list_input_string($entry, 'status');
                    $checkIn = list_input_string($entry, 'check_in');
                    $checkOut = list_input_string($entry, 'check_out');
                    $notes = list_input_string($entry, 'notes');
                    $submittedEntries[$employeeId] = [
                        'status' => $status,
                        'check_in' => $checkIn,
                        'check_out' => $checkOut,
                        'notes' => $notes,
                    ];

                    if (!isset($activeNames[$employeeId])) {
                        $sheetError = 'The attendance sheet included an employee who is not active. Please reload and try again.';
                        break;
                    }

                    if ($status === '') {
                        $unmarked++;
                        continue;
                    }

                    [$entryError, $clean] = attendance_validate_entry($status, $checkIn, $checkOut, $notes);
                    if ($entryError !== null) {
                        $sheetRowErrors[$employeeId] = $activeNames[$employeeId] . ': ' . $entryError;
                        continue;
                    }

                    $toSave[$employeeId] = $clean;
                }

                if ($sheetError === null && $sheetRowErrors !== []) {
                    $sheetError = 'Nothing was saved. Fix the highlighted rows and submit again.';
                }

                if ($sheetError === null && $toSave === []) {
                    $sheetError = 'Mark at least one employee before saving.';
                }

                if ($sheetError === null) {
                    $upsert = $pdo->prepare(
                        'INSERT INTO attendance (employee_id, date, status, check_in_time, check_out_time, notes)
                        VALUES (:employee_id, :date, :status, :check_in, :check_out, :notes)
                        ON DUPLICATE KEY UPDATE
                            status = VALUES(status),
                            check_in_time = VALUES(check_in_time),
                            check_out_time = VALUES(check_out_time),
                            notes = VALUES(notes)'
                    );

                    $inserted = 0;
                    $updated = 0;
                    $unchanged = 0;

                    $pdo->beginTransaction();
                    try {
                        foreach ($toSave as $employeeId => $clean) {
                            $upsert->execute([
                                ':employee_id' => $employeeId,
                                ':date' => $sheetDate,
                                ':status' => $clean['status'],
                                ':check_in' => $clean['check_in'],
                                ':check_out' => $clean['check_out'],
                                ':notes' => $clean['notes'],
                            ]);
                            // MariaDB: 1 = inserted, 2 = updated, 0 = identical values.
                            match ($upsert->rowCount()) {
                                1 => $inserted++,
                                2 => $updated++,
                                default => $unchanged++,
                            };
                        }
                        $pdo->commit();
                    } catch (PDOException $exception) {
                        $pdo->rollBack();
                        throw $exception;
                    }

                    $parts = [];
                    if ($inserted > 0) {
                        $parts[] = $inserted . ' new';
                    }
                    if ($updated > 0) {
                        $parts[] = $updated . ' updated';
                    }
                    if ($unchanged > 0) {
                        $parts[] = $unchanged . ' unchanged';
                    }
                    if ($unmarked > 0) {
                        $parts[] = $unmarked . ' not marked';
                    }

                    app_set_flash('success', sprintf(
                        'Attendance saved for %s: %s.',
                        list_format_date($sheetDate),
                        implode(', ', $parts)
                    ));
                    header('Location: ' . $redirectUrl);
                    exit();
                }
            }
        } elseif ($action === 'update') {
            $reopenEditModal = true;
            $attendanceId = list_positive_int(list_input_string($_POST, 'attendance_id'));
            $editValues = [
                'id' => (string) ($attendanceId ?? ''),
                'employee' => '',
                'date' => '',
                'status' => list_input_string($_POST, 'status'),
                'check_in' => list_input_string($_POST, 'check_in'),
                'check_out' => list_input_string($_POST, 'check_out'),
                'notes' => list_input_string($_POST, 'notes'),
            ];

            $record = false;
            if ($attendanceId !== null) {
                $lookup = $pdo->prepare(
                    'SELECT a.id, a.date, e.first_name, e.last_name
                    FROM attendance a
                    JOIN employees e ON e.id = a.employee_id
                    WHERE a.id = :id
                    LIMIT 1'
                );
                $lookup->execute([':id' => $attendanceId]);
                $record = $lookup->fetch();
            }

            if ($record !== false) {
                $editValues['employee'] = trim($record['first_name'] . ' ' . $record['last_name']);
                $editValues['date'] = list_format_date((string) $record['date']);
            }

            if (!app_is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
                $editError = 'Your session form token expired. Please refresh and try again.';
            } elseif ($record === false) {
                $editError = 'The selected attendance record no longer exists.';
            } else {
                [$entryError, $clean] = attendance_validate_entry(
                    $editValues['status'],
                    $editValues['check_in'],
                    $editValues['check_out'],
                    $editValues['notes']
                );

                if ($entryError !== null) {
                    $editError = $entryError;
                } else {
                    $update = $pdo->prepare(
                        'UPDATE attendance
                        SET status = :status, check_in_time = :check_in, check_out_time = :check_out, notes = :notes
                        WHERE id = :id'
                    );
                    $update->execute([
                        ':status' => $clean['status'],
                        ':check_in' => $clean['check_in'],
                        ':check_out' => $clean['check_out'],
                        ':notes' => $clean['notes'],
                        ':id' => $attendanceId,
                    ]);

                    app_set_flash('success', sprintf(
                        'Attendance for %s on %s was updated to %s.',
                        $editValues['employee'],
                        $editValues['date'],
                        $statusLabels[$clean['status']]
                    ));
                    header('Location: ' . $redirectUrl);
                    exit();
                }
            }
        }
    }

    // ---- Marking sheet: active employees + existing record for the date ----
    $sheetSql = "SELECT
            e.id, e.employee_code, e.first_name, e.last_name,
            d.name AS department_name,
            a.status, a.check_in_time, a.check_out_time, a.notes
        FROM employees e
        LEFT JOIN departments d ON d.id = e.department_id
        LEFT JOIN attendance a ON a.employee_id = e.id AND a.date = :date
        WHERE e.status = 'active'"
        . ($sheetDepartmentId !== null ? ' AND e.department_id = :department_id' : '')
        . ' ORDER BY e.last_name ASC, e.first_name ASC, e.id ASC';
    $sheetStatement = $pdo->prepare($sheetSql);
    $sheetStatement->bindValue(':date', $sheetDate, PDO::PARAM_STR);
    if ($sheetDepartmentId !== null) {
        $sheetStatement->bindValue(':department_id', $sheetDepartmentId, PDO::PARAM_INT);
    }
    $sheetStatement->execute();
    $sheetRows = $sheetStatement->fetchAll();

    // ---- Summary for the selected date (matches dashboard counting) ----
    $summaryStatement = $pdo->prepare('SELECT status, COUNT(*) AS total FROM attendance WHERE date = :date GROUP BY status');
    $summaryStatement->execute([':date' => $sheetDate]);
    foreach ($summaryStatement->fetchAll() as $row) {
        if (isset($summary[$row['status']])) {
            $summary[$row['status']] = (int) $row['total'];
        }
    }
    $unmarkedStatement = $pdo->prepare(
        "SELECT COUNT(*) FROM employees e
        WHERE e.status = 'active'
          AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.employee_id = e.id AND a.date = :date)"
    );
    $unmarkedStatement->execute([':date' => $sheetDate]);
    $summary['unmarked'] = (int) $unmarkedStatement->fetchColumn();

    // ---- History ----
    $allEmployees = $pdo->query(
        'SELECT id, employee_code, first_name, last_name, status FROM employees ORDER BY last_name ASC, first_name ASC, id ASC'
    )->fetchAll();

    $where = [];
    $bindings = [];
    if ($historyQueryFrom !== '') {
        $where[] = 'a.date >= :from';
        $bindings[':from'] = [$historyQueryFrom, PDO::PARAM_STR];
    }
    if ($historyQueryTo !== '') {
        $where[] = 'a.date <= :to';
        $bindings[':to'] = [$historyQueryTo, PDO::PARAM_STR];
    }
    if ($historyEmployeeId !== null) {
        $where[] = 'a.employee_id = :employee_id';
        $bindings[':employee_id'] = [$historyEmployeeId, PDO::PARAM_INT];
    }
    if ($historyDepartmentId !== null) {
        $where[] = 'e.department_id = :department_id';
        $bindings[':department_id'] = [$historyDepartmentId, PDO::PARAM_INT];
    }
    if ($historyStatus !== '') {
        $where[] = 'a.status = :status';
        $bindings[':status'] = [$historyStatus, PDO::PARAM_STR];
    }
    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $count = $pdo->prepare("SELECT COUNT(*) FROM attendance a JOIN employees e ON e.id = a.employee_id {$whereSql}");
    foreach ($bindings as $name => [$value, $type]) {
        $count->bindValue($name, $value, $type);
    }
    $count->execute();
    $totalRows = (int) $count->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $pageNumber = min($pageNumber, $totalPages);
    $offset = ($pageNumber - 1) * $perPage;

    $history = $pdo->prepare(
        "SELECT
            a.id, a.date, a.status, a.check_in_time, a.check_out_time, a.notes,
            e.employee_code, e.first_name, e.last_name,
            d.name AS department_name
        FROM attendance a
        JOIN employees e ON e.id = a.employee_id
        LEFT JOIN departments d ON d.id = e.department_id
        {$whereSql}
        ORDER BY a.date DESC, e.last_name ASC, e.first_name ASC, a.id ASC
        LIMIT :limit OFFSET :offset"
    );
    foreach ($bindings as $name => [$value, $type]) {
        $history->bindValue($name, $value, $type);
    }
    $history->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $history->bindValue(':offset', $offset, PDO::PARAM_INT);
    $history->execute();
    $historyRows = $history->fetchAll();
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Attendance page query failed: ' . $exception->getMessage());
    $pageError = 'Attendance records are temporarily unavailable. Please try again later.';
}

$isToday = $sheetDate === $today;
$sheetDateLabel = $isToday ? 'Today, ' . list_format_date($sheetDate) : list_format_date($sheetDate, 'l, M j, Y');
$hasHistoryFilters = $historyEmployeeId !== null || $historyDepartmentId !== null || $historyStatus !== ''
    || !$datesDefaulted;

$historyChips = [];
if ($allDates) {
    $historyChips[] = ['label' => 'Dates: All', 'remove' => ['from', 'to', 'all_dates']];
} elseif (!$datesDefaulted) {
    if ($historyFrom !== '' && $historyTo !== '') {
        $dateLabel = $historyFrom === $historyTo
            ? list_format_date($historyFrom)
            : list_format_date($historyFrom) . ' – ' . list_format_date($historyTo);
    } elseif ($historyFrom !== '') {
        $dateLabel = 'From ' . list_format_date($historyFrom);
    } else {
        $dateLabel = 'Up to ' . list_format_date($historyTo);
    }
    $historyChips[] = ['label' => 'Dates: ' . $dateLabel, 'remove' => ['from', 'to', 'all_dates']];
}
if ($historyEmployeeId !== null) {
    $employeeLabel = '#' . $historyEmployeeId;
    foreach ($allEmployees as $emp) {
        if ((int) $emp['id'] === $historyEmployeeId) {
            $employeeLabel = trim($emp['first_name'] . ' ' . $emp['last_name']);
        }
    }
    $historyChips[] = ['label' => 'Employee: ' . $employeeLabel, 'remove' => ['employee_id']];
}
if ($historyDepartmentId !== null) {
    $departmentLabel = '#' . $historyDepartmentId;
    foreach ($departments as $dept) {
        if ((int) $dept['id'] === $historyDepartmentId) {
            $departmentLabel = (string) $dept['name'];
        }
    }
    $historyChips[] = ['label' => 'Department: ' . $departmentLabel, 'remove' => ['department_id']];
}
if ($historyStatus !== '') {
    $historyChips[] = ['label' => 'Status: ' . $statusLabels[$historyStatus], 'remove' => ['status']];
}

/**
 * Render hidden inputs for params owned by the "other" form so both sections keep their state.
 *
 * @param array<string, string|int|null> $params
 */
function attendance_hidden_inputs(array $params): void
{
    foreach ($params as $key => $value) {
        if ($value !== '' && $value !== null) {
            echo '<input type="hidden" name="' . app_escape((string) $key) . '" value="' . app_escape((string) $value) . '">';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS | Attendance</title>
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
                            <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
                            Time &amp; attendance
                        </p>
                        <h1 class="dashboard-title">Attendance</h1>
                        <p class="dashboard-subtitle">
                            Record daily attendance, mark lateness and absences, and review attendance history.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="<?= app_escape(list_url('dashboard.php', ['date' => $isToday ? '' : $sheetDate])) ?>" class="btn btn-sm btn-outline-secondary">
                            <i class="fa-solid fa-chart-pie me-1" aria-hidden="true"></i>
                            View on Dashboard
                        </a>
                    </div>
                </div>

                <?php list_render_flash($flash); ?>

                <?php if ($pageError !== null): ?>
                    <div class="alert alert-danger dashboard-error" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <span><?= app_escape($pageError) ?></span>
                    </div>
                <?php else: ?>
                    <div class="summary-strip mb-4" aria-label="Attendance summary for <?= app_escape(list_format_date($sheetDate)) ?>">
                        <?php
                        $summaryTiles = [
                            ['key' => 'present', 'label' => 'Present', 'mod' => 'green'],
                            ['key' => 'late', 'label' => 'Late', 'mod' => 'amber'],
                            ['key' => 'absent', 'label' => 'Absent', 'mod' => 'rose'],
                            ['key' => 'unmarked', 'label' => 'Not marked', 'mod' => 'slate'],
                        ];
                        ?>
                        <?php foreach ($summaryTiles as $tile): ?>
                            <div class="summary-tile summary-tile--<?= $tile['mod'] ?>">
                                <p class="summary-tile-label"><?= $tile['label'] ?></p>
                                <p class="summary-tile-value tabular-num"><?= number_format($summary[$tile['key']]) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Daily attendance sheet -->
                    <section class="dashboard-activity card shadow-sm mb-4" aria-labelledby="sheet-title">
                        <div class="dashboard-activity-header">
                            <div class="dashboard-activity-heading">
                                <span class="dashboard-activity-icon" aria-hidden="true">
                                    <i class="fa-solid fa-clipboard-check"></i>
                                </span>
                                <div>
                                    <h2 class="dashboard-activity-title" id="sheet-title">Daily attendance sheet</h2>
                                    <p class="dashboard-activity-subtitle tabular-num"><?= app_escape($sheetDateLabel) ?></p>
                                </div>
                            </div>
                        </div>

                        <form method="get" action="attendance.php" class="filter-bar p-3 border-bottom bg-light-subtle" aria-label="Choose attendance sheet date">
                            <?php attendance_hidden_inputs($historyParams); ?>
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-6 col-lg-3">
                                    <label for="sheet-date" class="form-label small fw-semibold text-secondary mb-1">Attendance date</label>
                                    <input type="date" id="sheet-date" name="date" class="form-control form-control-sm tabular-num"
                                        max="<?= $today ?>" value="<?= app_escape($sheetDate) ?>" required>
                                </div>
                                <div class="col-12 col-sm-6 col-lg-3">
                                    <label for="sheet-department" class="form-label small fw-semibold text-secondary mb-1">Department</label>
                                    <select id="sheet-department" name="mark_department_id" class="form-select form-select-sm">
                                        <option value="">All departments</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?= (int) $dept['id'] ?>" <?= $sheetDepartmentId === (int) $dept['id'] ? 'selected' : '' ?>>
                                                <?= app_escape((string) $dept['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-lg-3 d-flex gap-2">
                                    <button type="submit" class="btn btn-outline-primary">
                                        <i class="fa-solid fa-rotate me-1" aria-hidden="true"></i>
                                        Load sheet
                                    </button>
                                    <?php if (!$isToday || $sheetDepartmentId !== null): ?>
                                        <a href="<?= app_escape(list_url('attendance.php', $historyParams)) ?>" class="btn btn-outline-secondary">
                                            <i class="fa-regular fa-calendar me-1" aria-hidden="true"></i>
                                            Back to today
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </form>

                        <?php if ($sheetError !== null): ?>
                            <div class="alert alert-danger m-3 mb-0" role="alert">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                                    <div>
                                        <p class="mb-0"><?= app_escape($sheetError) ?></p>
                                        <?php if ($sheetRowErrors !== []): ?>
                                            <ul class="mb-0 mt-1 small">
                                                <?php foreach ($sheetRowErrors as $rowError): ?>
                                                    <li><?= app_escape($rowError) ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($sheetRows === []): ?>
                            <div class="dashboard-empty-state">
                                <i class="fa-solid fa-user-clock" aria-hidden="true"></i>
                                <?php if ($sheetDepartmentId !== null): ?>
                                    <p class="dashboard-empty-title">No active employees in this department</p>
                                    <p class="dashboard-empty-text">Choose another department or show all departments.</p>
                                <?php else: ?>
                                    <p class="dashboard-empty-title">No active employees to mark</p>
                                    <p class="dashboard-empty-text">Register employees before recording attendance.</p>
                                    <a href="employees.php" class="btn btn-sm btn-primary mt-3">Go to Employees</a>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <form method="post" action="<?= app_escape($redirectUrl) ?>" id="attendance-sheet-form" novalidate>
                                <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                                <input type="hidden" name="action" value="save_day">
                                <input type="hidden" name="date" value="<?= app_escape($sheetDate) ?>">
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0 dashboard-table attendance-sheet">
                                        <thead>
                                            <tr>
                                                <th scope="col">Employee</th>
                                                <th scope="col">Department</th>
                                                <th scope="col">Status</th>
                                                <th scope="col">Check-in</th>
                                                <th scope="col">Check-out</th>
                                                <th scope="col">Notes</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($sheetRows as $row): ?>
                                                <?php
                                                $empId = (int) $row['id'];
                                                $name = trim($row['first_name'] . ' ' . $row['last_name']);
                                                if ($submittedEntries !== null && isset($submittedEntries[$empId])) {
                                                    $cur = $submittedEntries[$empId];
                                                } else {
                                                    $cur = [
                                                        'status' => (string) ($row['status'] ?? ''),
                                                        'check_in' => attendance_short_time($row['check_in_time']),
                                                        'check_out' => attendance_short_time($row['check_out_time']),
                                                        'notes' => (string) ($row['notes'] ?? ''),
                                                    ];
                                                }
                                                $isRecorded = $row['status'] !== null;
                                                $hasRowError = isset($sheetRowErrors[$empId]);
                                                $field = 'entries[' . $empId . ']';
                                                $idBase = 'att-' . $empId;
                                                $timesDisabled = $cur['status'] === 'absent';
                                                ?>
                                                <tr class="<?= $hasRowError ? 'attendance-row-invalid' : '' ?>" data-attendance-row>
                                                    <td>
                                                        <div class="fw-semibold"><?= app_escape($name) ?></div>
                                                        <div class="small text-secondary tabular-num">
                                                            <?= app_escape((string) $row['employee_code']) ?>
                                                            <?php if ($isRecorded): ?>
                                                                &middot; <span class="text-success">recorded</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td class="text-secondary"><?= app_escape((string) ($row['department_name'] ?? '—')) ?></td>
                                                    <td>
                                                        <div class="btn-group btn-group-sm" role="group" aria-label="Attendance status for <?= app_escape($name) ?>">
                                                            <?php foreach (['present' => 'success', 'late' => 'warning', 'absent' => 'danger'] as $value => $tone): ?>
                                                                <input type="radio" class="btn-check js-status" name="<?= $field ?>[status]"
                                                                    id="<?= $idBase ?>-<?= $value ?>" value="<?= $value ?>" autocomplete="off"
                                                                    <?= $cur['status'] === $value ? 'checked' : '' ?>>
                                                                <label class="btn btn-outline-<?= $tone ?>" for="<?= $idBase ?>-<?= $value ?>"><?= $statusLabels[$value] ?></label>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <label class="visually-hidden" for="<?= $idBase ?>-in">Check-in time for <?= app_escape($name) ?></label>
                                                        <input type="time" class="form-control form-control-sm tabular-num js-time<?= $hasRowError ? ' is-invalid' : '' ?>"
                                                            id="<?= $idBase ?>-in" name="<?= $field ?>[check_in]" value="<?= app_escape($cur['check_in']) ?>"
                                                            <?= $timesDisabled ? 'disabled' : '' ?>>
                                                    </td>
                                                    <td>
                                                        <label class="visually-hidden" for="<?= $idBase ?>-out">Check-out time for <?= app_escape($name) ?></label>
                                                        <input type="time" class="form-control form-control-sm tabular-num js-time<?= $hasRowError ? ' is-invalid' : '' ?>"
                                                            id="<?= $idBase ?>-out" name="<?= $field ?>[check_out]" value="<?= app_escape($cur['check_out']) ?>"
                                                            <?= $timesDisabled ? 'disabled' : '' ?>>
                                                    </td>
                                                    <td>
                                                        <label class="visually-hidden" for="<?= $idBase ?>-notes">Notes for <?= app_escape($name) ?></label>
                                                        <input type="text" class="form-control form-control-sm attendance-notes" id="<?= $idBase ?>-notes"
                                                            name="<?= $field ?>[notes]" maxlength="255" placeholder="Optional"
                                                            value="<?= app_escape($cur['notes']) ?>">
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-3 border-top">
                                    <p class="text-secondary small mb-0">
                                        Unmarked employees are skipped. Saving again updates existing records for this date.
                                    </p>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-success" id="mark-all-present">
                                            <i class="fa-solid fa-check-double me-1" aria-hidden="true"></i>
                                            Mark all Present
                                        </button>
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>
                                            Save attendance
                                        </button>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>
                    </section>

                    <!-- Attendance history -->
                    <section class="dashboard-activity card shadow-sm" aria-labelledby="history-title">
                        <div class="dashboard-activity-header">
                            <div class="dashboard-activity-heading">
                                <span class="dashboard-activity-icon" aria-hidden="true">
                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                </span>
                                <div>
                                    <h2 class="dashboard-activity-title" id="history-title">Attendance history</h2>
                                    <p class="dashboard-activity-subtitle tabular-num">
                                        <?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'record' : 'records' ?>
                                        <?php if ($historyQueryFrom !== '' && $historyQueryTo !== ''): ?>
                                            &middot; <?= app_escape(list_format_date($historyQueryFrom)) ?> &ndash; <?= app_escape(list_format_date($historyQueryTo)) ?>
                                        <?php elseif ($historyQueryFrom !== ''): ?>
                                            &middot; from <?= app_escape(list_format_date($historyQueryFrom)) ?>
                                        <?php elseif ($historyQueryTo !== ''): ?>
                                            &middot; up to <?= app_escape(list_format_date($historyQueryTo)) ?>
                                        <?php else: ?>
                                            &middot; all dates
                                        <?php endif; ?>
                                        <?php list_render_filter_count(count($historyChips)); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <form method="get" action="attendance.php" class="filter-bar p-3 border-bottom bg-light-subtle" role="search" aria-label="Filter attendance history">
                            <?php attendance_hidden_inputs($sheetParams); ?>
                            <input type="hidden" name="per_page" value="<?= $perPage ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-6 col-md-4 col-xl-2">
                                    <label for="history-from" class="form-label small fw-semibold text-secondary mb-1">From</label>
                                    <input type="date" id="history-from" name="from" class="form-control form-control-sm tabular-num"
                                        max="<?= $today ?>" value="<?= app_escape($historyQueryFrom) ?>">
                                </div>
                                <div class="col-6 col-md-4 col-xl-2">
                                    <label for="history-to" class="form-label small fw-semibold text-secondary mb-1">To</label>
                                    <input type="date" id="history-to" name="to" class="form-control form-control-sm tabular-num"
                                        max="<?= $today ?>" value="<?= app_escape($historyQueryTo) ?>">
                                </div>
                                <div class="col-12 col-md-4 col-xl-3">
                                    <label for="history-employee" class="form-label small fw-semibold text-secondary mb-1">Employee</label>
                                    <select id="history-employee" name="employee_id" class="form-select form-select-sm">
                                        <option value="">All employees</option>
                                        <?php foreach ($allEmployees as $emp): ?>
                                            <option value="<?= (int) $emp['id'] ?>" <?= $historyEmployeeId === (int) $emp['id'] ? 'selected' : '' ?>>
                                                <?= app_escape(trim($emp['first_name'] . ' ' . $emp['last_name'])) ?>
                                                (<?= app_escape((string) $emp['employee_code']) ?>)<?= $emp['status'] === 'inactive' ? ' — inactive' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6 col-md-4 col-xl-3">
                                    <label for="history-department" class="form-label small fw-semibold text-secondary mb-1">Department</label>
                                    <select id="history-department" name="department_id" class="form-select form-select-sm">
                                        <option value="">All</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?= (int) $dept['id'] ?>" <?= $historyDepartmentId === (int) $dept['id'] ? 'selected' : '' ?>>
                                                <?= app_escape((string) $dept['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6 col-md-4 col-xl-2">
                                    <label for="history-status" class="form-label small fw-semibold text-secondary mb-1">Status</label>
                                    <select id="history-status" name="status" class="form-select form-select-sm">
                                        <option value="">All</option>
                                        <?php foreach ($statusLabels as $value => $label): ?>
                                            <option value="<?= $value ?>" <?= $historyStatus === $value ? 'selected' : '' ?>><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 d-flex flex-wrap gap-2">
                                    <?php list_render_filter_actions($hasHistoryFilters, list_url('attendance.php', $sheetParams + ['per_page' => $perPage])); ?>
                                </div>
                            </div>
                        </form>
                        <?php list_render_filter_chips('attendance.php', $allParams, $historyChips); ?>

                        <?php if ($historyRows === []): ?>
                            <div class="dashboard-empty-state">
                                <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                <?php if ($hasHistoryFilters): ?>
                                    <p class="dashboard-empty-title">No records match your filters</p>
                                    <p class="dashboard-empty-text">Try widening the date range or clearing the employee, department, or status filter.</p>
                                <?php else: ?>
                                    <p class="dashboard-empty-title">No attendance recorded in the last 30 days</p>
                                    <p class="dashboard-empty-text">Use the daily sheet above to record attendance, or clear the dates to search all history.</p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 dashboard-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Date</th>
                                            <th scope="col">Employee</th>
                                            <th scope="col">Department</th>
                                            <th scope="col">Status</th>
                                            <th scope="col">Check-in</th>
                                            <th scope="col">Check-out</th>
                                            <th scope="col">Notes</th>
                                            <th scope="col" class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($historyRows as $rec): ?>
                                            <?php
                                            $name = trim($rec['first_name'] . ' ' . $rec['last_name']);
                                            $status = (string) $rec['status'];
                                            $notes = (string) ($rec['notes'] ?? '');
                                            $dateDisplay = list_format_date((string) $rec['date']);
                                            $in = attendance_short_time($rec['check_in_time']);
                                            $out = attendance_short_time($rec['check_out_time']);
                                            ?>
                                            <tr>
                                                <td class="tabular-num"><?= app_escape($dateDisplay) ?></td>
                                                <td>
                                                    <div class="fw-semibold"><?= app_escape($name) ?></div>
                                                    <div class="small text-secondary tabular-num"><?= app_escape((string) $rec['employee_code']) ?></div>
                                                </td>
                                                <td class="text-secondary"><?= app_escape((string) ($rec['department_name'] ?? '—')) ?></td>
                                                <td>
                                                    <span class="status-pill <?= $statusPills[$status] ?? 'status-pill--neutral' ?>">
                                                        <?= app_escape($statusLabels[$status] ?? ucfirst($status)) ?>
                                                    </span>
                                                </td>
                                                <td class="tabular-num"><?= $in !== '' ? app_escape($in) : '<span class="text-muted">—</span>' ?></td>
                                                <td class="tabular-num"><?= $out !== '' ? app_escape($out) : '<span class="text-muted">—</span>' ?></td>
                                                <td class="text-secondary attendance-notes-cell" title="<?= app_escape($notes) ?>">
                                                    <?= $notes !== '' ? app_escape($notes) : '<span class="text-muted">—</span>' ?>
                                                </td>
                                                <td class="text-end">
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-icon btn-outline-primary"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editAttendanceModal"
                                                        aria-label="Edit attendance for <?= app_escape($name) ?> on <?= app_escape($dateDisplay) ?>"
                                                        title="Edit record"
                                                        data-id="<?= (int) $rec['id'] ?>"
                                                        data-employee="<?= app_escape($name) ?>"
                                                        data-date="<?= app_escape($dateDisplay) ?>"
                                                        data-status="<?= app_escape($status) ?>"
                                                        data-check-in="<?= app_escape($in) ?>"
                                                        data-check-out="<?= app_escape($out) ?>"
                                                        data-notes="<?= app_escape($notes) ?>"
                                                    >
                                                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php list_render_pagination_footer(
                                'attendance.php',
                                'attendance',
                                'Attendance history pagination',
                                $allParams,
                                $pageNumber,
                                $totalPages,
                                $totalRows,
                                $offset,
                                count($historyRows)
                            ); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </main>

            <?php include __DIR__ . '/includes/footer.php'; ?>
        </div>
    </div>

    <div class="modal fade" id="editAttendanceModal" tabindex="-1" aria-labelledby="editAttendanceModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" action="<?= app_escape($redirectUrl) ?>" novalidate>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="editAttendanceModalLabel">Edit Attendance</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="attendance_id" id="edit-att-id" value="<?= app_escape($editValues['id']) ?>">

                        <?php if ($editError !== null): ?>
                            <div class="alert alert-danger d-flex align-items-start gap-2 mb-3" id="edit-att-error" role="alert">
                                <i class="fa-solid fa-circle-exclamation mt-1" aria-hidden="true"></i>
                                <span><?= app_escape($editError) ?></span>
                            </div>
                        <?php endif; ?>

                        <p class="mb-3">
                            <span class="fw-semibold" id="edit-att-employee"><?= app_escape($editValues['employee']) ?></span>
                            <span class="text-secondary tabular-num">&middot; <span id="edit-att-date"><?= app_escape($editValues['date']) ?></span></span>
                        </p>

                        <fieldset class="mb-3">
                            <legend class="form-label fw-semibold fs-6">Status <span class="text-danger">*</span></legend>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Attendance status">
                                <?php foreach (['present' => 'success', 'late' => 'warning', 'absent' => 'danger'] as $value => $tone): ?>
                                    <input type="radio" class="btn-check" name="status" id="edit-att-<?= $value ?>" value="<?= $value ?>"
                                        autocomplete="off" <?= $editValues['status'] === $value ? 'checked' : '' ?>>
                                    <label class="btn btn-outline-<?= $tone ?>" for="edit-att-<?= $value ?>"><?= $statusLabels[$value] ?></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label for="edit-att-in" class="form-label fw-semibold">Check-in</label>
                                <input type="time" id="edit-att-in" name="check_in" class="form-control tabular-num" value="<?= app_escape($editValues['check_in']) ?>">
                            </div>
                            <div class="col-6">
                                <label for="edit-att-out" class="form-label fw-semibold">Check-out</label>
                                <input type="time" id="edit-att-out" name="check_out" class="form-control tabular-num" value="<?= app_escape($editValues['check_out']) ?>">
                            </div>
                        </div>

                        <div>
                            <label for="edit-att-notes" class="form-label fw-semibold">Notes</label>
                            <input type="text" id="edit-att-notes" name="notes" class="form-control" maxlength="255" value="<?= app_escape($editValues['notes']) ?>">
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php list_render_filter_script(); ?>
    <script>
        (function () {
            // Disable time inputs on rows (or the modal) when Absent is chosen.
            function syncRow(row) {
                const checked = row.querySelector('.js-status:checked');
                const absent = checked !== null && checked.value === 'absent';
                row.querySelectorAll('.js-time').forEach(function (input) {
                    input.disabled = absent;
                });
            }

            document.querySelectorAll('[data-attendance-row]').forEach(function (row) {
                row.addEventListener('change', function (event) {
                    if (event.target.classList.contains('js-status')) {
                        syncRow(row);
                    }
                });
            });

            const markAll = document.getElementById('mark-all-present');
            if (markAll) {
                markAll.addEventListener('click', function () {
                    document.querySelectorAll('[data-attendance-row]').forEach(function (row) {
                        if (row.querySelector('.js-status:checked') === null) {
                            const present = row.querySelector('.js-status[value="present"]');
                            if (present) {
                                present.checked = true;
                                syncRow(row);
                            }
                        }
                    });
                });
            }

            const modalEl = document.getElementById('editAttendanceModal');
            if (modalEl) {
                const inInput = document.getElementById('edit-att-in');
                const outInput = document.getElementById('edit-att-out');
                function syncModal() {
                    const checked = modalEl.querySelector('input[name="status"]:checked');
                    const absent = checked !== null && checked.value === 'absent';
                    inInput.disabled = absent;
                    outInput.disabled = absent;
                }
                modalEl.querySelectorAll('input[name="status"]').forEach(function (radio) {
                    radio.addEventListener('change', syncModal);
                });

                modalEl.addEventListener('show.bs.modal', function (event) {
                    const t = event.relatedTarget;
                    if (!t) {
                        syncModal();
                        return;
                    }
                    document.getElementById('edit-att-id').value = t.getAttribute('data-id') || '';
                    document.getElementById('edit-att-employee').textContent = t.getAttribute('data-employee') || '';
                    document.getElementById('edit-att-date').textContent = t.getAttribute('data-date') || '';
                    const status = t.getAttribute('data-status') || '';
                    modalEl.querySelectorAll('input[name="status"]').forEach(function (radio) {
                        radio.checked = radio.value === status;
                    });
                    inInput.value = t.getAttribute('data-check-in') || '';
                    outInput.value = t.getAttribute('data-check-out') || '';
                    document.getElementById('edit-att-notes').value = t.getAttribute('data-notes') || '';
                    const err = document.getElementById('edit-att-error');
                    if (err) {
                        err.classList.add('d-none');
                    }
                    syncModal();
                });

                <?php if ($reopenEditModal): ?>
                new bootstrap.Modal(modalEl).show();
                <?php endif; ?>
            }
        })();
    </script>
</body>

</html>
