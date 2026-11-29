<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';
$currentAdmin = app_current_user();
$flash = app_take_flash();

$todayDate = date('Y-m-d');
$selectedDate = $todayDate;

if (isset($_GET['date']) && is_string($_GET['date'])) {
    $candidateDate = trim($_GET['date']);
    $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $candidateDate);

    if ($parsedDate instanceof DateTimeImmutable && $parsedDate->format('Y-m-d') === $candidateDate) {
        $selectedDate = $candidateDate;
    }
}

$isToday = $selectedDate === $todayDate;
$selectedDateObject = DateTimeImmutable::createFromFormat('Y-m-d', $selectedDate);
$formattedSelectedDateShort = $selectedDateObject instanceof DateTimeImmutable
    ? $selectedDateObject->format('M j, Y')
    : $selectedDate;
$formattedSelectedDateLong = $selectedDateObject instanceof DateTimeImmutable
    ? $selectedDateObject->format('F j, Y')
    : $selectedDate;

$dashboardMetrics = null;
$recentAttendance = [];
$recentAttendanceLimit = 10;

try {
    $pdo = require __DIR__ . '/config/db.php';
    $metricsStatement = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM employees) AS employees,
            (SELECT COUNT(*) FROM departments) AS departments,
            COALESCE(SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END), 0) AS present,
            COALESCE(SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END), 0) AS late,
            COALESCE(SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END), 0) AS absent
        FROM attendance
        WHERE `date` = :selected_date"
    );
    $metricsStatement->bindValue(':selected_date', $selectedDate, PDO::PARAM_STR);
    $metricsStatement->execute();
    $metrics = $metricsStatement->fetch();

    if (is_array($metrics)) {
        $dashboardMetrics = [
            'employees' => (int) $metrics['employees'],
            'departments' => (int) $metrics['departments'],
            'present' => (int) $metrics['present'],
            'late' => (int) $metrics['late'],
            'absent' => (int) $metrics['absent'],
        ];
    }

    $recentStatement = $pdo->prepare(
        'SELECT
            a.id,
            a.date,
            a.status,
            a.check_in_time,
            e.first_name,
            e.last_name,
            d.name AS department_name
        FROM attendance a
        INNER JOIN employees e ON e.id = a.employee_id
        LEFT JOIN departments d ON d.id = e.department_id
        ORDER BY a.date DESC, a.created_at DESC, a.id DESC
        LIMIT :limit'
    );
    $recentStatement->bindValue(':limit', $recentAttendanceLimit, PDO::PARAM_INT);
    $recentStatement->execute();
    $recentRows = $recentStatement->fetchAll();

    if (is_array($recentRows)) {
        $recentAttendance = $recentRows;
    }
} catch (PDOException) {
    error_log('Dashboard summary query failed.');
}

$attendanceStatusMap = [
    'present' => ['label' => 'Present', 'modifier' => 'present'],
    'late' => ['label' => 'Late', 'modifier' => 'late'],
    'absent' => ['label' => 'Absent', 'modifier' => 'absent'],
];

$attendancePeriodLabel = $isToday ? 'Today' : $formattedSelectedDateShort;
$attendanceDescription = $isToday
    ? 'Attendance recorded today'
    : 'Attendance recorded for ' . $formattedSelectedDateShort;

