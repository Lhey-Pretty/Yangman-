<?php
// ============================================================
//  register.php – Customer self-registration
//  REQ #9  : bcrypt hashing
//  REQ #11 : Full server + client-side form validation
//  REQ #13 : Audit log on registration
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

function role_home(string $role): string {
    return match($role) {
    'admin', 'staff', 'cashier' => '../dashboard.php',
    'client' => '../client/shop.php',
    default  => 'login.php',
    };
}

if (isset($_SESSION['user']['role'])) {
    header('Location: ' . role_home((string)$_SESSION['user']['role']));
    exit;
}

$errors = [];
$values = ['full_name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Invalid request token. Please refresh and try again.';
    } else {
        $fullName        = trim($_POST['full_name']        ?? '');
        $email           = trim($_POST['email']            ?? '');
        $password        = $_POST['password']        ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $values = ['full_name' => $fullName, 'email' => $email];
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        // Rate-limit registrations by IP using a dedicated table (separate from login attempts)
        $rateCheck = check_registration_rate_limit($conn, $ip);
        if (!$rateCheck['allowed']) {
            $errors[] = $rateCheck['message'] ?: 'Too many registration attempts. Please try again later.';
        } else {
        // REQ #11: validation
        if ($fullName === '')                              $errors[] = 'Full name is required.';
        elseif (strlen($fullName) < 2)                   $errors[] = 'Full name must be at least 2 characters.';
        if ($email === '')                                 $errors[] = 'Email is required.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if ($password === '')                              $errors[] = 'Password is required.';
        elseif (strlen($password) < 8)                   $errors[] = 'Password does not meet the required rules.';
        elseif (!preg_match('/[A-Z]/', $password))       $errors[] = 'Password must contain at least one uppercase letter.';
        elseif (!preg_match('/[0-9]/', $password))       $errors[] = 'Password must contain at least one number.';
        if ($password !== $confirmPassword)               $errors[] = 'Passwords do not match.';

        if (empty($errors)) {
            $chk = $conn->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
            $chk->bind_param('s', $email);
            $chk->execute();
            if ($chk->get_result()->fetch_assoc()) {
                $errors[] = 'Email is already registered. Please log in.';
            }
            $chk->close();
        }

        if (empty($errors)) {
            $nameParts = preg_split('/\s+/', $fullName, 2);
            $firstName = $nameParts[0] ?? 'Customer';
            $lastName  = $nameParts[1] ?? 'User';
            $role      = 'client';
            $status    = 'active';
            // REQ #9: bcrypt
            $hash = hash_password($password);

            $ins = $conn->prepare(
                'INSERT INTO users
                    (branch_id, role, first_name, last_name, full_name, email, password_hash, status)
                 VALUES (NULL,?,?,?,?,?,?,?)'
            );
            $ins->bind_param('sssssss', $role, $firstName, $lastName, $fullName, $email, $hash, $status);

            if ($ins->execute()) {
                $newId = (int)$conn->insert_id;
                $ins->close();

                $cli = $conn->prepare('INSERT INTO clients (user_id) VALUES (?)');
                $cli->bind_param('i', $newId);
                $cli->execute();
                $cli->close();

                write_audit_log($conn, 'CLIENT_REGISTER', 'users', $newId, [
                    'email' => $email, 'role' => 'client',
                ]);

                record_registration_attempt($conn, $ip);
                header('Location: login.php?registered=1');
                exit;
            }

            $errors[] = 'Registration failed. Please try again.';
            log_error($conn, 'REGISTER_FAILED', $conn->error, __FILE__, __LINE__, null, 'error');
            record_registration_attempt($conn, $ip);
            $ins->close();
        } else {
            // Validation failed — record failed attempt
            record_registration_attempt($conn, $ip);
        }
        } // end rate-limit else
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Register – Yangman System</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  <style>
    * { margin:0; padding:0; box-sizing:border-box; font-family:'Inter',sans-serif; }
    .font-brand { font-family:'Poppins',sans-serif; }
    html,body { height:100%; overflow-y:auto; }
    body { background:linear-gradient(135deg,#0f172a 0%,#1e293b 50%,#111827 100%); min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:16px 12px; }
    .reg-header-top { text-align:center; margin-bottom:16px; color:white; }
    .portal-label { font-size:11px; letter-spacing:2px; color:#9ca3af; text-transform:uppercase; margin-bottom:6px; font-weight:600; }
    .portal-title { font-size:30px; font-weight:800; color:white; margin-bottom:4px; letter-spacing:-0.02em; }
    .portal-subtitle { font-size:13px; color:#d1d5db; font-weight:500; }
    .reg-container { width:100%; max-width:500px; }
    .reg-card { background:white; border-radius:16px; overflow:hidden; box-shadow:0 20px 60px rgba(0,0,0,.3); }
    .reg-card-header { background:linear-gradient(135deg,#0f172a 0%,#111827 70%,#1e293b 100%); padding:18px 28px; text-align:center; color:white; }
    .reg-icon { width:56px; height:56px; background:#fff; border:3px solid #f97316; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 10px; font-size:24px; overflow:hidden; }
    .reg-card-title { font-size:22px; font-weight:700; margin-bottom:4px; font-family:'Poppins',sans-serif; }
    .reg-card-subtitle { font-size:13px; opacity:.95; }
    .reg-card-body { padding:20px 28px; }
    .form-group { margin-bottom:14px; }
    .form-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px; }
    .form-label { display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:8px; }
    .form-input { width:100%; padding:10px 14px; border:2px solid #e5e7eb; border-radius:10px; font-size:14px; transition:all .3s ease; background:#fff; color:#0f172a; }
    .form-input:focus { outline:none; border-color:#f97316; box-shadow:0 0 0 4px rgba(249,115,22,.12); }
    .form-input.error { border-color:#ef4444; box-shadow:0 0 0 4px rgba(239,68,68,.1); }
    .form-input::placeholder { color:#d1d5db; }
    .form-error { font-size:12px; color:#ef4444; margin-top:5px; display:none; }
    .form-error.visible { display:block; }
    .rule-list { list-style:none; margin-top:8px; display:flex; flex-direction:column; gap:4px; }
    .rule-list li { font-size:11.5px; display:flex; align-items:center; gap:6px; }
    .submit-button { width:100%; padding:11px; background:linear-gradient(135deg,#f97316 0%,#ea580c 100%); color:white; border:none; border-radius:10px; font-size:14px; font-weight:600; cursor:pointer; transition:all .3s ease; margin-top:4px; }
    .submit-button:hover { transform:translateY(-2px); box-shadow:0 8px 20px rgba(249,115,22,.35); }
    .submit-button:active { transform:translateY(0); }
    .divider { text-align:center; margin:12px 0; font-size:13px; color:#9ca3af; }
    .signin-link { width:100%; padding:11px; background:#0f172a; color:#f97316; border:none; border-radius:10px; font-size:14px; font-weight:600; cursor:pointer; text-decoration:none; text-align:center; display:block; transition:all .3s ease; }
    .signin-link:hover { background:#1e293b; transform:translateY(-2px); }
    .back-link { text-align:center; margin-top:10px; }
    .back-link a { font-size:12px; color:#9ca3af; text-decoration:none; transition:color .3s; }
    .back-link a:hover { color:#6b7280; }
    .alert-errors { padding:10px 14px; border-radius:10px; font-size:13px; margin-bottom:12px; background:#fee2e2; border:1px solid #fecaca; color:#991b1b; }
    .alert-errors ul { padding-left:16px; margin:0; }
    @media(max-width:600px){ .portal-title{font-size:24px;} .reg-header-top{margin-bottom:10px;} .reg-card-header{padding:14px 18px;} .reg-card-body{padding:16px 18px;} .reg-card-title{font-size:18px;} .form-row{grid-template-columns:1fr;} }
  </style>
</head>
<body>
  <div class="reg-container">
    <div class="reg-card">
      <div class="reg-card-header">
        <div class="reg-icon" style="overflow:hidden;padding:0;">
          <img src="../assets/images/logo.png" alt="Yangman" style="width:100%;height:100%;object-fit:cover;">
        </div>
        <h2 class="reg-card-title">Customer Registration</h2>
        <p class="reg-card-subtitle">Create your account to browse &amp; order</p>
      </div>

      <div class="reg-card-body">
        <?php if (!empty($errors)): ?>
          <div class="alert-errors">
            <ul>
              <?php foreach ($errors as $e): ?>
                <li><?= htmlspecialchars($e, ENT_QUOTES) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" novalidate id="regForm">
          <?= csrf_field() ?>

          <div class="form-group">
            <label class="form-label">Full name</label>
            <input class="form-input" name="full_name" id="regName" required minlength="2"
                   placeholder="Juan Dela Cruz"
                   value="<?= htmlspecialchars($values['full_name'], ENT_QUOTES) ?>">
            <p class="form-error" id="nameErr">Full name is required (min 2 chars).</p>
          </div>

          <div class="form-group">
            <label class="form-label">Email</label>
            <input class="form-input" type="email" name="email" id="regEmail" required autocomplete="email"
                   placeholder="you@gmail.com"
                   value="<?= htmlspecialchars($values['email'], ENT_QUOTES) ?>">
            <p class="form-error" id="regEmailErr">Enter a valid email.</p>
          </div>

          <div class="form-row">
            <div>
              <label class="form-label">Password</label>
              <input class="form-input" type="password" name="password" id="regPass" required minlength="8"
                     placeholder="Min 8 chars, 1 upper, 1 digit" autocomplete="new-password">
              <ul class="rule-list">
                <li id="ruleLen" class="text-red-500"><span class="rule-dot">•</span><span>At least 8 characters</span></li>
                <li id="ruleUpper" class="text-red-500"><span class="rule-dot">•</span><span>At least 1 uppercase letter</span></li>
                <li id="ruleNum" class="text-red-500"><span class="rule-dot">•</span><span>At least 1 number</span></li>
              </ul>
            </div>
            <div>
              <label class="form-label">Confirm password</label>
              <input class="form-input" type="password" name="confirm_password" id="regConfirm" required
                     placeholder="Re-enter password" autocomplete="new-password">
              <p class="form-error" id="confirmErr">Passwords do not match.</p>
            </div>
          </div>

          <button type="submit" class="submit-button">Create Account</button>
        </form>

        <div class="divider">or</div>
        <a href="login.php" class="signin-link">Sign In to Existing Account</a>
        <div class="back-link"><a href="../landing.php">← Back to landing page</a></div>
      </div>
    </div>
  </div>

<script>
(function () {
  const form    = document.getElementById('regForm');
  const nameEl  = document.getElementById('regName');
  const emailEl = document.getElementById('regEmail');
  const passEl  = document.getElementById('regPass');
  const confEl  = document.getElementById('regConfirm');
  const ruleLen = document.getElementById('ruleLen');
  const ruleUpper = document.getElementById('ruleUpper');
  const ruleNum = document.getElementById('ruleNum');

  function paintRule(el, ok) {
    if (!el) return;
    el.style.color = ok ? '#059669' : '#ef4444';
    const dot = el.querySelector('.rule-dot');
    if (dot) dot.textContent = ok ? '✓' : '✕';
  }

  passEl.addEventListener('input', function () {
    const v = passEl.value;
    const hasLen = v.length >= 8;
    const hasUpper = /[A-Z]/.test(v);
    const hasNum = /[0-9]/.test(v);
    paintRule(ruleLen, hasLen);
    paintRule(ruleUpper, hasUpper);
    paintRule(ruleNum, hasNum);
  });

  form.addEventListener('submit', function (e) {
    let ok = true;

    function check(el, errEl, cond) {
      if (!cond) {
        if (errEl) errEl.classList.remove('hidden');
        el.classList.add('border-rose-400');
        ok = false;
      } else {
        if (errEl) errEl.classList.add('hidden');
        el.classList.remove('border-rose-400');
      }
    }

    check(nameEl,  document.getElementById('nameErr'),     nameEl.value.trim().length >= 2);
    check(emailEl, document.getElementById('regEmailErr'), /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailEl.value.trim()));
    check(passEl,  null,
      passEl.value.length >= 8 && /[A-Z]/.test(passEl.value) && /[0-9]/.test(passEl.value));
    check(confEl,  document.getElementById('confirmErr'),  passEl.value === confEl.value);

    if (!ok) e.preventDefault();
  });
})();
</script>
</body>
</html>
