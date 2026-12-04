<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

if (!empty($_SESSION['authenticated'])) {
    header('Location: /');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = (string) ($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $expectedUsername = envValue('APP_ADMIN_USERNAME', '');
    $expectedPassword = envValue('APP_ADMIN_PASSWORD', '');

    if ($expectedUsername !== '' && $expectedPassword !== ''
        && hash_equals($expectedUsername, $username)
        && hash_equals($expectedPassword, $password)) {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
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
    <title>Sign in | FieldStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body class="login-page">
<main class="login-card">
    <p class="eyebrow">FIELDSTOCK · FARM OPERATIONS</p>
    <h1>Welcome back</h1>
    <p class="muted">Sign in to manage your agricultural inventory.</p>
    <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
        <label>Username <input name="username" autocomplete="username" required></label>
        <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
        <button type="submit">Sign in</button>
    </form>
</main>
</body>
</html>
