<?php

declare(strict_types=1);

function app_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';

    if (
        ini_set('session.use_strict_mode', '1') === false
        || ini_set('session.use_only_cookies', '1') === false
        || ini_set('session.use_trans_sid', '0') === false
    ) {
        throw new RuntimeException('Unable to apply secure session settings.');
    }

    if (!session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ])) {
        throw new RuntimeException('Unable to configure the session cookie.');
    }

    if (!session_start()) {
        throw new RuntimeException('Unable to start the application session.');
    }
}

function app_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Start the application session before requesting a CSRF token.');
    }

    if (!isset($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

function app_is_valid_csrf_token(mixed $token): bool
{
    return session_status() === PHP_SESSION_ACTIVE
        && is_string($token)
        && isset($_SESSION['_csrf_token'])
        && is_string($_SESSION['_csrf_token'])
        && hash_equals($_SESSION['_csrf_token'], $token);
}

/**
 * @param array{id: int|string, full_name: string, role: string} $identity
 */
function app_login(array $identity): void
{
    if (!isset($identity['id'], $identity['full_name'], $identity['role'])) {
        throw new InvalidArgumentException('Invalid administrator identity.');
    }

    if ($identity['role'] !== 'admin') {
        throw new InvalidArgumentException('Unsupported account role.');
    }

    if (
        (!is_int($identity['id']) && !is_string($identity['id']))
        || (is_int($identity['id']) && $identity['id'] < 1)
        || (is_string($identity['id']) && preg_match('/\A[1-9][0-9]*\z/', $identity['id']) !== 1)
        || !is_string($identity['full_name'])
        || $identity['full_name'] === ''
    ) {
        throw new InvalidArgumentException('Invalid administrator identity.');
    }

    if (session_status() !== PHP_SESSION_ACTIVE || !session_regenerate_id(true)) {
        throw new RuntimeException('Unable to renew the authenticated session.');
    }

    $_SESSION['admin_id'] = $identity['id'];
    $_SESSION['admin_username'] = $identity['full_name'];
    unset($_SESSION['_csrf_token']);
}

/**
 * @return array{id: int|string, full_name: string, role: string}|null
 */
function app_current_user(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }

    $identity = $_SESSION;
    $id = $identity['admin_id'] ?? null;
    $fullName = $identity['admin_username'] ?? null;

    if (
        (!is_int($id) && !is_string($id))
        || (is_int($id) && $id < 1)
        || (is_string($id) && preg_match('/\A[1-9][0-9]*\z/', $id) !== 1)
        || !is_string($fullName)
        || $fullName === ''
    ) {
        unset($_SESSION['admin_id'], $_SESSION['admin_username']);

        return null;
    }

    return [
        'id' => $id,
        'full_name' => $fullName,
        'role' => 'admin',
    ];
}

function app_set_flash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Start the application session before setting a flash message.');
    }

    if (!in_array($type, ['success', 'danger', 'info'], true)) {
        throw new InvalidArgumentException('Unsupported flash message type.');
    }

    $_SESSION['_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * @return array{type: string, message: string}|null
 */
function app_take_flash(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Start the application session before reading a flash message.');
    }

    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);

    if (
        !is_array($flash)
        || !isset($flash['type'], $flash['message'])
        || !is_string($flash['type'])
        || !is_string($flash['message'])
        || !in_array($flash['type'], ['success', 'danger', 'info'], true)
    ) {
        return null;
    }

    return [
        'type' => $flash['type'],
        'message' => $flash['message'],
    ];
}

function app_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_logout(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Start the application session before logging out.');
    }

    $sessionName = session_name();
    $params = session_get_cookie_params();
    $cookieOptions = [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
    ];

    if ($params['domain'] !== '') {
        $cookieOptions['domain'] = $params['domain'];
    }

    $_SESSION = [];

    if (!session_destroy()) {
        throw new RuntimeException('Unable to destroy the application session.');
    }

    if (!setcookie($sessionName, '', $cookieOptions)) {
        throw new RuntimeException('Unable to expire the session cookie.');
    }
}
