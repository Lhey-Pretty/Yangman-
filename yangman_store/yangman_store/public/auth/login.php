<?php
// ============================================================
//  index.php – Login page
//  REQ #2  : Secure session + session regeneration on login
//  REQ #9  : bcrypt password verification + on-login rehash
//  REQ #11 : Server-side form validation
//  REQ #12 : Login rate-limit enforcement
//  REQ #13 : Audit logging
// ============================================================
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/audit.php';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

// Security headers
if (!headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self'; frame-ancestors 'none';");
    header("X-Frame-Options: DENY");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
}

$forceLogin = isset($_GET['force_login'])
  && $_GET['force_login'] === '1'
  && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST';

if ($forceLogin) {
    session_unset();
    session_destroy();
    session_start();
}

function role_home(string $role): string {
    return match($role) {
  'super_admin' => '../admin/index.php',
  'admin' => '../admin/index.php',
  'staff' => '../staff/index.php',
  'cashier' => '../cashier/index.php',
  'client' => '../client/index.php',
    default  => 'login.php',
    };
}

function safe_next_target(?string $next): string {
    $next = trim((string)$next);
    if ($next === '') {
        return '';
    }

    $parts = parse_url($next);
    if ($parts === false) {
        return '';
    }

    $path = (string)($parts['path'] ?? '');
    if ($path === '') {
        return '';
    }

    // Derive the allowed public base dynamically (same logic as public_base_url())
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if ($script !== '' && preg_match('#^(.*?/public)(?:/.*)?$#', $script, $m)) {
        $allowedBase = rtrim($m[1], '/') . '/';
    } else {
        $allowedBase = rtrim(str_replace('\\', '/', dirname($script)), '/') . '/';
    }

    // Reject anything that doesn't start with our own public path
    if (!str_starts_with($path, $allowedBase)) {
        return '';
    }

    // Reject protocol-relative or scheme-containing values
    if (preg_match('#^(https?:)?//#i', $next)) {
        return '';
    }

    $query = isset($parts['query']) ? '?' . $parts['query'] : '';
    return $path . $query;
}

if (isset($_SESSION['user']['role'])) {
    header('Location: ' . role_home((string)$_SESSION['user']['role']));
    exit;
}

