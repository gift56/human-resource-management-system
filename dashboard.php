<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';
$currentAdmin = app_current_user();
$flash = app_take_flash();

$dashboardMetrics = null;

try {
    $pdo = require __DIR__ . '/config/db.php';
    $metricsStatement = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM employees) AS employees,
            (SELECT COUNT(*) FROM departments) AS departments,
            (SELECT COUNT(*) FROM attendance WHERE `date` = CURRENT_DATE AND status = 'present') AS present,
            (SELECT COUNT(*) FROM attendance WHERE `date` = CURRENT_DATE AND status = 'late') AS late,
            (SELECT COUNT(*) FROM attendance WHERE `date` = CURRENT_DATE AND status = 'absent') AS absent"
    );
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
} catch (PDOException) {
    error_log('Dashboard summary query failed.');
}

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
        'label' => 'Present today',
        'value' => $dashboardMetrics['present'] ?? null,
        'icon' => 'fa-user-check',
        'tone' => 'green',
        'description' => 'Attendance recorded today',
        'period' => 'Today',
    ],
    [
        'label' => 'Late today',
        'value' => $dashboardMetrics['late'] ?? null,
        'icon' => 'fa-clock',
        'tone' => 'amber',
        'description' => 'Attendance recorded today',
        'period' => 'Today',
    ],
    [
        'label' => 'Absent today',
        'value' => $dashboardMetrics['absent'] ?? null,
        'icon' => 'fa-user-xmark',
        'tone' => 'rose',
        'description' => 'Attendance recorded today',
        'period' => 'Today',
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
    <link href="assets/css/style.css?v=4" rel="stylesheet">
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
                    <div class="dashboard-date">
                        <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                        <span><?= app_escape(date('F j, Y')) ?></span>
                    </div>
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

                    <section class="dashboard-note" aria-labelledby="attendance-note-title">
                        <div class="dashboard-note-icon" aria-hidden="true">
                            <i class="fa-solid fa-circle-info"></i>
                        </div>
                        <div>
                            <h2 class="dashboard-note-title" id="attendance-note-title">Today&rsquo;s snapshot</h2>
                            <p class="dashboard-note-text">
                                Attendance figures reflect records entered for today. Employee and department
                                totals reflect all records currently in the system.
                            </p>
                        </div>
                    </section>
                <?php endif; ?>
            </main>

            <?php include __DIR__ . '/includes/footer.php'; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>