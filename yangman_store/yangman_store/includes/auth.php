<?php
// ============================================================
//  auth.php – Session management & role/permission helpers
//  REQ #2  : Secure sessions, session regeneration
//  REQ #3  : Role-based access control
//  REQ #9  : bcrypt password helpers
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    // REQ #2: session security settings applied in config.php
    session_start();
}

// ── REQ #2: Session idle timeout ─────────────────────────────
$_lifetime = defined('SESSION_LIFETIME') ? SESSION_LIFETIME : 7200;
if (isset($_SESSION['_last_activity']) &&
    (time() - $_SESSION['_last_activity']) > $_lifetime) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['_last_activity'] = time();

// ── Core auth functions ───────────────────────────────────────
function is_logged_in(): bool {
    return isset($_SESSION['user']);
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function has_role(array $roles): bool {
    $user = current_user();
    return (bool)$user && in_array($user['role'], $roles, true);
}

function is_super_admin_account(?array $user = null): bool {
    $user = $user ?? current_user();
    if (!$user) {
        return false;
    }

    return ($user['role'] ?? '') === 'super_admin';
}

function require_login(): void {
    if (!is_logged_in()) {
        $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
        // Dynamically compute the public base URL from SCRIPT_NAME so this works
        // on any vhost or subdirectory (mirrors public_base_url() in layout.php).
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if ($script !== '' && preg_match('#^(.*?/public)(?:/.*)?$#', $script, $m)) {
            $publicBase = rtrim($m[1], '/');
        } else {
            $publicBase = rtrim(str_replace('\\', '/', dirname($script)), '/');
        }
        $loginUrl = $publicBase . '/auth/login.php?force_login=1&next=' . rawurlencode($requestUri);
        header('Location: ' . $loginUrl);
        exit;
    }

    // REQ #3: Re-validate session against DB on every protected request so that
    // deleted or deactivated accounts are kicked out immediately (not after 2 h).
    // Also refreshes role/branch_id so stale session data never causes wrong access.
    // $conn is available globally once db.php has been included.
    global $conn;
    if ($conn instanceof mysqli) {
        $user = current_user();
        if ($user && !empty($user['id'])) {
            $userId = (int)$user['id'];
            $chk = $conn->prepare('SELECT id, role, branch_id, status, deleted_at FROM users WHERE id=? LIMIT 1');
            if ($chk) {
                $chk->bind_param('i', $userId);
                $chk->execute();
                $row = $chk->get_result()->fetch_assoc();
                $chk->close();
                // Force logout if user no longer exists, is deleted, or is inactive
                if (!$row || $row['deleted_at'] !== null || $row['status'] !== 'active') {
                    session_unset();
                    session_destroy();
                    session_start();
                    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
                    if ($script !== '' && preg_match('#^(.*?/public)(?:/.*)?$#', $script, $m)) {
                        $publicBase = rtrim($m[1], '/');
                    } else {
                        $publicBase = rtrim(str_replace('\\', '/', dirname($script)), '/');
                    }
                    header('Location: ' . $publicBase . '/auth/login.php?force_login=1');
                    exit;
                }
                // Keep role and branch_id in sync with DB so stale sessions
                // never cause incorrect 403s after an admin changes a user's role.
                if (isset($row['role']) && $_SESSION['user']['role'] !== $row['role']) {
                    $_SESSION['user']['role'] = $row['role'];
                }
                if (array_key_exists('branch_id', $row)) {
                    $_SESSION['user']['branch_id'] = $row['branch_id'] !== null ? (int)$row['branch_id'] : null;
                }
            }
        }
    }
}

function require_role(array $roles): void {
    require_login();
    if (!has_role($roles)) {
        http_response_code(403);
        echo '<!doctype html><html><head><title>403 Forbidden</title>
              <script src="https://cdn.tailwindcss.com"></script></head>
              <body class="flex min-h-screen items-center justify-center bg-slate-50">
              <div class="text-center">
                <h1 class="text-4xl font-bold text-rose-600">403</h1>
                <p class="mt-2 text-slate-600">You do not have permission to access this page.</p>
                <a href="javascript:history.back()" class="mt-4 inline-block text-sm font-semibold text-slate-700 underline">Go back</a>
              </div></body></html>';
        exit;
    }
}

// ── REQ #3: Branch-level access control ──────────────────────
// Validates that user can only access their assigned branch (unless super_admin or admin)
function require_branch(?int $requestedBranchId = null): void {
    require_login();
    $user = current_user();
    
    // super_admin and admin can access any branch
    $userRole = $user['role'] ?? '';
    if ($userRole === 'super_admin' || $userRole === 'admin') {
        return;
    }
    
    // If no specific branch was requested, allow — user stays in their own branch context
    if ($requestedBranchId === null || $requestedBranchId === 0) {
        return;
    }
    
    $userBranchId = (int)($user['branch_id'] ?? 0);

    // If the user has no branch assigned yet, allow access (admin will assign later)
    if ($userBranchId === 0) {
        return;
    }
    
    // Deny access if requesting a different branch
    if ($userBranchId !== $requestedBranchId) {
        http_response_code(403);
        echo '<!doctype html><html><head><title>403 Forbidden</title>
              <script src="https://cdn.tailwindcss.com"></script></head>
              <body class="flex min-h-screen items-center justify-center bg-slate-50">
              <div class="text-center">
                <h1 class="text-4xl font-bold text-rose-600">403</h1>
                <p class="mt-2 text-slate-600">You do not have permission to access this branch.</p>
                <a href="javascript:history.back()" class="mt-4 inline-block text-sm font-semibold text-slate-700 underline">Go back</a>
              </div></body></html>';
        exit;
    }
}

// ── REQ #9: bcrypt helpers ────────────────────────────────────
function hash_password(string $plain): string {
    $algo    = defined('PASSWORD_ALGO')    ? PASSWORD_ALGO    : PASSWORD_BCRYPT;
    $options = defined('PASSWORD_OPTIONS') ? PASSWORD_OPTIONS : ['cost' => 12];
    return password_hash($plain, $algo, $options);
}

function verify_password(string $plain, string $hash): bool {
    // Support both bcrypt ($2y$) and legacy SHA-256 (64-hex) hashes
    if (strlen($hash) === 64 && ctype_xdigit($hash)) {
        return hash_equals($hash, hash('sha256', $plain));
    }
    return password_verify($plain, $hash);
}

function needs_password_rehash(string $hash): bool {
    if (strlen($hash) === 64 && ctype_xdigit($hash)) {
        return true; // legacy SHA-256 → must upgrade to bcrypt
    }
    $algo    = defined('PASSWORD_ALGO')    ? PASSWORD_ALGO    : PASSWORD_BCRYPT;
    $options = defined('PASSWORD_OPTIONS') ? PASSWORD_OPTIONS : ['cost' => 12];
    return password_needs_rehash($hash, $algo, $options);
}

// ── REQ #2: CSRF token helpers ────────────────────────────────
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

function verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ── REQ #2: Session regeneration on privilege escalation ─────
function regenerate_session(): void {
    session_regenerate_id(true);
    $_SESSION['_last_activity'] = time();
}
