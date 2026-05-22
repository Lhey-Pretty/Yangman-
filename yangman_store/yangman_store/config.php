<?php
// ============================================================
//  Yangman System – Application Configuration
//  REQ #1  : Secure DB connection (SSL-ready, strong charset)
//  REQ #9  : Password-encryption constants
//  REQ #10 : Error-reporting baseline
// ============================================================

// ── Load .env file if present (local dev / production override) ──
// Create a .env file in this directory to override any value below.
// Example .env contents:
//   APP_ENV=production
//   DB_HOST=127.0.0.1
//   DB_USER=yangman_user
//   DB_PASS=strongpassword
//   DB_NAME=yangmans_shirt
$_envFile = __DIR__ . '/.env';
if (file_exists($_envFile)) {
    foreach (file($_envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_line) {
        $_line = trim($_line);
        if ($_line === '' || str_starts_with($_line, '#')) continue;
        if (str_contains($_line, '=')) {
            [$_k, $_v] = explode('=', $_line, 2);
            $_k = trim($_k);
            $_v = trim($_v);
            // Only set if not already set by the real environment
            if (!isset($_ENV[$_k]) && !getenv($_k)) {
                putenv("{$_k}={$_v}");
                $_ENV[$_k] = $_v;
            }
        }
    }
    unset($_envFile, $_line, $_k, $_v);
}

// Helper: read env var with fallback default
function env(string $key, string $default = ''): string {
    $val = getenv($key);
    return ($val !== false && $val !== '') ? $val : ($_ENV[$key] ?? $default);
}

// ── Database ─────────────────────────────────────────────────
define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_NAME', env('DB_NAME', 'yangmans_shirt'));
define('DB_PORT', (int)env('DB_PORT', '3306'));

// SSL paths – leave empty to skip SSL (Laragon local dev default).
// Set these to real .pem paths in production via .env or server env vars.
define('DB_SSL_CA',   env('DB_SSL_CA',   ''));
define('DB_SSL_CERT', env('DB_SSL_CERT', ''));
define('DB_SSL_KEY',  env('DB_SSL_KEY',  ''));

// ── Application ───────────────────────────────────────────────
define('APP_NAME',    'Yangman Online Ordering and Shirt Canvasing with Inventory Management');
define('APP_VERSION', '3.0.0');
// Set APP_ENV=production in your .env or server environment before going live.
define('APP_ENV', env('APP_ENV', 'development'));

// ── Security ──────────────────────────────────────────────────
define('PASSWORD_ALGO',    PASSWORD_BCRYPT);
define('PASSWORD_OPTIONS', ['cost' => 12]);
define('SESSION_LIFETIME', 7200);          // 2 h idle timeout
define('LOGIN_MAX_ATTEMPTS', 3);
define('LOGIN_WINDOW_SEC',    300);        // 5-min rolling window
define('LOGIN_LOCKOUT_SEC',   300);        // 5-min lockout after max attempts

// ── PHP Error Reporting (REQ #10) ────────────────────────────
if (APP_ENV === 'production') {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/logs/php_errors.log');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}

// ── Session hardening (REQ #2) ────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    // Mark cookie Secure when on HTTPS, or when behind a trusted reverse proxy
    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }
}
