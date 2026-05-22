<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';

require_login();
require_role(['admin', 'super_admin']);

$msg = '';

$currentUser = current_user();
$isSuperAdmin = has_role(['super_admin']) || is_super_admin_account($currentUser);

$editUser = null;
if (isset($_GET['edit']) && ctype_digit((string)($_GET['edit'] ?? ''))) {
  $editId = (int)$_GET['edit'];
  $stmt = $conn->prepare('SELECT id, branch_id, role, first_name, last_name, full_name, email, status FROM users WHERE id=? AND deleted_at IS NULL LIMIT 1');
  $stmt->bind_param('i', $editId);
  $stmt->execute();
  $editUser = $stmt->get_result()->fetch_assoc() ?: null;
  $stmt->close();

  if ($editUser && !$isSuperAdmin) {
    $editUserBranchId = (int)($editUser['branch_id'] ?? 0);
    $userBranchId = (int)($currentUser['branch_id'] ?? 0);
    if ($editUserBranchId !== $userBranchId) {
      // prevent editing users from other branches
      $editUser = null;
    }
  }
}

// Handle adding a new user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_user') {
  if (!verify_csrf()) {
    $msg = 'Invalid request token.';
  } else {
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $role     = trim($_POST['role'] ?? '');
    $status   = trim($_POST['status'] ?? 'active');
    $branchId = (int)($_POST['branch_id'] ?? 0);
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    $allowedRoles = ['admin', 'staff', 'cashier', 'client'];
    $allowedStatus = ['active', 'inactive', 'pending'];

    if ($fullName === '' || $email === '' || trim($password) === '') {
      $msg = 'Full name, email, and password are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $msg = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
      $msg = 'Password must be at least 8 characters.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
      $msg = 'Password must contain at least 1 uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $password)) {
      $msg = 'Password must contain at least 1 lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $password)) {
      $msg = 'Password must contain at least 1 number.';
    } elseif ($password !== $confirmPassword) {
      $msg = 'Password and confirm password do not match.';
    } elseif (!in_array($role, $allowedRoles, true)) {
      $msg = 'Invalid role selected.';
    } elseif (!in_array($status, $allowedStatus, true)) {
      $msg = 'Invalid status selected.';
    } elseif (in_array($role, ['admin','staff','cashier'], true) && $branchId <= 0) {
      $msg = 'Branch is required for admin, staff, and cashier accounts.';
    } elseif (!$isSuperAdmin && $branchId > 0 && (int)($currentUser['branch_id'] ?? 0) !== $branchId) {
      $msg = 'Branch admins can only create users in their own branch.';
    } else {
      $emailCheck = $conn->prepare('SELECT id FROM users WHERE email=? AND deleted_at IS NULL LIMIT 1');
      $emailCheck->bind_param('s', $email);
      $emailCheck->execute();
      $duplicate = $emailCheck->get_result()->fetch_assoc();
      $emailCheck->close();

      if ($duplicate) {
        $msg = 'Email already exists.';
      } else {
        $nameParts = preg_split('/\s+/', $fullName, 2);
        $firstName = $nameParts[0] ?? 'User';
        $lastName  = $nameParts[1] ?? 'Account';
        $branchDb  = in_array($role, ['admin','staff','cashier'], true) ? $branchId : null;
        $newHash   = hash_password($password);

        $ins = $conn->prepare('INSERT INTO users (branch_id, role, first_name, last_name, full_name, email, password_hash, status) VALUES (?,?,?,?,?,?,?,?)');
        $ins->bind_param('isssssss', $branchDb, $role, $firstName, $lastName, $fullName, $email, $newHash, $status);

        try {
          if ($ins->execute()) {
            $newUserId = (int)$conn->insert_id;
            if ($role === 'client') {

              $cli = $conn->prepare('INSERT INTO clients (user_id) VALUES (?)');
              $cli->bind_param('i', $newUserId);
              $cli->execute();
              $cli->close();
            }

            $msg = 'Account added.';
            write_audit_log($conn, 'CREATE_USER', 'users', $newUserId, [
              'email' => $email,
              'role' => $role,
              'status' => $status,
              'branch_id' => $branchDb,
            ]);
          } else {
            $msg = 'Error: ' . $conn->error;
          }
        } catch (mysqli_sql_exception $e) {
          if (strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'email') !== false) {
            $msg = 'Email already exists.';
          } else {
            $msg = 'Error: ' . $e->getMessage();
          }
        }

        $ins->close();
      }
    }
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_user') {
  if (!verify_csrf()) {
    $msg = 'Invalid request token.';
  } else {
    $userId   = (int)($_POST['user_id'] ?? 0);
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $role     = trim($_POST['role'] ?? '');
    $status   = trim($_POST['status'] ?? '');
    $branchId = (int)($_POST['branch_id'] ?? 0);
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    $allowedRoles = ['admin', 'staff', 'cashier', 'client'];
    $allowedStatus = ['active', 'inactive', 'pending'];

    $targetUserRole = '';
    $targetStmt = $conn->prepare('SELECT role, branch_id FROM users WHERE id=? AND deleted_at IS NULL LIMIT 1');
    $targetStmt->bind_param('i', $userId);
    $targetStmt->execute();
    $targetUser = $targetStmt->get_result()->fetch_assoc();
    $targetStmt->close();
    if ($targetUser) {
      $targetUserRole = (string)($targetUser['role'] ?? '');
    }

    if ($userId <= 0) {
      $msg = 'User is required.';
    } elseif (!$targetUser) {
      $msg = 'User not found.';
    } elseif ($targetUserRole === 'super_admin') {
      // Keep the single super_admin role locked and not editable via role dropdown.
      $role = 'super_admin';
      $branchId = 0;
    } elseif ($fullName === '' || $email === '') {
      $msg = 'Full name and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $msg = 'Please enter a valid email address.';
    } elseif (!in_array($role, $allowedRoles, true)) {
      $msg = 'Invalid role selected.';
    } elseif (!in_array($status, $allowedStatus, true)) {
      $msg = 'Invalid status selected.';
    } elseif (in_array($role, ['admin', 'staff', 'cashier'], true) && $branchId <= 0) {
      $msg = 'Branch is required for admin, staff, and cashier accounts.';
    } elseif (!$isSuperAdmin && $branchId > 0 && (int)($currentUser['branch_id'] ?? 0) !== $branchId) {
      $msg = 'Branch admins can only assign users to their own branch.';
    } else {
      $emailCheck = $conn->prepare('SELECT id FROM users WHERE email=? AND id<>? AND deleted_at IS NULL LIMIT 1');
      $emailCheck->bind_param('si', $email, $userId);
      $emailCheck->execute();
      $duplicate = $emailCheck->get_result()->fetch_assoc();
      $emailCheck->close();

      if ($duplicate) {
        $msg = 'Email already exists for another account.';
      } else {
        $nameParts = preg_split('/\s+/', $fullName, 2);
        $firstName = $nameParts[0] ?? 'User';
        $lastName  = $nameParts[1] ?? 'Account';
        $branchDb   = in_array($role, ['admin', 'staff', 'cashier'], true) ? $branchId : null;
        $hasPassword = trim($password) !== '';
        $stmt = null;

        if ($hasPassword && strlen($password) < 8) {
          $msg = 'Password must be at least 8 characters.';
        } elseif ($hasPassword && $password !== $confirmPassword) {
          $msg = 'Password and confirm password do not match.';
        } elseif ($hasPassword) {
          $newHash = hash_password($password);
          $stmt = $conn->prepare('UPDATE users SET branch_id=?, role=?, first_name=?, last_name=?, full_name=?, email=?, password_hash=?, status=? WHERE id=? LIMIT 1');
          $stmt->bind_param('issssissi', $branchDb, $role, $firstName, $lastName, $fullName, $email, $newHash, $status, $userId);
        } else {
          $stmt = $conn->prepare('UPDATE users SET branch_id=?, role=?, first_name=?, last_name=?, full_name=?, email=?, status=? WHERE id=? LIMIT 1');
          $stmt->bind_param('issssssi', $branchDb, $role, $firstName, $lastName, $fullName, $email, $status, $userId);
        }

        if ($msg === '') {
          if ($stmt->execute()) {
              $msg = 'Account updated.';
              write_audit_log($conn, 'UPDATE_USER', 'users', $userId, [
                'email' => $email,
                'role' => $role,
                'status' => $status,
                'branch_id' => $branchDb,
              ]);
              // fetch updated user row for AJAX response
              $uStmt = $conn->prepare('SELECT u.id, u.full_name, u.email, u.role, u.status, u.branch_id, b.name AS branch_name FROM users u LEFT JOIN branches b ON b.id = u.branch_id WHERE u.id = ? LIMIT 1');
              $uStmt->bind_param('i', $userId);
              $uStmt->execute();
              $updatedUser = $uStmt->get_result()->fetch_assoc() ?: null;
              $uStmt->close();
              $editUser = null;
              if (!empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => $msg, 'user' => $updatedUser]);
                exit;
              }
            } else {
              $msg = 'Error: ' . $conn->error;
              if (!empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $msg]);
                exit;
              }
            }
            $stmt->close();
        }
      }
    }
  }
}

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_user') {
    if (!verify_csrf()) {
    $msg = 'Invalid request token.';
    } else {
    $userId = (int)($_POST['user_id'] ?? 0);
    $current = current_user();
    $currentId = (int)($current['id'] ?? 0);

    if ($userId <= 0) {
      $msg = 'User is required.';
    } elseif ($userId === $currentId) {
      $msg = 'You cannot delete your own account.';
    } elseif (!$isSuperAdmin) {
      // Check if the user to delete is in the branch admin's branch
      $userCheckStmt = $conn->prepare('SELECT branch_id FROM users WHERE id=? AND deleted_at IS NULL LIMIT 1');
      $userCheckStmt->bind_param('i', $userId);
      $userCheckStmt->execute();
      $userToDelete = $userCheckStmt->get_result()->fetch_assoc();
      $userCheckStmt->close();
      
      $userBranchId = (int)($currentUser['branch_id'] ?? 0);
      $targetBranchId = (int)($userToDelete['branch_id'] ?? 0);
      
      if ($targetBranchId !== $userBranchId) {
        $msg = 'Branch admins can only delete users in their own branch.';
      } else {
        $del = $conn->prepare('UPDATE users SET deleted_at = NOW(), status = "inactive" WHERE id=? AND deleted_at IS NULL LIMIT 1');
        $del->bind_param('i', $userId);
        if ($del->execute()) {
          $msg = 'Account deleted.';
          write_audit_log($conn, 'DELETE_USER', 'users', $userId, ['deleted_by' => $currentId]);
        } else {
          $msg = 'Error: ' . $conn->error;
        }
        $del->close();
      }
    } else {
      $del = $conn->prepare('UPDATE users SET deleted_at = NOW(), status = "inactive" WHERE id=? AND deleted_at IS NULL LIMIT 1');
      $del->bind_param('i', $userId);
      if ($del->execute()) {
        $msg = 'Account deleted.';
        write_audit_log($conn, 'DELETE_USER', 'users', $userId, ['deleted_by' => $currentId]);
      } else {
        $msg = 'Error: ' . $conn->error;
      }
      $del->close();
    }
    }
  }