$metricCards = [
    [
        'label' => 'Total employees',
        'value' => $dashboardMetrics['employees'] ?? null,
        'icon' => 'fa-users',
        'tone' => 'indigo',
        'description' => 'Employee records',
        'period' => 'All records',
    ],
    [
        'label' => 'Departments',
        'value' => $dashboardMetrics['departments'] ?? null,
        'icon' => 'fa-building',
        'tone' => 'teal',
        'description' => 'Across the organization',
        'period' => 'All records',
    ],
    [
        'label' => $isToday ? 'Present today' : 'Present',
        'value' => $dashboardMetrics['present'] ?? null,
        'icon' => 'fa-user-check',
        'tone' => 'green',
        'description' => $attendanceDescription,
        'period' => $attendancePeriodLabel,
    ],
    [
        'label' => $isToday ? 'Late today' : 'Late',
        'value' => $dashboardMetrics['late'] ?? null,
        'icon' => 'fa-clock',
        'tone' => 'amber',
        'description' => $attendanceDescription,
        'period' => $attendancePeriodLabel,
    ],
    [
        'label' => $isToday ? 'Absent today' : 'Absent',
        'value' => $dashboardMetrics['absent'] ?? null,
        'icon' => 'fa-user-xmark',
        'tone' => 'rose',
        'description' => $attendanceDescription,
        'period' => $attendancePeriodLabel,
    ],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS | Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=6" rel="stylesheet">
    <link
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
        rel="stylesheet"
    >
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
                            <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
                            Organization overview
                        </p>
                        <h1 class="dashboard-title">Dashboard</h1>
                        <p class="dashboard-subtitle">
                            Welcome back, <?= app_escape($currentAdmin['full_name'] ?? 'Administrator') ?>.
                            Here&rsquo;s your team at a glance.
                        </p>
                    </div>
                    <form class="dashboard-date-form" method="get" action="dashboard.php">
                        <div class="dashboard-date">
                            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                            <label for="dashboard-date-input" class="visually-hidden">Filter attendance by date</label>
                            <input
                                type="date"
                                id="dashboard-date-input"
                                name="date"
                                class="dashboard-date-input tabular-num"
                                value="<?= app_escape($selectedDate) ?>"
                                onchange="this.form.submit()"
                            >
                        </div>
                        <?php if (!$isToday): ?>
                            <a href="dashboard.php" class="btn btn-sm btn-outline-secondary dashboard-date-reset">Today</a>
                        <?php endif; ?>
                    </form>
                </div>

                <?php if ($flash !== null): ?>
                    <div class="alert alert-<?= app_escape($flash['type']) ?> dashboard-flash" role="status">
                        <?php if ($flash['type'] === 'success'): ?>
                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <?php endif; ?>
                        <?= app_escape($flash['message']) ?>
                    </div>
                <?php endif; ?>

                <?php if ($dashboardMetrics === null): ?>
                    <div class="alert alert-danger dashboard-error" role="alert">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                        <span>Dashboard summaries are temporarily unavailable. Please try again later.</span>
                    </div>
                <?php else: ?>
                    <section class="metric-grid" aria-label="Organization summary">
                        <?php foreach ($metricCards as $card): ?>
                            <article class="metric-card metric-card--<?= app_escape($card['tone']) ?>">
                                <div class="metric-card-top">
                                    <span class="metric-icon" aria-hidden="true">
                                        <i class="fa-solid <?= app_escape($card['icon']) ?>"></i>
                                    </span>
                                    <span class="metric-period"><?= app_escape($card['period']) ?></span>
                                </div>
                                <div class="metric-card-bottom">
                                    <p class="metric-label"><?= app_escape($card['label']) ?></p>
                                    <p class="metric-value">
                                        <?= number_format((int) $card['value']) ?>
                                    </p>
                                    <p class="metric-description"><?= app_escape($card['description']) ?></p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </section>

                    <section class="dashboard-activity card shadow-sm" aria-labelledby="recent-attendance-title">
                        <div class="dashboard-activity-header">
                            <div class="dashboard-activity-heading">
                                <span class="dashboard-activity-icon" aria-hidden="true">
                                    <i class="fa-solid fa-calendar-check"></i>
                                </span>
                                <div>
                                    <h2 class="dashboard-activity-title" id="recent-attendance-title">Recent attendance</h2>
                                    <p class="dashboard-activity-subtitle">Latest <?= (int) $recentAttendanceLimit ?> attendance entries across departments</p>
                                </div>
                            </div>
                        </div>

                        <?php if ($recentAttendance === []): ?>
                            <div class="dashboard-empty-state">
                                <i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i>
                                <p class="dashboard-empty-title">No attendance records yet</p>
                                <p class="dashboard-empty-text">
                                    Recent employee check-ins and attendance statuses will appear here once recorded.
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 dashboard-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Employee</th>
                                            <th scope="col">Department</th>
                                            <th scope="col">Date</th>
                                            <th scope="col">Check-in</th>
                                            <th scope="col">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentAttendance as $row): ?>
                                            <?php
                                            $fullName = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
                                            $departmentName = isset($row['department_name']) && is_string($row['department_name']) && $row['department_name'] !== ''
                                                ? $row['department_name']
                                                : 'Unassigned';
                                            $rawDate = (string) ($row['date'] ?? '');
                                            $dateTimestamp = $rawDate !== '' ? strtotime($rawDate) : false;
                                            $formattedDate = $dateTimestamp !== false ? date('M j, Y', $dateTimestamp) : $rawDate;
                                            $rawCheckIn = isset($row['check_in_time']) && is_string($row['check_in_time']) ? $row['check_in_time'] : '';
                                            $checkInTimestamp = $rawCheckIn !== '' ? strtotime($rawCheckIn) : false;
                                            $formattedCheckIn = $checkInTimestamp !== false ? date('g:i A', $checkInTimestamp) : '—';
                                            $statusKey = strtolower((string) ($row['status'] ?? ''));
                                            $statusInfo = $attendanceStatusMap[$statusKey] ?? [
                                                'label' => ucfirst($statusKey !== '' ? $statusKey : 'Unknown'),
                                                'modifier' => 'neutral',
                                            ];
                                            ?>
                                            <tr>
                                                <td class="fw-medium"><?= app_escape($fullName !== '' ? $fullName : 'Unknown Employee') ?></td>
                                                <td class="text-secondary"><?= app_escape($departmentName) ?></td>
                                                <td class="tabular-num"><?= app_escape($formattedDate) ?></td>
                                                <td class="tabular-num"><?= app_escape($formattedCheckIn) ?></td>
                                                <td>
                                                    <span class="status-pill status-pill--<?= app_escape($statusInfo['modifier']) ?>">
                                                        <?= app_escape($statusInfo['label']) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </main>

            <?php include __DIR__ . '/includes/footer.php'; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>