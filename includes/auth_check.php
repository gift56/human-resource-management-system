<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/session.php';

app_start_session();
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');

function is_admin_logged_in(): bool
{
    return app_current_user() !== null;
}

if (!is_admin_logged_in()) {
    unset($_SESSION['admin_id'], $_SESSION['admin_username']);
    header('Location: index.php');
    exit();
}
