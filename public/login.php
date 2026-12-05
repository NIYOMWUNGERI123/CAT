<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

if (!empty($_SESSION['authenticated'])) {
    header('Location: /');
    exit;
}

$error = '';
$demoEnabled = demoAccountEnabled();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $demoAction = isset($_POST['action']) && $_POST['action'] === 'demo';
    if ($demoAction && $demoEnabled) {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['username'] = envValue('APP_DEMO_USERNAME', 'trainer') ?: 'trainer';
        $_SESSION['role'] = 'trainer';
        $_SESSION['read_only_demo'] = true;
        header('Location: /');
        exit;
    }

    $username = isset($_POST['username']) && is_string($_POST['username'])
        ? trim($_POST['username'])
        : '';
    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';
    $accountQuery = database()->prepare(
        'SELECT username, password_hash, role, is_active FROM users WHERE username = :username'
    );
    $accountQuery->execute(['username' => $username]);
    $account = $accountQuery->fetch();
    $role = null;

    if ($account !== false && (int) $account['is_active'] === 1
        && password_verify($password, $account['password_hash'])) {
        $role = $account['role'];
        $username = $account['username'];
    } elseif ($account === false) {
        $expectedUsername = envValue('APP_ADMIN_USERNAME', '') ?? '';
        $expectedPassword = envValue('APP_ADMIN_PASSWORD', '') ?? '';
        if ($expectedUsername !== '' && $expectedPassword !== ''
            && hash_equals($expectedUsername, $username)
            && hash_equals($expectedPassword, $password)) {
            $role = 'admin';
        } elseif ($demoEnabled
            && hash_equals(envValue('APP_DEMO_USERNAME', '') ?? '', $username)
            && hash_equals(envValue('APP_DEMO_PASSWORD', '') ?? '', $password)) {
            $role = 'trainer';
        }
    }

    if ($role !== null) {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['username'] = $username;
        $_SESSION['role'] = $role;
        $_SESSION['read_only_demo'] = $role === 'trainer';
        header('Location: /');
        exit;
    }
    $error = 'The username or password was not accepted.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in | AgroStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body class="login-page">
<main class="login-shell">
    <section class="login-brand" aria-label="AgroStock introduction">
        <div class="login-brand-mark" aria-hidden="true">A</div>
        <p class="eyebrow">AGROSTOCK · AGRICULTURAL INVENTORY</p>
        <h1>Farm supplies,<br>organized.</h1>
        <p>Track stock levels, suppliers and movements in one clear workspace.</p>
    </section>
    <section class="login-card">
        <p class="eyebrow">ACCOUNT ACCESS</p>
        <h2>Welcome back</h2>
        <p class="muted">Choose the trainer demonstration or sign in as an administrator.</p>
        <?php if ($demoEnabled): ?>
            <form method="post" class="demo-entry">
                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                <input type="hidden" name="action" value="demo">
                <button type="submit" class="demo-button">
                    <span>
                        <strong>Enter trainer demo</strong>
                        <small>Read-only access · no credentials needed</small>
                    </span>
                    <b aria-hidden="true">→</b>
                </button>
            </form>
            <div class="login-divider"><span>Administrator</span></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
        <form method="post" class="login-form">
            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
            <label>Username
                <input name="username" autocomplete="username" placeholder="Enter username" required>
            </label>
            <label>Password
                <input type="password" name="password" autocomplete="current-password" placeholder="Enter password" required>
            </label>
            <button type="submit" class="admin-button">Sign in as administrator</button>
        </form>
    </section>
</main>
</body>
</html>
