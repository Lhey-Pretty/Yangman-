<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();
require_role(['admin', 'super_admin']);

require __DIR__ . '/dashboard.php';