$q = trim($_GET['q'] ?? '');

$where = [];
$params = [];
$types = '';

// Branch admins can only see users in their own branch
$userBranchId = (int)($currentUser['branch_id'] ?? 0);
if (!$isSuperAdmin && $userBranchId > 0) {
  $where[] = 'u.branch_id = ?';
  $params[] = $userBranchId;
  $types .= 'i';
}

if ($q !== '') {
  $where[] = '(u.full_name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
  $types .= 'ss';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;

$countSql = 'SELECT COUNT(*) c FROM users u LEFT JOIN branches b ON b.id = u.branch_id WHERE u.deleted_at IS NULL';
if ($where) {
  $countSql .= ' AND ' . implode(' AND ', $where);
}
$countStmt = $conn->prepare($countSql);
if ($params) {
  $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalUsers = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$totalPages = max(1, (int)ceil($totalUsers / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$sql = 'SELECT u.id, u.branch_id, u.role, u.first_name, u.last_name, u.full_name, u.email, u.status, u.created_at, b.name AS branch_name
    FROM users u
    LEFT JOIN branches b ON b.id = u.branch_id
    WHERE u.deleted_at IS NULL';
if ($where) {
  $sql .= ' AND ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY u.full_name LIMIT ? OFFSET ?';
$stmt = $conn->prepare($sql);
$params[] = $perPage;
$params[] = $offset;
$types .= 'ii';
$stmt->bind_param($types, ...$params);
$stmt->execute();
$users = $stmt->get_result();

render_header('Accounts');
?>

<div class="space-y-5">
  <div class="ui-panel p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-xl font-bold text-slate-900">Accounts</h2>
        <p class="mt-0.5 text-sm text-slate-900">User list and account actions.</p>
      </div>
      <form method="get" class="flex items-center gap-2">
        <input class="soft-input w-64 max-w-full" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or email">
        <button class="soft-button" type="submit">Search</button>
      </form>
    </div>
  </div>

  <?php if ($msg): ?>
    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div>
  <?php endif; ?>

  <div>
    <button type="button" id="toggleAddForm" class="soft-button">Add Account</button>
  </div>

  <!-- Modal Backdrop -->
  <div id="modalBackdrop" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999;"></div>

  <!-- Modal Dialog -->
  <div id="addFormModal" style="display: none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1); z-index: 1000; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
    <div style="padding: 24px; border-bottom: 1px solid #e2e8f0;">
      <div style="display: flex; justify-content: space-between; align-items: center;">
        <div>
          <h3 style="font-size: 18px; font-weight: 600; color: #0f172a; margin: 0;">Create New Account</h3>
        </div>
        <button type="button" id="closeModalBtn" style="background: none; border: none; font-size: 24px; cursor: pointer; color: #64748b; padding: 0; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;">×</button>
      </div>
    </div>
    <form id="addUserForm" method="post" style="padding: 24px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_user">
      
      <div style="margin-bottom: 16px;">
        <label style="display: block; margin-bottom: 6px; font-size: 14px; font-weight: 500; color: #334155;">Full name</label>
        <input class="soft-input" style="width: 100%; box-sizing: border-box;" name="full_name" id="addFullName" required>
      </div>

      <div style="margin-bottom: 16px;">
        <label style="display: block; margin-bottom: 6px; font-size: 14px; font-weight: 500; color: #334155;">Email</label>
        <input class="soft-input" style="width: 100%; box-sizing: border-box;" type="email" name="email" id="addEmail" required>
      </div>

      <div style="margin-bottom: 16px;">
        <label style="display: block; margin-bottom: 6px; font-size: 14px; font-weight: 500; color: #334155;">Role</label>
        <select class="soft-input" style="width: 100%; box-sizing: border-box;" name="role" id="addRole" required>
          <?php foreach (['admin','staff','cashier','client'] as $roleOption): ?>
            <option value="<?= e($roleOption) ?>" <?= ($roleOption === 'staff') ? 'selected' : '' ?>><?= ucfirst($roleOption) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="margin-bottom: 16px;">
        <label style="display: block; margin-bottom: 6px; font-size: 14px; font-weight: 500; color: #334155;">Branch</label>
        <select class="soft-input" style="width: 100%; box-sizing: border-box;" name="branch_id" id="addBranch">
          <?php
          if ($isSuperAdmin) {
            $branchRows = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
          } else {
            $userBranchId = (int)($currentUser['branch_id'] ?? 0);
            if ($userBranchId <= 0) {
              // If the current admin has no branch assigned, show all branches so they can assign one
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
            <option value="<?= (int)$branch['id'] ?>"><?= e($branch['name']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <div style="margin-bottom: 16px;">
        <label style="display: block; margin-bottom: 6px; font-size: 14px; font-weight: 500; color: #334155;">Password</label>
        <input class="soft-input" style="width: 100%; box-sizing: border-box;" type="password" name="password" id="addPassword" required>
        <p id="passwordHint" style="margin-top: 8px; font-size: 12px; color: #64748b;">Password: 8+ chars, 1 UPPER, 1 lower, 1 number</p>
      </div>

      <div style="margin-bottom: 16px;">
        <label style="display: block; margin-bottom: 6px; font-size: 14px; font-weight: 500; color: #334155;">Confirm Password</label>
        <input class="soft-input" style="width: 100%; box-sizing: border-box;" type="password" name="confirm_password" id="addPasswordConfirm" required>
      </div>

      <div style="display: flex; gap: 12px; margin-top: 24px;">
        <button class="soft-button" style="flex: 1;" type="submit">Create Account</button>
        <button type="button" id="cancelModalBtn" style="flex: 1; border: 1px solid #cbd5e1; background: white; border-radius: 8px; padding: 10px 16px; font-size: 14px; font-weight: 600; color: #334155; cursor: pointer;">Cancel</button>
      </div>
    </form>
  </div>

  <!-- Edit Modal Backdrop -->
  <div id="editModalBackdrop" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999;"></div>

  <!-- Edit Modal Dialog -->
  <div id="editUserModal" style="display: none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1); z-index: 1000; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto;">
    <div style="padding: 16px; border-bottom: 1px solid #e2e8f0; display:flex; align-items:center; justify-content:space-between;">
      <h3 style="font-size:18px; font-weight:600; margin:0; color:#0f172a;">Edit Account</h3>
      <button type="button" class="close-edit-modal" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;padding:0;width:32px;height:32px;display:flex;align-items:center;justify-content:center;">×</button>
    </div>
    <form method="post" action="users.php" style="padding:16px;" id="editUserForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_user">
      <input type="hidden" name="user_id" id="editUserId" value="">

      <div style="margin-bottom:12px;">
        <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Full name</label>
        <input class="soft-input" style="width:100%;box-sizing:border-box;" name="full_name" id="editFullName" required>
      </div>

      <div style="margin-bottom:12px;">
        <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Email</label>
        <input class="soft-input" style="width:100%;box-sizing:border-box;" type="email" name="email" id="editEmail" required>
      </div>

      <div style="margin-bottom:12px;">
        <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Role</label>
        <div id="editRoleReadonlyWrap" style="display:none;">
          <input class="soft-input" style="width:100%;box-sizing:border-box;" value="Super Admin" readonly>
          <input type="hidden" name="role" value="super_admin" id="editRoleHidden">
        </div>
        <select class="soft-input" style="width:100%;box-sizing:border-box;" name="role" id="editRole" required>
          <?php foreach (['admin','staff','cashier','client'] as $roleOption): ?>
            <option value="<?= e($roleOption) ?>"><?= ucfirst($roleOption) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="margin-bottom:12px;">
        <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Status</label>
        <select class="soft-input" style="width:100%;box-sizing:border-box;" name="status" id="editStatus" required>
          <?php foreach (['active','inactive','pending'] as $statusOption): ?>
            <option value="<?= e($statusOption) ?>"><?= ucfirst($statusOption) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="margin-bottom:12px;">
        <label style="display:block;margin-bottom:6px;font-size:14px;color:#334155;">Branch</label>
        <select class="soft-input" style="width:100%;box-sizing:border-box;" name="branch_id" id="editBranchId">
          <?php
          if ($isSuperAdmin) {
            $editBranchRows = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
          } else {
            $userBranchId = (int)($currentUser['branch_id'] ?? 0);
            if ($userBranchId <= 0) {
              $editBranchRows = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
            } else {
              $editBranchRows = $conn->prepare('SELECT id, name FROM branches WHERE id = ? AND deleted_at IS NULL ORDER BY name');
              $editBranchRows->bind_param('i', $userBranchId);
              $editBranchRows->execute();
              $editBranchRows = $editBranchRows->get_result();
            }
          }
          while ($branch = $editBranchRows->fetch_assoc()):
          ?>
            <option value="<?= (int)$branch['id'] ?>"><?= e($branch['name']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <div style="display:flex;gap:12px;margin-top:8px;">
        <button class="soft-button" type="submit">Update User</button>
        <button type="button" class="close-edit-modal" style="border:none;background:none;padding:0;font-size:14px;font-weight:600;color:#334155;cursor:pointer;">Cancel</button>
      </div>
    </form>
  </div>

  <!-- Edit handled on a separate page (edit_user.php) to keep the list page clean -->

  <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-100 text-slate-900">
          <tr>
            <th class="px-4 py-3 text-left font-semibold">Name</th>
            <th class="px-4 py-3 text-left font-semibold">Role</th>
            <th class="px-4 py-3 text-left font-semibold">Status</th>
            <th class="px-4 py-3 text-left font-semibold">Branch</th>
            <th class="px-4 py-3 text-left font-semibold">Email</th>
            <th class="px-4 py-3 text-left font-semibold">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white text-slate-900">
          <?php while ($user = $users->fetch_assoc()): ?>
            <tr class="hover:bg-slate-50" data-user-id="<?= (int)$user['id'] ?>" data-full-name="<?= e($user['full_name']) ?>" data-email="<?= e($user['email']) ?>" data-role="<?= e($user['role']) ?>" data-status="<?= e($user['status']) ?>" data-branch-id="<?= (int)($user['branch_id'] ?? 0) ?>">
              <td class="px-4 py-3 font-medium text-slate-900"><?= e($user['full_name']) ?></td>
              <td class="px-4 py-3"><?= e($user['role']) ?></td>
              <td class="px-4 py-3"><?= e($user['status']) ?></td>
              <td class="px-4 py-3"><?= e($user['branch_name'] ?? '-') ?></td>
              <td class="px-4 py-3"><?= e($user['email']) ?></td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <a href="#" data-id="<?= (int)$user['id'] ?>" class="openEditBtn font-semibold text-slate-900 hover:underline">Edit</a>
                  <?php if ((int)$user['id'] !== (int)(current_user()['id'] ?? 0)): ?>
                    <form method="post" onsubmit="return confirm('Delete this account? This cannot be undone.');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_user">
                      <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                      <button type="submit" class="font-semibold text-rose-600 hover:underline">Delete</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </section>

  <?php if ($totalPages > 1): ?>
  <div class="mt-4 flex items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm">
    <span><?= number_format($totalUsers) ?> users · page <?= $page ?> of <?= $totalPages ?></span>
    <div class="flex flex-wrap gap-1">
      <?php for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
           class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $page ? 'bg-slate-900 text-white' : 'border border-slate-300 text-slate-900 hover:bg-slate-100' ?>">
          <?= $p ?>
        </a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
  const toggleBtn = document.getElementById('toggleAddForm');
  const formModal = document.getElementById('addFormModal');
  const modalBackdrop = document.getElementById('modalBackdrop');
  const closeModalBtn = document.getElementById('closeModalBtn');
  const cancelModalBtn = document.getElementById('cancelModalBtn');
  const addUserForm = document.getElementById('addUserForm');
  const passwordInput = document.getElementById('addPassword');
  const passwordConfirmInput = document.getElementById('addPasswordConfirm');
  const passwordHint = document.getElementById('passwordHint');
  const addRoleSelect = document.getElementById('addRole');
  const addBranchSelect = document.getElementById('addBranch');
  const editUserForm = document.getElementById('editUserForm');
  const editRoleSelect = document.getElementById('editRole');
  const editBranchSelect = editUserForm ? editUserForm.querySelector('select[name="branch_id"]') : null;

  function validatePassword(pwd) {
    const checks = {
      length: pwd.length >= 8,
      uppercase: /[A-Z]/.test(pwd),
      lowercase: /[a-z]/.test(pwd),
      number: /[0-9]/.test(pwd)
    };
    return checks;
  }

  function updatePasswordHint() {
    if (!passwordHint) return;

    const checks = validatePassword(passwordInput.value);
    const missing = [];

    if (!checks.length) missing.push('8+ chars');
    if (!checks.uppercase) missing.push('1 UPPER');
    if (!checks.lowercase) missing.push('1 lower');
    if (!checks.number) missing.push('1 number');

    if (missing.length === 0) {
      passwordHint.textContent = 'Password valid';
      passwordHint.style.color = '#16a34a';
      passwordHint.style.fontWeight = '600';
    } else {
      passwordHint.textContent = 'Missing: ' + missing.join(', ');
      passwordHint.style.color = '#dc2626';
      passwordHint.style.fontWeight = '600';
    }
  }

  function openModal() {
    formModal.style.display = 'block';
    modalBackdrop.style.display = 'block';
    document.getElementById('addFullName').focus();
  }

  function syncBranchField(roleEl, branchEl) {
    if (!roleEl || !branchEl) return;
    const role = roleEl.value;
    const needsBranch = ['admin', 'staff', 'cashier'].includes(role);
    const shouldDisable = role === 'client';
    branchEl.disabled = shouldDisable;
    if (!needsBranch) {
      // Clear selection so disabled select doesn't submit a branch value
      try {
        branchEl.selectedIndex = -1; // attempt to clear selection
      } catch (e) {
        branchEl.value = '';
      }
    } else {
      // Ensure there's a value selected when branch is required
      if (!branchEl.value || branchEl.value === '0' || branchEl.value === 0) {
        if (branchEl.options.length > 0) branchEl.value = branchEl.options[0].value;
      }
    }
  }

  function closeModal() {
    formModal.style.display = 'none';
    modalBackdrop.style.display = 'none';
  }

  function clearForm() {
    document.getElementById('addFullName').value = '';
    document.getElementById('addEmail').value = '';
    document.getElementById('addPassword').value = '';
    if (passwordConfirmInput) passwordConfirmInput.value = '';
    document.getElementById('addRole').value = 'staff';
      if (addBranchSelect) {
        addBranchSelect.value = '0'; // Reset branch field
        syncBranchField(addRoleSelect, addBranchSelect); // Trigger sync
      }
  }

  toggleBtn.addEventListener('click', openModal);
  closeModalBtn.addEventListener('click', closeModal);
  cancelModalBtn.addEventListener('click', () => {
    closeModal();
    clearForm();
  });
  modalBackdrop.addEventListener('click', closeModal);

  updatePasswordHint();
  passwordInput.addEventListener('input', updatePasswordHint);

  if (addRoleSelect && addBranchSelect) {
    addRoleSelect.addEventListener('change', () => syncBranchField(addRoleSelect, addBranchSelect));
    syncBranchField(addRoleSelect, addBranchSelect);
  }
  if (editRoleSelect && editBranchSelect) {
    editRoleSelect.addEventListener('change', () => syncBranchField(editRoleSelect, editBranchSelect));
    syncBranchField(editRoleSelect, editBranchSelect);
  }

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
    if (errEl && errEl.classList.contains('inline-field-error')) {
      errEl.remove();
    }
  }

  // Real-time email validation for Add modal
  const addEmailInput = document.getElementById('addEmail');
  if (addEmailInput) {
    addEmailInput.addEventListener('blur', function () {
      if (this.value && !isValidEmail(this.value)) {
        showFieldError(this, 'Please enter a valid email address (e.g. user@example.com).');
      } else {
        clearFieldError(this);
      }
    });
    addEmailInput.addEventListener('input', function () {
      if (isValidEmail(this.value)) clearFieldError(this);
    });
  }

  addUserForm.addEventListener('submit', (e) => {
    let valid = true;

    // Email validation
    const emailVal = addEmailInput ? addEmailInput.value : '';
    if (!emailVal || !isValidEmail(emailVal)) {
      if (addEmailInput) showFieldError(addEmailInput, 'Please enter a valid email address.');
      valid = false;
    } else if (addEmailInput) {
      clearFieldError(addEmailInput);
    }

    // Password validation
    const checks = validatePassword(passwordInput.value);
    if (!checks.length || !checks.uppercase || !checks.lowercase || !checks.number) {
      if (valid) alert('Password must be at least 8 characters with 1 uppercase, 1 lowercase, and 1 number.');
      valid = false;
    } else if (passwordConfirmInput && passwordInput.value !== passwordConfirmInput.value) {
      if (valid) alert('Password and confirm password do not match.');
      valid = false;
    }

    if (!valid) e.preventDefault();
  });

  const editModal = document.getElementById('editUserModal');
  const editBackdrop = document.getElementById('editModalBackdrop');
  const editUserId = document.getElementById('editUserId');
  const editFullName = document.getElementById('editFullName');
  const editEmail = document.getElementById('editEmail');
  const editRole = document.getElementById('editRole');
  const editStatus = document.getElementById('editStatus');
  const editBranchId = document.getElementById('editBranchId');
  const editRoleReadonlyWrap = document.getElementById('editRoleReadonlyWrap');
  const editRoleHidden = document.getElementById('editRoleHidden');

  function closeEditModal() {
    editModal.style.display = 'none';
    editBackdrop.style.display = 'none';
  }

  function openEditModal(btn) {
    const row = btn.closest('tr');
    if (!row) return;

    const userId = btn.getAttribute('data-id') || '';
    const fullName = row.getAttribute('data-full-name') || '';
    const email = row.getAttribute('data-email') || '';
    const role = row.getAttribute('data-role') || '';
    const status = row.getAttribute('data-status') || 'active';
    const branchId = row.getAttribute('data-branch-id') || '0';

    if (editUserId) editUserId.value = userId;
    if (editFullName) editFullName.value = fullName;
    if (editEmail) editEmail.value = email;
    if (editStatus) editStatus.value = status;

    if (editRole && editRoleReadonlyWrap && editRoleHidden) {
      if (role === 'super_admin') {
        editRoleReadonlyWrap.style.display = 'block';
        editRole.style.display = 'none';
        editRoleHidden.value = 'super_admin';
      } else {
        editRoleReadonlyWrap.style.display = 'none';
        editRole.style.display = 'block';
        editRole.value = role;
      }
    }

    if (editBranchId) {
      editBranchId.value = branchId;
    }

    editModal.style.display = 'block';
    editBackdrop.style.display = 'block';
  }

  document.querySelectorAll('.openEditBtn').forEach(btn => {
    btn.addEventListener('click', (ev) => {
      ev.preventDefault();
      openEditModal(btn);
    });
  });

  document.querySelectorAll('.close-edit-modal').forEach(btn => {
    btn.addEventListener('click', closeEditModal);
  });

  editBackdrop.addEventListener('click', closeEditModal);

  // Real-time email validation for Edit modal
  if (editEmail) {
    editEmail.addEventListener('blur', function () {
      if (this.value && !isValidEmail(this.value)) {
        showFieldError(this, 'Please enter a valid email address (e.g. user@example.com).');
      } else {
        clearFieldError(this);
      }
    });
    editEmail.addEventListener('input', function () {
      if (isValidEmail(this.value)) clearFieldError(this);
    });
  }

  // Email validation on Edit modal submit
  if (editUserForm) {
    editUserForm.addEventListener('submit', (e) => {
      const emailVal = editEmail ? editEmail.value : '';
      if (!emailVal || !isValidEmail(emailVal)) {
        if (editEmail) showFieldError(editEmail, 'Please enter a valid email address.');
        e.preventDefault();
      } else if (editEmail) {
        clearFieldError(editEmail);
      }
    });
  }
</script>

<?php render_footer();
