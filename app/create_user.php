<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

$role = $argv[1] ?? 'admin';
if (!in_array($role, ['admin', 'trainer'], true)) {
    fwrite(STDERR, "Usage: php app/create_user.php [admin|trainer]\n");
    exit(2);
}

if (($argv[2] ?? '') === '--from-env') {
    $username = trim(envValue('APP_ADMIN_USERNAME', '') ?? '');
    $password = envValue('APP_ADMIN_PASSWORD', '') ?? '';
} else {
    if (!function_exists('posix_isatty') || !posix_isatty(STDIN)) {
        fwrite(STDERR, "Run this command interactively so the password can be entered without echo.\n");
        exit(2);
    }
    $setEcho = static function (bool $enabled): void {
        $status = 0;
        system($enabled ? 'stty echo' : 'stty -echo', $status);
        if ($status !== 0) {
            throw new RuntimeException('Unable to safely configure terminal password input.');
        }
    };
    fwrite(STDOUT, 'Username: ');
    $username = trim((string) fgets(STDIN));
    fwrite(STDOUT, 'Password: ');
    $setEcho(false);
    try {
        $password = trim((string) fgets(STDIN));
    } finally {
        $setEcho(true);
        fwrite(STDOUT, PHP_EOL);
    }
    fwrite(STDOUT, 'Confirm password: ');
    $setEcho(false);
    try {
        $confirmation = trim((string) fgets(STDIN));
    } finally {
        $setEcho(true);
        fwrite(STDOUT, PHP_EOL);
    }
    if (!hash_equals($password, $confirmation)) {
        fwrite(STDERR, "The passwords did not match.\n");
        exit(1);
    }
}

if (!preg_match('/\A[A-Za-z0-9_.-]{3,80}\z/D', $username)) {
    fwrite(STDERR, "Use a 3-80 character username with letters, numbers, dot, underscore or hyphen.\n");
    exit(1);
}
if (strlen($password) < 12 || strlen($password) > 200) {
    fwrite(STDERR, "Use a password between 12 and 200 bytes.\n");
    exit(1);
}

$pdo = database();
$existing = $pdo->prepare('SELECT 1 FROM users WHERE username = :username');
$existing->execute(['username' => $username]);
if ($existing->fetchColumn() !== false) {
    fwrite(STDERR, "That username already exists; no account was changed.\n");
    exit(1);
}

$insert = $pdo->prepare(
    'INSERT INTO users (username, password_hash, role)
     VALUES (:username, :password_hash, :role)'
);
$insert->execute([
    'username' => $username,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    'role' => $role,
]);
echo "Created {$role} account '{$username}'.\n";
