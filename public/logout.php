<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}
verifyCsrf();
$_SESSION = [];
session_regenerate_id(true);
header('Location: /login.php');
