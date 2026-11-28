<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

$username = isset($argv[1]) && is_string($argv[1]) ? trim($argv[1]) : '';
$fullName = isset($argv[2]) && is_string($argv[2]) ? trim($argv[2]) : '';
$password = getenv('HRMS_ADMIN_PASSWORD');

if (
    $username === ''
    || strlen($username) > 50
    || $fullName === ''
    || strlen($fullName) > 100
    || $password === false
    || $password === ''
) {
    fwrite(STDERR, "Usage: HRMS_ADMIN_PASSWORD=<password> php setup_admin.php <username> <full name>\n");
    exit(1);
}

$pdo = require __DIR__ . '/config/db.php';
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$statement = $pdo->prepare(
    'INSERT INTO admins (username, password, full_name, is_active) VALUES (:username, :password, :full_name, 1)'
);

unset($password);
putenv('HRMS_ADMIN_PASSWORD');
unset($_ENV['HRMS_ADMIN_PASSWORD'], $_SERVER['HRMS_ADMIN_PASSWORD']);

try {
    $statement->execute([
        'username' => $username,
        'password' => $passwordHash,
        'full_name' => $fullName,
    ]);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        fwrite(STDERR, "An administrator with that username already exists.\n");
        exit(1);
    }

    throw $exception;
}

unset($passwordHash);
fwrite(STDOUT, "Administrator created successfully.\n");
