<?php

declare(strict_types=1);

$headerAdmin = app_current_user();
?>
<header class="topbar">
    <div class="container-fluid topbar-inner">
        <?php if ($headerAdmin !== null): ?>
            <button
                class="btn btn-outline-secondary sidebar-toggle d-md-none"
                type="button"
                data-bs-toggle="offcanvas"
                data-bs-target="#appSidebar"
                aria-controls="appSidebar"
                aria-label="Open navigation"
                aria-expanded="false"
            >
                <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>
        <?php endif; ?>

        <a class="brand" href="<?= $headerAdmin !== null ? 'dashboard.php' : 'index.php' ?>">
            <span class="brand-mark" aria-hidden="true">H</span>
            <span>HRMS</span>
        </a>

        <?php if ($headerAdmin !== null): ?>
            <div class="topbar-actions">
                <span class="admin-greeting">
                    Welcome, <strong><?= app_escape($headerAdmin['full_name']) ?></strong>
                </span>
                <form action="logout.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                    <button class="btn btn-sm btn-outline-secondary logout-button" type="submit" aria-label="Log out">
                        <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
                        <span>Log out</span>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</header>
