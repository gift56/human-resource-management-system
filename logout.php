<?php

declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
app_start_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

if (!app_is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid CSRF token.');
}

app_logout();
header('Location: index.php');
exit();
