<?php require_once __DIR__ . '/../../includes/auth.php';
require_login();
require_role(['super_admin']);
require __DIR__ . '/../admin/product_requests.php';
