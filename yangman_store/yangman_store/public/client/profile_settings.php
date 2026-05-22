<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin', 'staff', 'cashier', 'client']);

$user = current_user();
$msg = '';
$error = '';

function validate_password_strength(string $password): ?string {
    if (strlen($password) === 0) {
        return null; // Password change is optional
    }
    
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must contain at least one lowercase letter.';
    }
    
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must contain at least one uppercase letter.';
    }
    
    if (!preg_match('/[a-zA-Z]/', $password)) {
        return 'Password must contain at least one letter.';
    }
    
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $retypePassword = $_POST['retype_password'] ?? '';

    if ($fullName === '') {
        $error = 'Full name is required.';
    } elseif ($newPassword !== '') {
        // Password change requested
        if ($currentPassword === '') {
            $error = 'Current password is required to change password.';
        } else {
            // Verify current password
            $userRow = $conn->query('SELECT password_hash FROM users WHERE id=' . (int)$user['id'] . ' LIMIT 1')->fetch_assoc();
            if (!verify_password($currentPassword, $userRow['password_hash'])) {
                $error = 'Current password is incorrect.';
            } elseif ($newPassword !== $retypePassword) {
                $error = 'New passwords do not match.';
            } else {
                $validationError = validate_password_strength($newPassword);
                if ($validationError) {
                    $error = $validationError;
                } else {
                    // Update both name and password
                    $stmt = $conn->prepare('UPDATE users SET full_name=? WHERE id=?');
                    $stmt->bind_param('si', $fullName, $user['id']);
                    $stmt->execute();
                    
                    $hash = hash_password($newPassword);
                    $pwStmt = $conn->prepare('UPDATE users SET password_hash=? WHERE id=?');
                    $pwStmt->bind_param('si', $hash, $user['id']);
                    $pwStmt->execute();
                    
                    $_SESSION['user']['name'] = $fullName;
                    $msg = 'Profile and password updated successfully.';
                    write_audit_log($conn, 'PROFILE_SETTINGS_UPDATE', 'users', (int)$user['id'], [
                        'full_name' => $fullName,
                        'password_updated' => true
                    ]);
                }
            }
        }
    } else {
        // Only name update, no password change
        $stmt = $conn->prepare('UPDATE users SET full_name=? WHERE id=?');
        $stmt->bind_param('si', $fullName, $user['id']);
        $stmt->execute();
        
        $_SESSION['user']['name'] = $fullName;
        $msg = 'Profile settings updated.';
        write_audit_log($conn, 'PROFILE_SETTINGS_UPDATE', 'users', (int)$user['id'], [
            'full_name' => $fullName,
            'password_updated' => false
        ]);
    }
}

$row = $conn->query('SELECT full_name, email, role, created_at FROM users WHERE id=' . (int)$user['id'] . ' LIMIT 1')->fetch_assoc();

render_header('Profile Settings');
?>
<section class="rounded-2xl border border-[#d8d1c0] bg-white p-6 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Profile Settings</h2>
  <p class="mt-1 text-sm text-slate-600">Manage your account name and password.</p>

  <?php if ($error): ?>
    <div data-alert class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700"><?= e($error) ?></div>
  <?php endif; ?>
  <?php if ($msg): ?>
    <div data-alert class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div>
  <?php endif; ?>

  <form method="post" class="mt-5 grid gap-4 sm:grid-cols-2">
    <div>
      <label class="mb-1 block text-sm font-medium text-slate-700">Full name</label>
      <input class="w-full rounded-lg border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm" name="full_name" value="<?= e($row['full_name'] ?? '') ?>" required>
    </div>
    <div>
      <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
      <input class="w-full rounded-lg border border-slate-300 bg-slate-100 text-slate-900 px-3 py-2 text-sm" value="<?= e($row['email'] ?? '') ?>" disabled>
    </div>
    <div>
      <label class="mb-1 block text-sm font-medium text-slate-700">Role</label>
      <input class="w-full rounded-lg border border-slate-300 bg-slate-100 text-slate-900 px-3 py-2 text-sm" value="<?= e($row['role'] ?? '') ?>" disabled>
    </div>
    <div></div>
    
    <div class="sm:col-span-2 border-t border-slate-200 pt-4">
      <h3 class="text-sm font-semibold text-slate-900 mb-4">Change Password (optional)</h3>
      <p class="text-xs text-slate-500 mb-4">Password requirements: Min 8 characters, must include uppercase and lowercase letters.</p>
    </div>
    
    <div>
      <label class="mb-1 block text-sm font-medium text-slate-700">Current Password</label>
      <input class="w-full rounded-lg border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm" type="password" name="current_password" placeholder="Required to change password">
    </div>
    <div></div>
    
    <div>
      <label class="mb-1 block text-sm font-medium text-slate-700">New Password</label>
      <input class="w-full rounded-lg border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm" type="password" name="new_password" placeholder="Leave blank to keep current">
    </div>
    <div>
      <label class="mb-1 block text-sm font-medium text-slate-700">Retype New Password</label>
      <input class="w-full rounded-lg border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm" type="password" name="retype_password" placeholder="Confirm new password">
    </div>
    
    <button class="sm:col-span-2 rounded-lg bg-[#111214] px-4 py-2.5 text-sm font-semibold text-[#f4ebd4] transition hover:bg-[#1d1f23]" type="submit">Save Changes</button>
  </form>
</section>
<?php render_footer();
