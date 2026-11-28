<?php

declare(strict_types=1);

$currentPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$navigationItems = [
    'dashboard.php' => ['label' => 'Dashboard', 'icon' => 'fa-chart-pie'],
    'employees.php' => ['label' => 'Employees', 'icon' => 'fa-users'],
    'departments.php' => ['label' => 'Departments', 'icon' => 'fa-building'],
    'positions.php' => ['label' => 'Positions', 'icon' => 'fa-briefcase'],
    'attendance.php' => ['label' => 'Attendance', 'icon' => 'fa-calendar-check'],
    'payroll.php' => ['label' => 'Payroll', 'icon' => 'fa-wallet'],
];
?>
<aside
    class="offcanvas-md offcanvas-start app-sidebar"
    id="appSidebar"
    tabindex="-1"
    aria-labelledby="appSidebarLabel"
>
    <div class="sidebar-top">
        <a class="sidebar-brand" href="dashboard.php">
            <span class="sidebar-brand-mark" aria-hidden="true">H</span>
            <span>HRMS</span>
        </a>
        <button
            class="sidebar-close d-md-none"
            type="button"
            data-bs-dismiss="offcanvas"
            data-bs-target="#appSidebar"
            aria-label="Close navigation menu"
        >
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <div class="sidebar-heading">
        <span class="sidebar-title" id="appSidebarLabel">Workspace</span>
    </div>

    <nav aria-label="Main navigation">
        <ul class="nav flex-column sidebar-nav">
            <?php foreach ($navigationItems as $page => $item): ?>
                <?php $isActive = $currentPage === $page; ?>
                <li class="nav-item">
                    <a
                        class="nav-link<?= $isActive ? ' active' : '' ?>"
                        href="<?= app_escape($page) ?>"
                        <?= $isActive ? 'aria-current="page"' : '' ?>
                    >
                        <i class="fa-solid <?= app_escape($item['icon']) ?> sidebar-nav-icon" aria-hidden="true"></i>
                        <span><?= app_escape($item['label']) ?></span>
                        <?php if ($isActive): ?>
                            <i class="fa-solid fa-chevron-right sidebar-nav-current" aria-hidden="true"></i>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
</aside>