$error   = '';
$success = '';
$clearLoginFields = $forceLogin;
$fieldErrors = [
  'email' => '',
  'password' => '',
];
$loginEmail = '';
$lockedOutSeconds = 0;
$nextTarget = safe_next_target($_GET['next'] ?? null);
if (isset($_GET['registered']) && $_GET['registered'] === '1') {
    $success = 'Registration successful. You can now log in.';
}
if (isset($_GET['timeout']) && $_GET['timeout'] === '1') {
    $success = '';
    $error   = 'Your session has expired. Please log in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    // REQ #2: CSRF check
    if (!verify_csrf()) {
        $error = 'Invalid request. Please try again.';
    } else {
    $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $ip       = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $loginEmail = $email;

        // REQ #11: validation
        if ($email === '' || $password === '') {
            $error = 'Email and password are required.';
      if ($email === '') {
        $fieldErrors['email'] = 'Email is required.';
      }
      if ($password === '') {
        $fieldErrors['password'] = 'Password is required.';
      }
          if ($email !== '') {
            record_login_attempt($conn, $email, $ip, false);
          }
      $clearLoginFields = true;
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
      $fieldErrors['email'] = 'Please enter a valid email address.';
          record_login_attempt($conn, $email, $ip, false);
      $clearLoginFields = true;
        } else {
            // REQ #12: rate-limit
            $rateCheck = check_login_rate_limit($conn, $email, $ip);
            if (!$rateCheck['allowed']) {
                $error = 'Too many attempts. Please try again later.';
                $lockedOutSeconds = (int)($rateCheck['remaining'] ?? 30);
        $fieldErrors['password'] = $error;
        $clearLoginFields = true;
                log_error($conn, 'LOGIN_RATE_LIMIT',
                    "Rate-limit exceeded for {$email} from {$ip}",
                    __FILE__, __LINE__, null, 'warning');
            } else {
                // REQ #5: parameterized query
                $stmt = $conn->prepare(
                    'SELECT u.id, u.branch_id, u.full_name, u.email, u.role, u.password_hash, b.name AS branch_name
                   FROM users u LEFT JOIN branches b ON b.id = u.branch_id
                   WHERE u.email = ? AND u.status = "active" AND u.deleted_at IS NULL LIMIT 1'
                );
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($user && is_super_admin_account($user)) {
                  $user['role'] = 'super_admin';
                }

                // REQ #9: bcrypt verify (also accepts legacy SHA-256)
                if ($user && verify_password($password, $user['password_hash'])) {
                    // REQ #9: upgrade legacy hash to bcrypt on-login
                    if (password_needs_rehash($user['password_hash'], PASSWORD_ALGO, PASSWORD_OPTIONS)) {
                        $newHash = hash_password($password);
                        $upd = $conn->prepare('UPDATE users SET password_hash=? WHERE id=? LIMIT 1');
                        $upd->bind_param('si', $newHash, $user['id']);
                        $upd->execute();
                        $upd->close();
                    }

                    record_login_attempt($conn, $email, $ip, true);

                    // Stamp last login
                    $stamp = $conn->prepare('UPDATE users SET last_login_at=NOW(), last_login_ip=? WHERE id=? LIMIT 1');
                    $uid   = (int)$user['id'];
                    $stamp->bind_param('si', $ip, $uid);
                    $stamp->execute();
                    $stamp->close();

                    // REQ #2: regenerate session ID to prevent fixation
                    regenerate_session();

                    $_SESSION['user'] = [
                        'id'            => (int)$user['id'],
                        'branch_id'     => isset($user['branch_id']) ? (int)$user['branch_id'] : null,
                        'branch_name'   => isset($user['branch_name']) ? (string)$user['branch_name'] : null,
                        'name'          => $user['full_name'],
                        'email'         => $user['email'],
                        'role'          => $user['role'],
                    ];

                    // REQ #13: audit log
                    record_session_log($conn, 'LOGIN_SUCCESS', [
                        'email' => $user['email'],
                        'role'  => $user['role'],
                        'ip'    => $ip,
                    ]);

                    if ($nextTarget !== '') {
                        header('Location: ' . $nextTarget);
                        exit;
                    }

                    header('Location: ' . role_home((string)$user['role']));
                    exit;
                }

                record_login_attempt($conn, $email, $ip, false);
                log_error($conn, 'LOGIN_FAILED',
                  "Failed login for {$email} from {$ip}",
                  __FILE__, __LINE__, null, 'warning');
                record_session_log($conn, 'LOGIN_FAILED', [
                  'email' => $email,
                  'ip' => $ip,
                ]);
                // Re-check rate limit after recording — triggers lockout on the 3rd failed attempt
                $reCheck = check_login_rate_limit($conn, $email, $ip);
                if (!$reCheck['allowed']) {
                    $error = 'Too many attempts. Please try again later.';
                    $lockedOutSeconds = (int)($reCheck['remaining'] ?? 30);
                    $fieldErrors['password'] = $error;
                } else {
                    $error = 'Invalid email or password.';
                    $fieldErrors['email'] = 'Invalid email or password.';
                    $fieldErrors['password'] = 'Invalid email or password.';
                }
                $clearLoginFields = true;
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Login – Yangman System</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    * { margin:0; padding:0; box-sizing:border-box; font-family:'Inter',sans-serif; }
    .font-brand { font-family:'Poppins',sans-serif; }
    html,body { height:100%; overflow:hidden; }
    body { background:linear-gradient(135deg,#0f172a 0%,#1e293b 50%,#111827 100%); min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:12px; }
    .login-header-top { text-align:center; margin-bottom:16px; color:white; }
    .portal-label { font-size:11px; letter-spacing:2px; color:#9ca3af; text-transform:uppercase; margin-bottom:6px; font-weight:600; }
    .portal-title { font-size:30px; font-weight:800; color:white; margin-bottom:4px; letter-spacing:-0.02em; }
    .portal-subtitle { font-size:13px; color:#d1d5db; font-weight:500; }
    .login-container { width:100%; max-width:500px; }
    .login-card { background:white; border-radius:16px; overflow:hidden; box-shadow:0 20px 60px rgba(0,0,0,.3); }
    .login-card-header { background:linear-gradient(135deg,#0f172a 0%,#111827 70%,#1e293b 100%); padding:18px 28px; text-align:center; color:white; }
    .login-icon { width:56px; height:56px; background:#fff; border:3px solid #f97316; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 10px; font-size:24px; overflow:hidden; }
    .login-card-title { font-size:22px; font-weight:700; margin-bottom:4px; font-family:'Poppins',sans-serif; }
    .login-card-subtitle { font-size:13px; opacity:.95; }
    .login-card-body { padding:20px 28px; }
    .form-group { margin-bottom:14px; }
    .form-label { display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:10px; }
    .form-input { width:100%; padding:10px 14px; border:2px solid #e5e7eb; border-radius:10px; font-size:14px; transition:all .3s ease; background:#fff; }
    .form-input:focus { outline:none; border-color:#f97316; box-shadow:0 0 0 4px rgba(249,115,22,.12); }
    .form-input.error { border-color:#ef4444; box-shadow:0 0 0 4px rgba(239,68,68,.1); }
    .form-input::placeholder { color:#d1d5db; }
    .form-error { font-size:12px; color:#ef4444; margin-top:6px; display:none; }
    .form-error.visible { display:block; }
    .submit-button { width:100%; padding:11px; background:linear-gradient(135deg,#f97316 0%,#ea580c 100%); color:white; border:none; border-radius:10px; font-size:14px; font-weight:600; cursor:pointer; transition:all .3s ease; }
    .submit-button:hover { transform:translateY(-2px); box-shadow:0 8px 20px rgba(249,115,22,.35); }
    .submit-button:active { transform:translateY(0); }
    .divider { text-align:center; margin:12px 0; font-size:13px; color:#9ca3af; }
    .register-link { width:100%; padding:11px; background:#0f172a; color:#f97316; border:none; border-radius:10px; font-size:14px; font-weight:600; cursor:pointer; text-decoration:none; text-align:center; display:block; transition:all .3s ease; }
    .register-link:hover { background:#1e293b; transform:translateY(-2px); }
    .back-link { text-align:center; margin-top:10px; }
    .back-link a { font-size:12px; color:#9ca3af; text-decoration:none; transition:color .3s; }
    .back-link a:hover { color:#6b7280; }
    .alert { padding:10px 14px; border-radius:10px; font-size:13px; margin-bottom:12px; display:none; }
    .alert.visible { display:block; }
    .alert.error { background:#fee2e2; border:1px solid #fecaca; color:#991b1b; }
    .alert.success { background:#dcfce7; border:1px solid #86efac; color:#166534; }
    @media(max-width:600px){ .portal-title{font-size:24px;} .login-header-top{margin-bottom:10px;} .login-card-header{padding:14px 18px;} .login-card-body{padding:16px 18px;} .login-card-title{font-size:18px;} }
  </style>
</head>
<body>
  <div class="login-container">
    <div class="login-card">
      <div class="login-card-header">
        <div class="login-icon" style="overflow:hidden;padding:0;">
          <img src="../assets/images/logo.png" alt="Yangman" style="width:100%;height:100%;object-fit:cover;">
        </div>
        <h2 class="login-card-title">Welcome to Yangman</h2>
        <p class="login-card-subtitle">Sign in to your account</p>
      </div>

      <div class="login-card-body">
        <?php if ($error): ?>
          <div id="alertError" class="alert error visible">
            <strong>Error:</strong> <span id="alertErrorMsg"><?= htmlspecialchars($error, ENT_QUOTES) ?></span>
          </div>
        <?php else: ?>
          <div id="alertError" class="alert error">
            <strong>Error:</strong> <span id="alertErrorMsg"></span>
          </div>
        <?php endif; ?>
        <?php if ($success): ?>
          <div id="alertSuccess" class="alert success visible">
            <strong>Success:</strong> <?= htmlspecialchars($success, ENT_QUOTES) ?>
          </div>
        <?php endif; ?>

        <form method="post" novalidate id="loginForm"
              data-clear-on-load="<?= $clearLoginFields ? '1' : '0' ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="login">

          <div class="form-group">
            <label class="form-label" for="loginEmail">Email Address</label>
            <input id="loginEmail" type="email" name="email" class="form-input"
                   placeholder="your@email.com" required autofocus
                   autocomplete="email" autocorrect="off" autocapitalize="none"
                   value="<?= $clearLoginFields ? '' : htmlspecialchars($loginEmail ?: ($_POST['email'] ?? ''), ENT_QUOTES) ?>">
            <div class="form-error" id="emailErr"><?= htmlspecialchars($fieldErrors['email'] ?: '', ENT_QUOTES) ?></div>
          </div>

          <div class="form-group">
            <label class="form-label" for="passwordInput">Password</label>
            <input id="passwordInput" type="password" name="password" class="form-input"
                   placeholder="Enter your password" required autocomplete="current-password">
            <div class="form-error" id="passErr"><?= htmlspecialchars($fieldErrors['password'] ?: '', ENT_QUOTES) ?></div>
          </div>

          <button type="submit" id="submitBtn" class="submit-button">Sign In</button>
        </form>

        <div class="divider">or</div>
        <a href="register.php" class="register-link">Create New Account</a>
        <div class="back-link"><a href="../landing.php">← Back to Landing Page</a></div>
      </div>
    </div>
  </div>

  <script>
    (function () {
      const form = document.getElementById('loginForm');
      const emailEl = document.getElementById('loginEmail');
      const passEl = document.getElementById('passwordInput');
      const emailErr = document.getElementById('emailErr');
      const passErr = document.getElementById('passErr');
      const submitBtn = document.getElementById('submitBtn');
      const alertErrorMsg = document.getElementById('alertErrorMsg');
      const clearOnLoad = form && form.dataset.clearOnLoad === '1';
      const lockedOutSeconds = <?= (int)$lockedOutSeconds ?>;

      if (lockedOutSeconds > 0) {
        emailEl.disabled = true;
        passEl.disabled = true;
        submitBtn.disabled = true;
        submitBtn.style.opacity = '0.5';
        submitBtn.style.cursor = 'not-allowed';
        let remaining = lockedOutSeconds;
        function updateCountdown() {
          if (alertErrorMsg) {
            alertErrorMsg.textContent = 'Too many attempts. Please try again in ' + remaining + ' second(s).';
          }
        }
        updateCountdown();
        const timer = setInterval(function() {
          remaining--;
          if (remaining <= 0) {
            clearInterval(timer);
            emailEl.disabled = false;
            passEl.disabled = false;
            submitBtn.disabled = false;
            submitBtn.style.opacity = '';
            submitBtn.style.cursor = '';
            const alertBox = document.getElementById('alertError');
            if (alertBox) alertBox.classList.remove('visible');
            emailEl.focus();
          } else {
            updateCountdown();
          }
        }, 1000);
      }

      if (clearOnLoad) {
        form.reset();
        emailEl.value = '';
        passEl.value = '';
      }

      // Show errors if they exist from server-side validation
      if (emailErr && emailErr.textContent.trim()) {
        emailEl.classList.add('error');
        emailErr.classList.add('visible');
      }
      if (passErr && passErr.textContent.trim()) {
        passEl.classList.add('error');
        passErr.classList.add('visible');
      }

      function showError(inputEl, errorEl, message = '') {
        inputEl.classList.add('error');
        errorEl.classList.add('visible');
        if (message) errorEl.textContent = message;
      }

      function hideError(inputEl, errorEl) {
        inputEl.classList.remove('error');
        errorEl.classList.remove('visible');
        errorEl.textContent = '';
      }

      form.addEventListener('submit', function (e) {
        let valid = true;
        const emailVal = emailEl.value.trim();
        const passVal = passEl.value;

        if (!emailVal || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
          showError(emailEl, emailErr, 'Please enter a valid email address.');
          valid = false;
        } else {
          hideError(emailEl, emailErr);
        }

        if (!passVal) {
          showError(passEl, passErr, 'Password is required.');
          valid = false;
        } else {
          hideError(passEl, passErr);
        }

        if (!valid) e.preventDefault();
      });

      // Real-time validation
      emailEl.addEventListener('blur', function() {
        if (this.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.value)) {
          showError(this, emailErr, 'Please enter a valid email address.');
        } else {
          hideError(this, emailErr);
        }
      });

      passEl.addEventListener('blur', function() {
        if (!this.value) {
          showError(this, passErr, 'Password is required.');
        } else {
          hideError(this, passErr);
        }
      });
    })();
  </script>
</body>
</html>
