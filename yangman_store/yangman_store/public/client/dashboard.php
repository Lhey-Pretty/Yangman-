<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();
require_role(['client']);
require __DIR__ . '/index.php';
