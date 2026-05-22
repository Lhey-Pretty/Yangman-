<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();
require_role(['super_admin', 'staff']);

require __DIR__ . '/../dashboard.php';
