<?php

require_once __DIR__ . '/session.php';

if (!isHttpsRequest()) {
    http_response_code(403);
    exit('HTTPS is required to access the admin area.');
}

startAdminSession();

if (
    empty($_SESSION['admin_id']) ||
    !in_array($_SESSION['admin_role'] ?? null, ['admin', 'staff'], true)
) {
    header('Location: admin_login.php');
    exit;
}
