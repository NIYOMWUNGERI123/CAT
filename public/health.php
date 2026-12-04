<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
try {
    database()->query('SELECT 1');
    echo json_encode(['status' => 'ok', 'database' => 'connected'], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Readiness check failed: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'not_ready', 'database' => 'unavailable']);
}
