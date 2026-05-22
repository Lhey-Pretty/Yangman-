<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin']);

function ensure_system_settings_table(mysqli $conn): void {
  $conn->query("CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(120) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
  )");
}

function get_setting(mysqli $conn, string $key, ?string $default = null): ?string {
  $stmt = $conn->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? LIMIT 1');
  if (!$stmt) {
    return $default;
  }
  $stmt->bind_param('s', $key);
  $stmt->execute();
  $res = $stmt->get_result()->fetch_assoc();
  if (!$res) {
    return $default;
  }
  return $res['setting_value'];
}

function upsert_setting(mysqli $conn, string $key, ?string $value): void {
  $stmt = $conn->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
  if (!$stmt) {
    return;
  }
  $stmt->bind_param('ss', $key, $value);
  $stmt->execute();
}

ensure_system_settings_table($conn);

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'save_settings') {
    $systemName = trim($_POST['system_name'] ?? 'Yangman System');
    $addressContact = trim($_POST['address_contact'] ?? '');
    $enableCash = isset($_POST['enable_cash']) ? '1' : '0';
    $enableGcash = isset($_POST['enable_gcash']) ? '1' : '0';
    $allowCustomOrders = isset($_POST['allow_custom_orders']) ? '1' : '0';
    $autoOrderStatus = trim($_POST['auto_order_status'] ?? 'pending');
    $allowedStatuses = ['pending', 'approved', 'processing', 'ready_for_pickup', 'completed', 'cancelled'];
    if (!in_array($autoOrderStatus, $allowedStatuses, true)) {
      $autoOrderStatus = 'pending';
    }

    $logoPath = get_setting($conn, 'system_logo', '');
    if (!empty($_FILES['system_logo']['name']) && is_uploaded_file($_FILES['system_logo']['tmp_name'])) {
      $ext = strtolower(pathinfo($_FILES['system_logo']['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
        $error = 'Logo file type is invalid. Allowed: jpg, jpeg, png, webp, svg.';
      } else {
        $fileName = 'logo_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.' . $ext;
        $target = __DIR__ . '/uploads/' . $fileName;
        if (move_uploaded_file($_FILES['system_logo']['tmp_name'], $target)) {
          $logoPath = 'uploads/' . $fileName;
        } else {
          $error = 'Failed to upload logo file.';
        }
      }
    }

    if ($error === '') {
      upsert_setting($conn, 'system_name', $systemName);
      upsert_setting($conn, 'system_logo', $logoPath ?: '');
      upsert_setting($conn, 'address_contact', $addressContact);
      upsert_setting($conn, 'enable_cash', $enableCash);
      upsert_setting($conn, 'enable_gcash', $enableGcash);
      upsert_setting($conn, 'allow_custom_orders', $allowCustomOrders);
      upsert_setting($conn, 'auto_order_status', $autoOrderStatus);

      write_audit_log($conn, 'SYSTEM_SETTINGS_UPDATE', 'system_settings', null, [
        'system_name' => $systemName,
        'enable_cash' => $enableCash,
        'enable_gcash' => $enableGcash,
        'allow_custom_orders' => $allowCustomOrders,
        'auto_order_status' => $autoOrderStatus,
      ]);
      $msg = 'System settings saved.';
    }
  }

  if ($action === 'change_admin_password') {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $user = current_user();

    if ($newPassword === '' || strlen($newPassword) < 6) {
      $error = 'New password must be at least 6 characters.';
    } elseif ($newPassword !== $confirmPassword) {
      $error = 'New password and confirmation do not match.';
    } else {
      $stmt = $conn->prepare('SELECT password_hash FROM users WHERE id=? LIMIT 1');
      $stmt->bind_param('i', $user['id']);
      $stmt->execute();
      $row = $stmt->get_result()->fetch_assoc();
      $currentHash = hash('sha256', $currentPassword);

      if (!$row || !hash_equals((string)$row['password_hash'], $currentHash)) {
        $error = 'Current password is incorrect.';
      } else {
        $newHash = hash('sha256', $newPassword);
        $updateStmt = $conn->prepare('UPDATE users SET password_hash=? WHERE id=?');
        $updateStmt->bind_param('si', $newHash, $user['id']);
        $updateStmt->execute();

        write_audit_log($conn, 'ADMIN_PASSWORD_CHANGE', 'users', (int)$user['id'], []);
        $msg = 'Admin password updated.';
      }
    }
  }
}

$systemName = get_setting($conn, 'system_name', 'Yangman System') ?? 'Yangman System';
$systemLogo = get_setting($conn, 'system_logo', '') ?? '';
$addressContact = get_setting($conn, 'address_contact', '') ?? '';
$enableCash = (get_setting($conn, 'enable_cash', '1') ?? '1') === '1';
$enableGcash = (get_setting($conn, 'enable_gcash', '1') ?? '1') === '1';
$allowCustomOrders = (get_setting($conn, 'allow_custom_orders', '1') ?? '1') === '1';
$autoOrderStatus = get_setting($conn, 'auto_order_status', 'pending') ?? 'pending';

render_header('System Settings');
?>
<style>
.settings-page{background:radial-gradient(circle at top right,rgba(59,130,246,.08),transparent 28%),radial-gradient(circle at left bottom,rgba(249,115,22,.08),transparent 24%),#f4f7fb}
.settings-shell{display:grid;gap:18px;max-width:1120px;margin:0 auto}
.settings-hero{background:linear-gradient(135deg,#0f172a 0%,#111827 55%,#1e293b 100%);color:#fff;border:1px solid rgba(148,163,184,.2);border-radius:24px;padding:24px;box-shadow:0 16px 44px rgba(15,23,42,.18)}
.settings-hero-top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}
.settings-kicker{font-size:.72rem;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#94a3b8}
.settings-hero h2{margin-top:8px;font-size:clamp(1.5rem,2.4vw,2.1rem);font-weight:800;letter-spacing:-.04em}
.settings-hero p{margin-top:6px;max-width:58rem;color:#cbd5e1}
.settings-badge{display:inline-flex;align-items:center;gap:8px;border-radius:999px;padding:8px 12px;background:rgba(255,255,255,.08);color:#e2e8f0;font-size:.82rem;font-weight:700}
.settings-alert{border-radius:16px;padding:12px 14px;font-size:.94rem}
.settings-grid{display:grid;gap:16px}
.settings-card{background:rgba(255,255,255,.96);border:1px solid #e5eaf1;border-radius:20px;padding:18px;box-shadow:0 1px 4px rgba(15,23,42,.05),0 4px 12px rgba(15,23,42,.04)}
.settings-card-header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:14px}
.settings-card-title{font-size:.72rem;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:#64748b}
.settings-card-subtitle{margin-top:4px;color:#64748b;font-size:.92rem}
.settings-grid-2{display:grid;gap:12px}
.settings-grid-2.cols-2{grid-template-columns:repeat(2,minmax(0,1fr))}
.settings-full{grid-column:1 / -1}
.settings-field,.settings-select,.settings-textarea,.settings-file{width:100%;border:1px solid #d7dde6;border-radius:14px;background:#fff;padding:12px 14px;color:#0f172a;font-size:.95rem;outline:none;transition:border-color 150ms,box-shadow 150ms,transform 120ms}
.settings-textarea{min-height:108px;resize:vertical}
.settings-field:focus,.settings-select:focus,.settings-textarea:focus{border-color:#3b82f6;box-shadow:0 0 0 4px rgba(59,130,246,.12)}
.settings-file{padding:11px 14px;background:#f8fafc;color:#475569}
.settings-switches{display:grid;gap:10px}
.settings-switch{display:flex;align-items:center;gap:10px;border:1px solid #d7dde6;border-radius:14px;padding:12px 14px;background:#fff;color:#0f172a;font-size:.95rem}
.settings-switch input{width:18px;height:18px;accent-color:#3b82f6}
.settings-note{margin-top:10px;font-size:.84rem;color:#64748b}
.settings-link{color:#2563eb;font-weight:700;text-decoration:none}
.settings-link:hover{text-decoration:underline}
.settings-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:4px}
.settings-primary,.settings-secondary{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 18px;border-radius:14px;font-size:.95rem;font-weight:800;text-decoration:none;transition:transform 120ms,box-shadow 160ms,background 160ms}
.settings-primary{border:none;background:linear-gradient(135deg,#0f172a,#1e293b);color:#fff;box-shadow:0 12px 20px rgba(15,23,42,.14)}
.settings-secondary{border:1px solid #d7dde6;background:#fff;color:#0f172a}
.settings-primary:hover,.settings-secondary:hover{transform:translateY(-1px)}
@media (max-width: 768px){.settings-grid-2.cols-2{grid-template-columns:1fr}}
</style>
<div class="settings-page -mx-4 -mt-4 px-4 py-4 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
  <div class="settings-shell mx-auto max-w-6xl">
    <section class="settings-hero">
      <div class="settings-hero-top">
        <div>
          <div class="settings-kicker">Administration</div>
          <h2>System Settings</h2>
          <p>Configure the system name, branding, payment options, and order behavior in one place.</p>
        </div>
        <div class="settings-badge">Admin-only panel</div>
      </div>
    </section>

    <?php if ($error): ?>
      <div data-alert class="settings-alert border border-rose-200 bg-rose-50 text-rose-700"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($msg): ?>
      <div data-alert class="settings-alert border border-emerald-200 bg-emerald-50 text-emerald-700"><?= e($msg) ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="settings-grid">
      <input type="hidden" name="action" value="save_settings">

      <article class="settings-card">
        <div class="settings-card-header">
          <div>
            <div class="settings-card-title">1. General Settings</div>
            <div class="settings-card-subtitle">Branding and contact details.</div>
          </div>
        </div>
        <div class="settings-grid-2 cols-2">
          <input class="settings-field" name="system_name" value="<?= e($systemName) ?>" placeholder="System Name" required>
          <input class="settings-file" type="file" name="system_logo" accept=".jpg,.jpeg,.png,.webp,.svg">
          <textarea class="settings-textarea settings-full" rows="4" name="address_contact" placeholder="Address / Contact"><?= e($addressContact) ?></textarea>
          <?php if ($systemLogo): ?>
            <div class="settings-note settings-full">Current logo: <a class="settings-link" href="<?= e($systemLogo) ?>" target="_blank" rel="noreferrer">View uploaded logo</a></div>
          <?php endif; ?>
        </div>
      </article>

      <div class="settings-grid-2 cols-2">
        <article class="settings-card">
          <div class="settings-card-header">
            <div>
              <div class="settings-card-title">2. Security Settings</div>
              <div class="settings-card-subtitle">Update admin password only when needed.</div>
            </div>
          </div>
          <div class="settings-note">Use the form below to change the admin password.</div>
        </article>
      </div>

      <div class="settings-grid-2 cols-2">
        <article class="settings-card">
          <div class="settings-card-header">
            <div>
              <div class="settings-card-title">3. Payment Settings</div>
              <div class="settings-card-subtitle">Choose which payment methods are available.</div>
            </div>
          </div>
          <div class="settings-switches">
            <label class="settings-switch"><input type="checkbox" name="enable_cash" <?= $enableCash ? 'checked' : '' ?>> Enable Cash</label>
            <label class="settings-switch"><input type="checkbox" name="enable_gcash" <?= $enableGcash ? 'checked' : '' ?>> Enable GCash</label>
          </div>
        </article>

        <article class="settings-card">
          <div class="settings-card-header">
            <div>
              <div class="settings-card-title">4. Order Settings</div>
              <div class="settings-card-subtitle">Control order behavior and default status.</div>
            </div>
          </div>
          <div class="settings-grid-2">
            <label class="settings-switch"><input type="checkbox" name="allow_custom_orders" <?= $allowCustomOrders ? 'checked' : '' ?>> Allow custom orders</label>
            <select class="settings-select" name="auto_order_status">
              <?php
              $statusOptions = [
                'pending' => 'Pending',
                'approved' => 'Confirmed',
                'processing' => 'In Production',
                'ready_for_pickup' => 'Ready for Pickup',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled',
              ];
              foreach ($statusOptions as $status => $label): ?>
                <option value="<?= e($status) ?>" <?= $autoOrderStatus === $status ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </article>
      </div>

      <div class="settings-actions">
        <button class="settings-primary" type="submit">Save System Settings</button>
      </div>
    </form>
  </div>
</div>
<?php render_footer();
