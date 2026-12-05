<?php
declare(strict_types=1);

session_name('fieldstock_session');
$forceSecureCookies = envValue('APP_FORCE_SECURE_COOKIES', '0') === '1';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $forceSecureCookies || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'samesite' => 'Strict',
]);
session_start();

function envValue(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

function database(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = envValue('DB_HOST', 'db');
    $name = envValue('DB_NAME', 'fieldstock');
    $user = envValue('DB_USER', 'fieldstock');
    $password = envValue('DB_PASSWORD', '');
    $pdo = new PDO(
        "mysql:host={$host};dbname={$name};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    return $pdo;
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function requireLogin(): void
{
    if (empty($_SESSION['authenticated'])) {
        header('Location: /login.php');
        exit;
    }
}

function currentRole(): ?string
{
    if (empty($_SESSION['authenticated'])) {
        return null;
    }

    $role = $_SESSION['role'] ?? null;
    if ($role === 'admin' || $role === 'trainer') {
        return $role;
    }

    return !empty($_SESSION['read_only_demo']) ? 'trainer' : 'admin';
}

function currentUsername(): string
{
    $username = $_SESSION['username'] ?? null;
    return is_string($username) && $username !== '' ? $username : 'Administrator';
}

function isAdmin(): bool
{
    return currentRole() === 'admin';
}

function demoAccountEnabled(): bool
{
    return envValue('APP_ENV', 'production') === 'development'
        && envValue('APP_DEMO_USERNAME', '') !== ''
        && envValue('APP_DEMO_PASSWORD', '') !== '';
}

function isReadOnlyDemo(): bool
{
    return currentRole() === 'trainer';
}

function requireWriteAccess(): void
{
    if (!isAdmin()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Administrator access is required for this action.');
    }
}

function requireAdminAccess(): void
{
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Administrator access is required for this page.');
    }
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    $known = $_SESSION['csrf_token'] ?? '';
    if (!is_string($submitted) || !is_string($known) || !hash_equals($known, $submitted)) {
        http_response_code(400);
        exit('Invalid form token. Reload the page and try again.');
    }
}
