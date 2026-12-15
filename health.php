<?php

declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $pdo = appDatabase();
    $pdo->query('SELECT 1');

    http_response_code(200);
    echo json_encode(['status' => 'ok']);
} catch (PDOException | RuntimeException $error) {
    error_log('Health check database query failed: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'error']);
}
