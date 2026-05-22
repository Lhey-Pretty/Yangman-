<?php
// Admin production queue redirects to the canonical staff version
require_once __DIR__ . '/../../includes/auth.php';
require_login();
require_role(['super_admin', 'admin', 'staff']);

$target = '../staff/production_queue.php';
if (!empty($_SERVER['QUERY_STRING'])) {
    $target .= '?' . $_SERVER['QUERY_STRING'];
}
header('Location: ' . $target);
exit;


