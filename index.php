<?php

declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
app_start_session();

if (app_current_user() !== null) {
    header('Location: dashboard.php');
    exit();
}

$csrfToken = app_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!app_is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $submittedUsername = $_POST['username'] ?? null;
    $submittedPassword = $_POST['password'] ?? null;

    if (!is_string($submittedUsername) || !is_string($submittedPassword)) {
        app_set_flash('danger', 'Invalid username or password.');
        header('Location: index.php');
        exit();
    }

    $username = trim($submittedUsername);

    if ($username === '' || strlen($username) > 50 || $submittedPassword === '') {
        app_set_flash('danger', 'Invalid username or password.');
        header('Location: index.php');
        exit();
    }

    try {
        $pdo = require __DIR__ . '/config/db.php';
        $statement = $pdo->prepare(
            'SELECT id, password, full_name FROM admins WHERE username = :username AND is_active = 1'
        );
        $statement->execute(['username' => $username]);
        $admin = $statement->fetch();
    } catch (PDOException) {
        error_log('Administrator login database operation failed.');
        app_set_flash('danger', 'Unable to sign in right now. Please try again later.');
        header('Location: index.php');
        exit();
    }

    if (
        is_array($admin)
        && isset($admin['id'], $admin['password'], $admin['full_name'])
        && is_string($admin['password'])
        && is_string($admin['full_name'])
        && password_verify($submittedPassword, $admin['password'])
    ) {
        app_login([
            'id' => (int) $admin['id'],
            'full_name' => $admin['full_name'],
            'role' => 'admin',
        ]);
        app_set_flash('success', 'You are signed in successfully.');
        header('Location: dashboard.php');
        exit();
    }

    app_set_flash('danger', 'Invalid username or password.');
    header('Location: index.php');
    exit();
}

$flash = app_take_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS | Administrator Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=9" rel="stylesheet">
</head>
<body class="login-page">
    <?php include __DIR__ . '/includes/header.php'; ?>

    <main class="login-main">
        <section class="login-card card shadow-sm" aria-labelledby="login-title">
            <div class="card-body p-4 p-md-5">
                <div class="mb-4 text-center">
                    <p class="login-eyebrow mb-2">Human Resource Management</p>
                    <h1 class="h3 mb-2" id="login-title">Administrator sign in</h1>
                    <p class="text-secondary mb-0">Sign in to manage your organization.</p>
                </div>

                <?php if ($flash !== null): ?>
                    <div class="alert alert-<?= app_escape($flash['type']) ?>" role="alert">
                        <?= app_escape($flash['message']) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="index.php">
                    <input type="hidden" name="csrf_token" value="<?= app_escape($csrfToken) ?>">

                    <div class="mb-3">
                        <label class="form-label" for="username">Username</label>
                        <input
                            class="form-control"
                            id="username"
                            name="username"
                            type="text"
                            maxlength="50"
                            autocomplete="username"
                            required
                        >
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="password">Password</label>
                        <input
                            class="form-control"
                            id="password"
                            name="password"
                            type="password"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <button class="btn btn-primary w-100" type="submit">Sign in</button>
                </form>
            </div>
        </section>
    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
