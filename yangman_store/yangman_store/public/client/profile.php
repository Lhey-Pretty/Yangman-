<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['client']);

$user = current_user();
$msg = '';
$error = '';

if (!$user || !isset($user['id'])) {
  header('Location: ../auth/logout.php');
  exit;
}

function split_name_parts_profile(string $fullName): array {
  $parts = preg_split('/\s+/', trim($fullName), 2);
  $first = $parts[0] ?? '';
  $last = $parts[1] ?? 'User';
  if ($first === '') {
    $first = 'User';
  }
  return [$first, $last];
}

function ensure_client_record(mysqli $conn, int $userId): void {
  if ($userId <= 0) {
    return;
  }
  $stmt = $conn->prepare('SELECT id FROM clients WHERE user_id=? LIMIT 1');
  if (!$stmt) {
    return;
  }
  $stmt->bind_param('i', $userId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  if (!$row) {
    $insert = $conn->prepare('INSERT INTO clients (user_id) VALUES (?)');
    if ($insert) {
      $insert->bind_param('i', $userId);
      if (!$insert->execute()) {
        error_log("Failed to create client record for user_id=$userId: " . $insert->error);
      }
    }
  }
}

function address_belongs_to_user(mysqli $conn, int $userId, int $addressId): bool {
  if ($addressId <= 0) {
    return false;
  }
  $stmt = $conn->prepare('SELECT id FROM client_addresses WHERE id=? AND user_id=? LIMIT 1');
  if (!$stmt) {
    return false;
  }
  $stmt->bind_param('ii', $addressId, $userId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  return (bool)$row;
}

function set_default_address(mysqli $conn, int $userId, int $addressId): void {
  $clearStmt = $conn->prepare('UPDATE client_addresses SET is_default=0 WHERE user_id=?');
  if ($clearStmt) {
    $clearStmt->bind_param('i', $userId);
    $clearStmt->execute();
  }

  $defaultStmt = $conn->prepare('UPDATE client_addresses SET is_default=1 WHERE id=? AND user_id=?');
  if ($defaultStmt) {
    $defaultStmt->bind_param('ii', $addressId, $userId);
    $defaultStmt->execute();
  }

  $addressRowStmt = $conn->prepare('SELECT address_line FROM client_addresses WHERE id=? AND user_id=? LIMIT 1');
  if ($addressRowStmt) {
    $addressRowStmt->bind_param('ii', $addressId, $userId);
    $addressRowStmt->execute();
    $row = $addressRowStmt->get_result()->fetch_assoc();
    if ($row) {
      $addressLine = $row['address_line'];
      $clientUpdate = $conn->prepare('UPDATE clients SET default_address_id=?, address=? WHERE user_id=?');
      if ($clientUpdate) {
        $clientUpdate->bind_param('isi', $addressId, $addressLine, $userId);
        $clientUpdate->execute();
      }
    }
  }
}

$userId = (int)$user['id'];

$userExistsStmt = $conn->prepare('SELECT id FROM users WHERE id=? AND role="client" LIMIT 1');
if ($userExistsStmt) {
  $userExistsStmt->bind_param('i', $userId);
  $userExistsStmt->execute();
  $existingUser = $userExistsStmt->get_result()->fetch_assoc();
  if (!$existingUser) {
    header('Location: ../auth/logout.php');
    exit;
  }
}

ensure_client_record($conn, $userId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? 'save_profile';

  if ($action === 'save_profile') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $deliveryAddress = trim($_POST['delivery_address'] ?? '');

    if ($fullName === '') {
      $error = 'Full name is required.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $error = 'Please enter a valid email address.';
    } else {
      $emailCheck = $conn->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');
      $emailCheck->bind_param('si', $email, $userId);
      $emailCheck->execute();
      $emailExists = $emailCheck->get_result()->fetch_assoc();

      if ($emailExists) {
        $error = 'Email is already used by another account.';
      }
    }

    if ($error === '') {
      [$firstName, $lastName] = split_name_parts_profile($fullName);
      $hasFirstName = function_exists('column_exists') ? column_exists($conn, 'users', 'first_name') : true;
      $hasLastName = function_exists('column_exists') ? column_exists($conn, 'users', 'last_name') : true;
      $hasPhone = function_exists('column_exists') ? column_exists($conn, 'users', 'phone') : true;

      if ($hasFirstName && $hasLastName && $hasPhone) {
        $updateUserStmt = $conn->prepare('UPDATE users SET full_name=?, first_name=?, last_name=?, email=?, phone=? WHERE id=?');
        $updateUserStmt->bind_param('sssssi', $fullName, $firstName, $lastName, $email, $phone, $userId);
      } elseif ($hasFirstName && $hasLastName) {
        $updateUserStmt = $conn->prepare('UPDATE users SET full_name=?, first_name=?, last_name=?, email=? WHERE id=?');
        $updateUserStmt->bind_param('ssssi', $fullName, $firstName, $lastName, $email, $userId);
      } elseif ($hasPhone) {
        $updateUserStmt = $conn->prepare('UPDATE users SET full_name=?, email=?, phone=? WHERE id=?');
        $updateUserStmt->bind_param('sssi', $fullName, $email, $phone, $userId);
      } else {
        $updateUserStmt = $conn->prepare('UPDATE users SET full_name=?, email=? WHERE id=?');
        $updateUserStmt->bind_param('ssi', $fullName, $email, $userId);
      }
      $updateUserStmt->execute();

      $clientUpdateStmt = $conn->prepare('UPDATE clients SET address=? WHERE user_id=?');
      $clientUpdateStmt->bind_param('si', $deliveryAddress, $userId);
      $clientUpdateStmt->execute();

      if (!empty($_FILES['avatar_file']['name']) && is_uploaded_file($_FILES['avatar_file']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['avatar_file']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
          $fileName = 'avatar_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.' . $ext;
          $target = __DIR__ . '/uploads/' . $fileName;
          if (move_uploaded_file($_FILES['avatar_file']['tmp_name'], $target)) {
            $avatarPath = 'uploads/' . $fileName;
            $avatarStmt = $conn->prepare('UPDATE users SET avatar_url=? WHERE id=?');
            $avatarStmt->bind_param('si', $avatarPath, $userId);
            $avatarStmt->execute();
          } else {
            $error = 'Avatar upload failed.';
          }
        } else {
          $error = 'Invalid avatar file type. Allowed: jpg, jpeg, png, webp.';
        }
      }

      if ($error === '') {
        $_SESSION['user']['name'] = $fullName;
        $_SESSION['user']['email'] = $email;
        $msg = 'Personal info updated.';
        write_audit_log($conn, 'CLIENT_PROFILE_UPDATE', 'users', $userId, [
          'full_name' => $fullName,
          'email' => $email,
          'phone' => $phone,
        ]);
      }
    }
  }

  if ($action === 'change_password') {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($newPassword === '' || strlen($newPassword) < 6) {
      $error = 'New password must be at least 6 characters.';
    } elseif ($newPassword !== $confirmPassword) {
      $error = 'New password and confirmation do not match.';
    } else {
      $pwRowStmt = $conn->prepare('SELECT password_hash FROM users WHERE id=? LIMIT 1');
      $pwRowStmt->bind_param('i', $userId);
      $pwRowStmt->execute();
      $pwRow = $pwRowStmt->get_result()->fetch_assoc();
      $currentHash = hash('sha256', $currentPassword);

      if (!$pwRow || !hash_equals((string)$pwRow['password_hash'], $currentHash)) {
        $error = 'Current password is incorrect.';
      } else {
        $newHash = hash('sha256', $newPassword);
        $pwUpdateStmt = $conn->prepare('UPDATE users SET password_hash=? WHERE id=?');
        $pwUpdateStmt->bind_param('si', $newHash, $userId);
        $pwUpdateStmt->execute();
        $msg = 'Password updated.';
        write_audit_log($conn, 'CLIENT_PASSWORD_CHANGE', 'users', $userId, []);
      }
    }
  }

  if ($action === 'add_address') {
    $label = trim($_POST['address_label'] ?? '');
    $addressLine = trim($_POST['address_line'] ?? '');
    $isDefault = isset($_POST['is_default']) ? 1 : 0;

    if ($addressLine === '') {
      $error = 'Address line is required.';
    } else {
      $insertAddr = $conn->prepare('INSERT INTO client_addresses (user_id, label, address_line, is_default) VALUES (?, ?, ?, 0)');
      $insertAddr->bind_param('iss', $userId, $label, $addressLine);
      $insertAddr->execute();
      $newAddressId = (int)$conn->insert_id;

      if ($isDefault === 1) {
        set_default_address($conn, $userId, $newAddressId);
      }

      $msg = 'Address added.';
      write_audit_log($conn, 'CLIENT_ADDRESS_ADD', 'client_addresses', $newAddressId, [
        'label' => $label,
      ]);
    }
  }

  if ($action === 'delete_address') {
    $addressId = (int)($_POST['address_id'] ?? 0);
    if ($addressId > 0 && address_belongs_to_user($conn, $userId, $addressId)) {
      $delStmt = $conn->prepare('DELETE FROM client_addresses WHERE id=? AND user_id=?');
      $delStmt->bind_param('ii', $addressId, $userId);
      $delStmt->execute();

      $clearClientDefault = $conn->prepare('UPDATE clients SET default_address_id=NULL WHERE user_id=? AND default_address_id=?');
      $clearClientDefault->bind_param('ii', $userId, $addressId);
      $clearClientDefault->execute();

      $msg = 'Address removed.';
      write_audit_log($conn, 'CLIENT_ADDRESS_DELETE', 'client_addresses', $addressId, []);
    }
  }

  if ($action === 'set_default_address') {
    $addressId = (int)($_POST['address_id'] ?? 0);
    if ($addressId > 0 && address_belongs_to_user($conn, $userId, $addressId)) {
      set_default_address($conn, $userId, $addressId);
      $msg = 'Default delivery address updated.';
    }
  }

  if ($action === 'save_preferences') {
    $preferredPayment = trim($_POST['preferred_payment'] ?? '');
    $defaultAddressId = (int)($_POST['default_address_id'] ?? 0);

    if (!in_array($preferredPayment, ['', 'cash', 'gcash'], true)) {
      $preferredPayment = '';
    }

    if ($defaultAddressId > 0 && !address_belongs_to_user($conn, $userId, $defaultAddressId)) {
      $defaultAddressId = 0;
    }

    if ($preferredPayment === '' && $defaultAddressId > 0) {
      $prefStmt = $conn->prepare('UPDATE clients SET preferred_payment=NULL, default_address_id=? WHERE user_id=?');
      $prefStmt->bind_param('ii', $defaultAddressId, $userId);
      $prefStmt->execute();
    } elseif ($preferredPayment === '' && $defaultAddressId <= 0) {
      $prefStmt = $conn->prepare('UPDATE clients SET preferred_payment=NULL, default_address_id=NULL WHERE user_id=?');
      $prefStmt->bind_param('i', $userId);
      $prefStmt->execute();
    } elseif ($defaultAddressId > 0) {
      $prefStmt = $conn->prepare('UPDATE clients SET preferred_payment=?, default_address_id=? WHERE user_id=?');
      $prefStmt->bind_param('sii', $preferredPayment, $defaultAddressId, $userId);
      $prefStmt->execute();
    } else {
      $prefStmt = $conn->prepare('UPDATE clients SET preferred_payment=?, default_address_id=NULL WHERE user_id=?');
      $prefStmt->bind_param('si', $preferredPayment, $userId);
      $prefStmt->execute();
    }

    if ($defaultAddressId > 0) {
      set_default_address($conn, $userId, $defaultAddressId);
    }

    $msg = 'Order preferences saved.';
    write_audit_log($conn, 'CLIENT_PREFERENCES_UPDATE', 'clients', $userId, [
      'preferred_payment' => $preferredPayment,
      'default_address_id' => $defaultAddressId,
    ]);
  }
}

$rowStmt = $conn->prepare('SELECT u.full_name, u.email, u.phone, u.avatar_url, c.address, c.preferred_payment, c.default_address_id FROM users u LEFT JOIN clients c ON c.user_id=u.id WHERE u.id=? LIMIT 1');
$rowStmt->bind_param('i', $userId);
$rowStmt->execute();
$row = $rowStmt->get_result()->fetch_assoc();

$addresses = [];
$addrResult = $conn->query('SELECT id, label, address_line, is_default FROM client_addresses WHERE user_id=' . $userId . ' ORDER BY is_default DESC, id DESC');
if ($addrResult) {
  while ($a = $addrResult->fetch_assoc()) {
    $addresses[] = $a;
  }
}

render_header('My Profile');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Customer Settings</h2>
  <p class="mt-1 text-sm text-slate-500">Manage your personal info, addresses, security, and order preferences.</p>

  <?php if ($error): ?><div data-alert class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700"><?= e($error) ?></div><?php endif; ?>
  <?php if ($msg): ?><div data-alert class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="mt-4 grid gap-3 sm:grid-cols-2">
  <input type="hidden" name="action" value="save_profile">
  <h3 class="sm:col-span-2 text-sm font-semibold text-slate-700">1) Personal Info</h3>
  <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="full_name" placeholder="Full Name" value="<?= e($row['full_name'] ?? '') ?>" required>
  <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="email" name="email" placeholder="Email" value="<?= e($row['email'] ?? '') ?>" required>
  <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="phone" placeholder="Phone Number" value="<?= e($row['phone'] ?? '') ?>">

  <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
    <p class="font-semibold text-slate-700">Current avatar</p>
    <?php if (!empty($row['avatar_url'])): ?>
    <img src="<?= e($row['avatar_url']) ?>" alt="Avatar" class="mt-2 h-14 w-14 rounded-full border border-slate-300 object-cover">
    <?php else: ?>
    <p class="mt-1">No avatar uploaded yet.</p>
    <?php endif; ?>
  </div>

  <h3 class="sm:col-span-2 mt-2 text-sm font-semibold text-slate-700">2) Address</h3>
  <textarea class="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="3" name="delivery_address" placeholder="Primary delivery address"><?= e($row['address'] ?? '') ?></textarea>

  <h3 class="sm:col-span-2 mt-2 text-sm font-semibold text-slate-700">4) Profile Picture (optional)</h3>
  <input class="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm" type="file" name="avatar_file" accept=".jpg,.jpeg,.png,.webp">

  <button class="sm:col-span-2 rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Save Personal Info</button>
  </form>

  <div class="mt-6 grid gap-4 lg:grid-cols-2">
  <section class="rounded-xl border border-slate-200 bg-slate-50 p-4">
    <h3 class="text-sm font-semibold text-slate-700">3) Password / Security</h3>
    <form method="post" class="mt-3 grid gap-2">
    <input type="hidden" name="action" value="change_password">
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="password" name="current_password" placeholder="Current password" required>
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="password" name="new_password" placeholder="New password" required>
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="password" name="confirm_password" placeholder="Confirm new password" required>
    <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Change Password</button>
    </form>
  </section>

  <section class="rounded-xl border border-slate-200 bg-slate-50 p-4">
    <h3 class="text-sm font-semibold text-slate-700">5) Order Preferences</h3>
    <form method="post" class="mt-3 grid gap-2">
    <input type="hidden" name="action" value="save_preferences">
    <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="preferred_payment">
      <option value="">Preferred payment (optional)</option>
      <option value="cash" <?= ($row['preferred_payment'] ?? '') === 'cash' ? 'selected' : '' ?>>Cash</option>
      <option value="gcash" <?= ($row['preferred_payment'] ?? '') === 'gcash' ? 'selected' : '' ?>>GCash</option>
    </select>
    <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="default_address_id">
      <option value="0">Default delivery address (optional)</option>
      <?php foreach ($addresses as $a): ?>
      <option value="<?= (int)$a['id'] ?>" <?= (int)($row['default_address_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>>
        <?= e(($a['label'] ? $a['label'] . ' - ' : '') . $a['address_line']) ?>
      </option>
      <?php endforeach; ?>
    </select>
    <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Save Preferences</button>
    </form>
  </section>
  </div>

  <section class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4">
  <h3 class="text-sm font-semibold text-slate-700">Additional Delivery Addresses (optional)</h3>

  <form method="post" class="mt-3 grid gap-2 sm:grid-cols-4">
    <input type="hidden" name="action" value="add_address">
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="address_label" placeholder="Label (Home, Office)">
    <input class="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm" name="address_line" placeholder="Complete delivery address" required>
    <label class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
    <input type="checkbox" name="is_default"> Set as default
    </label>
    <button class="sm:col-span-4 rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Add Address</button>
  </form>

  <?php if (!$addresses): ?>
    <p class="mt-3 text-sm text-slate-500">No saved additional addresses yet.</p>
  <?php else: ?>
    <div class="mt-3 space-y-2">
    <?php foreach ($addresses as $a): ?>
      <div class="rounded-lg border border-slate-200 bg-white p-3 text-sm">
      <p class="font-semibold text-slate-800"><?= e($a['label'] ?: 'Address') ?> <?= (int)$a['is_default'] === 1 ? '<span class="ml-2 rounded bg-emerald-100 px-2 py-0.5 text-xs text-emerald-700">Default</span>' : '' ?></p>
      <p class="mt-1 text-slate-600"><?= e($a['address_line']) ?></p>
      <div class="mt-2 flex gap-3">
        <?php if ((int)$a['is_default'] !== 1): ?>
        <form method="post">
          <input type="hidden" name="action" value="set_default_address">
          <input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>">
          <button class="text-xs font-semibold text-blue-600 hover:underline" type="submit">Set default</button>
        </form>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('Remove this address?');">
        <input type="hidden" name="action" value="delete_address">
        <input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>">
        <button class="text-xs font-semibold text-rose-600 hover:underline" type="submit">Delete</button>
        </form>
      </div>
      </div>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
  </section>
</section>
<?php render_footer();
