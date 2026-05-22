<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';

require_login();
require_role(['admin', 'super_admin']);

$currentUser = current_user();
$isSuperAdmin = has_role(['super_admin']) || is_super_admin_account($currentUser);

$msg = '';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
  header('Location: users.php');
  exit;
}

$stmt = $conn->prepare('SELECT id, branch_id, role, first_name, last_name, full_name, email, status FROM users WHERE id=? AND deleted_at IS NULL LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$editUser = $stmt->get_result()->fetch_assoc() ?: null;
$stmt->close();

if (!$editUser) {
  header('Location: users.php');
  exit;
}

// branch permission check for non-super-admins
if (!$isSuperAdmin) {
  $editUserBranchId = (int)($editUser['branch_id'] ?? 0);
  $userBranchId = (int)($currentUser['branch_id'] ?? 0);
  if ($editUserBranchId !== $userBranchId) {
    header('Location: users.php');
    exit;
  }
}

render_header('Edit Account');
?>

<div class="space-y-5">
  <div class="ui-panel p-5">
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-xl font-bold text-slate-900">Edit Account</h2>
        <p class="mt-0.5 text-sm text-slate-500">Edit user details on a dedicated page.</p>
      </div>
      <a class="soft-button" href="users.php">Back to list</a>
    </div>
  </div>

  <?php if ($msg): ?>
    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div>
  <?php endif; ?>

  <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <form id="editUserForm" method="post" class="mt-4 grid gap-3 md:grid-cols-2" action="users.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_user">
      <input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>">

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Full name</label>
        <input class="soft-input w-full" name="full_name" required value="<?= e($editUser['full_name'] ?? '') ?>">
      </div>

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
        <input class="soft-input w-full" type="email" name="email" required value="<?= e($editUser['email'] ?? '') ?>">
      </div>

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Role</label>
        <?php if (($editUser['role'] ?? '') === 'super_admin'): ?>
          <input class="soft-input w-full" value="Super Admin" readonly>
          <input type="hidden" name="role" value="super_admin">
        <?php else: ?>
          <select class="soft-input w-full" name="role" id="editRole" required>
            <?php foreach (['admin','staff','cashier','client'] as $roleOption): ?>
              <option value="<?= e($roleOption) ?>" <?= (($editUser['role'] ?? '') === $roleOption) ? 'selected' : '' ?>><?= ucfirst($roleOption) ?></option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
      </div>

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Status</label>
        <select class="soft-input w-full" name="status" required>
          <?php foreach (['active','inactive','pending'] as $statusOption): ?>
            <option value="<?= e($statusOption) ?>" <?= (($editUser['status'] ?? '') === $statusOption) ? 'selected' : '' ?>><?= ucfirst($statusOption) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Branch</label>
        <select class="soft-input w-full" name="branch_id">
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

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">New password</label>
        <input class="soft-input w-full" type="password" name="password" id="editPassword" placeholder="Leave blank to keep current password">
      </div>

      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Confirm new password</label>
        <input class="soft-input w-full" type="password" name="confirm_password" id="editConfirmPassword" placeholder="Re-enter new password">
      </div>

      <div class="md:col-span-2 flex gap-3">
        <button class="inline-flex w-32 items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition" type="submit">Update User</button>
        <a class="inline-flex w-32 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition" href="users.php">Cancel</a>
      </div>
    </form>
  </section>
</div>

<script>
  const editRoleSelect = document.getElementById('editRole');
  const editBranchSelect = document.querySelector('select[name="branch_id"]');
  const editPasswordInput = document.getElementById('editPassword');
  const editConfirmPasswordInput = document.getElementById('editConfirmPassword');

  function validatePassword(pwd) {
    const checks = {
      length: pwd.length >= 8,
      uppercase: /[A-Z]/.test(pwd),
      lowercase: /[a-z]/.test(pwd),
      number: /[0-9]/.test(pwd)
    };
    return checks;
  }

  function syncBranchField(roleEl, branchEl) {
    if (!roleEl || !branchEl) return;
    const role = roleEl.value;
    const needsBranch = ['admin', 'staff', 'cashier'].includes(role);
    const shouldDisable = role === 'client';
    branchEl.disabled = shouldDisable;
    if (!needsBranch) {
      try { branchEl.selectedIndex = -1; } catch (e) { branchEl.value = ''; }
    } else {
      if (!branchEl.value && branchEl.options.length > 0) branchEl.value = branchEl.options[0].value;
    }
  }

  if (editRoleSelect && editBranchSelect) {
    editRoleSelect.addEventListener('change', () => syncBranchField(editRoleSelect, editBranchSelect));
    syncBranchField(editRoleSelect, editBranchSelect);
  }

  // Validate password on submit
  const editForm = document.getElementById('editUserForm');
  if (editForm) {
    const emailInput = editForm.querySelector('input[name="email"]');

    function isValidEmail(val) {
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val.trim());
    }

    function showFieldError(inputEl, message) {
      inputEl.style.borderColor = '#ef4444';
      inputEl.style.boxShadow = '0 0 0 3px rgba(239,68,68,0.15)';
      let errEl = inputEl.nextElementSibling;
      if (!errEl || !errEl.classList.contains('inline-field-error')) {
        errEl = document.createElement('p');
        errEl.className = 'inline-field-error';
        errEl.style.cssText = 'margin:4px 0 0;font-size:12px;color:#dc2626;font-weight:500;';
        inputEl.parentNode.insertBefore(errEl, inputEl.nextSibling);
      }
      errEl.textContent = message;
    }

    function clearFieldError(inputEl) {
      inputEl.style.borderColor = '';
      inputEl.style.boxShadow = '';
      const errEl = inputEl.nextElementSibling;
      if (errEl && errEl.classList.contains('inline-field-error')) errEl.remove();
    }

    if (emailInput) {
      emailInput.addEventListener('blur', function () {
        if (this.value && !isValidEmail(this.value)) {
          showFieldError(this, 'Please enter a valid email address (e.g. user@example.com).');
        } else {
          clearFieldError(this);
        }
      });
      emailInput.addEventListener('input', function () {
        if (isValidEmail(this.value)) clearFieldError(this);
      });
    }

    editForm.addEventListener('submit', (e) => {
      let valid = true;

      // Email validation
      if (emailInput) {
        if (!emailInput.value || !isValidEmail(emailInput.value)) {
          showFieldError(emailInput, 'Please enter a valid email address.');
          valid = false;
        } else {
          clearFieldError(emailInput);
        }
      }

      // Password validation (only if a new password is entered)
      if (editPasswordInput && editPasswordInput.value.trim() !== '') {
        const checks = validatePassword(editPasswordInput.value);
        if (!checks.length || !checks.uppercase || !checks.lowercase || !checks.number) {
          if (valid) alert('New password must be at least 8 characters with 1 uppercase, 1 lowercase, and 1 number.');
          valid = false;
        } else if (editConfirmPasswordInput && editPasswordInput.value !== editConfirmPasswordInput.value) {
          if (valid) alert('New password and confirmation do not match.');
          valid = false;
        }
      }

      if (!valid) e.preventDefault();
    });
  }
</script>

<?php render_footer();
