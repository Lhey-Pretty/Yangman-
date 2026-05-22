<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

$user = current_user();
$role = (string)($user['role'] ?? '');

$route = match ($role) {
    'admin' => __DIR__ . '/admin/dashboard.php',
    'staff' => __DIR__ . '/staff/dashboard.php',
    'client' => __DIR__ . '/client/dashboard.php',
    'cashier' => __DIR__ . '/cashier/dashboard.php',
    default => __DIR__ . '/_shared/dashboard.php',
};

require $route;
