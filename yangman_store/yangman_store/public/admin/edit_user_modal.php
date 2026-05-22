<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';

require_login();
require_role(['admin', 'super_admin']);

$currentUser = current_user();
$isSuperAdmin = has_role(['super_admin']) || is_super_admin_account($currentUser);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
  http_response_code(400);
  echo 'Invalid user id.';
  exit;
}

$stmt = $conn->prepare('SELECT id, branch_id, role, first_name, last_name, full_name, email, status FROM users WHERE id=? AND deleted_at IS NULL LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$editUser = $stmt->get_result()->fetch_assoc() ?: null;
$stmt->close();

if (!$editUser) {
  http_response_code(404);
  echo 'User not found.';
  exit;
}

// branch permission check for non-super-admins
if (!$isSuperAdmin) {
  $editUserBranchId = (int)($editUser['branch_id'] ?? 0);
  $userBranchId = (int)($currentUser['branch_id'] ?? 0);
  if ($editUserBranchId !== $userBranchId) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
  }
}

// Render only the form fragment for modal injection
?>
<div style="padding: 16px; border-bottom: 1px solid #e2e8f0; display:flex; align-items:center; justify-content:space-between;">
  <h3 style="font-size:18px; font-weight:600; margin:0; color:#0f172a;">Edit Account</h3>
  <button type="button" class="close-edit-modal" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;padding:0;width:32px;height:32px;display:flex;align-items:center;justify-content:center;">×</button>
</div>
<form method="post" action="users.php" style="padding:16px;" id="modalEditForm">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_user">
  <input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>">

  <div style="margin-bottom:12px;">
    <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Full name</label>
    <input class="soft-input" style="width:100%;box-sizing:border-box;" name="full_name" required value="<?= e($editUser['full_name'] ?? '') ?>">
  </div>

  <div style="margin-bottom:12px;">
    <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Email</label>
    <input class="soft-input" style="width:100%;box-sizing:border-box;" type="email" name="email" required value="<?= e($editUser['email'] ?? '') ?>">
  </div>

  <div style="margin-bottom:12px;">
    <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Role</label>
    <?php if (($editUser['role'] ?? '') === 'super_admin'): ?>
      <input class="soft-input" style="width:100%;box-sizing:border-box;" value="Super Admin" readonly>
      <input type="hidden" name="role" value="super_admin">
    <?php else: ?>
      <select class="soft-input" style="width:100%;box-sizing:border-box;" name="role" id="editRole" required>
        <?php foreach (['admin','staff','cashier','client'] as $roleOption): ?>
          <option value="<?= e($roleOption) ?>" <?= (($editUser['role'] ?? '') === $roleOption) ? 'selected' : '' ?>><?= ucfirst($roleOption) ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
  </div>

  <div style="margin-bottom:12px;">
    <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Status</label>
    <select class="soft-input" style="width:100%;box-sizing:border-box;" name="status" required>
      <?php foreach (['active','inactive','pending'] as $statusOption): ?>
        <option value="<?= e($statusOption) ?>" <?= (($editUser['status'] ?? '') === $statusOption) ? 'selected' : '' ?>><?= ucfirst($statusOption) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div style="margin-bottom:12px;">
    <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Branch</label>
    <select class="soft-input" style="width:100%;box-sizing:border-box;" name="branch_id">
      <?php
      if ($isSuperAdmin) {
        $branchRows = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
      } else {
        $userBranchId = (int)($currentUser['branch_id'] ?? 0);
        if ($userBranchId <= 0) {
          $branchRows = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
        } else {
          $branchRows = $conn->prepare('SELECT id, name FROM branches WHERE id = ? AND deleted_at IS NULL ORDER BY name');
          $branchRows->bind_param('i', $userBranchId);
          $branchRows->execute();
          $branchRows = $branchRows->get_result();
        }
      }
      while ($branch = $branchRows->fetch_assoc()): 
      ?>
        <option value="<?= (int)$branch['id'] ?>" <?= ((int)($editUser['branch_id'] ?? 0) === (int)$branch['id']) ? 'selected' : '' ?>><?= e($branch['name']) ?></option>
      <?php endwhile; ?>
    </select>
  </div>

  <div style="margin-bottom:12px;">
    <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">New password</label>
    <input class="soft-input" style="width:100%;box-sizing:border-box;" type="password" name="password" id="editPassword" placeholder="Leave blank to keep current password">
  </div>

  <div style="margin-bottom:12px;">
    <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Confirm new password</label>
    <input class="soft-input" style="width:100%;box-sizing:border-box;" type="password" name="confirm_password" id="editConfirmPassword" placeholder="Re-enter new password">
  </div>

  <div style="display:flex;gap:12px;margin-top:8px;">
    <button class="soft-button" type="submit">Update User</button>
    <button type="button" class="close-edit-modal" style="border:1px solid #cbd5e1;background:white;border-radius:8px;padding:8px 12px;">Cancel</button>
  </div>
</form>
