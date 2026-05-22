<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';

require_login();
require_role(['admin', 'super_admin']);

$msg = '';
$editBranch = null;
$user = current_user();
$isSuperAdmin = has_role(['super_admin']) || is_super_admin_account($user);
$userBranchId = (int)($user['branch_id'] ?? 0);

// Branch admins can only manage their own branch
if (!$isSuperAdmin) {
  $allowEdit = false;
}

function generate_branch_code(mysqli $conn, string $name): string {
  $words = preg_split('/\s+/', trim(preg_replace('/[^a-zA-Z0-9 ]+/', ' ', $name)));
  $base = '';
  foreach ($words as $word) {
    if ($word === '') continue;
    $base .= strtoupper(substr($word, 0, 1));
    if (strlen($base) >= 3) break;
  }
  $base = $base !== '' ? $base : 'BRN';

  $suffix = 1;
  do {
    $code = sprintf('%s-%03d', $base, $suffix);
    $stmt = $conn->prepare('SELECT id FROM branches WHERE branch_code=? LIMIT 1');
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $exists = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$exists) {
      return $code;
    }
    $suffix++;
  } while ($suffix < 1000);

  return $base . '-' . time();
}

if (isset($_GET['edit']) && ctype_digit((string)$_GET['edit'])) {
    $editId = (int)$_GET['edit'];
  $stmt = $conn->prepare('SELECT id, name FROM branches WHERE id=? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editBranch = $stmt->get_result()->fetch_assoc() ?: null;
    
    // Branch admins can only edit their own branch
    if ($editBranch && !$isSuperAdmin && $editId !== $userBranchId) {
      $editBranch = null;
    }
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_branch') {
        if (!$isSuperAdmin) {
            $msg = 'Branch admins cannot edit branches.';
        } else {
        $branchId = (int)($_POST['branch_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');

        if ($name === '') {
            $msg = 'Branch name is required.';
        } else {
            $stmt = $conn->prepare('SELECT id FROM branches WHERE name=? AND id<>? AND deleted_at IS NULL LIMIT 1');
            $stmt->bind_param('si', $name, $branchId);
            $stmt->execute();
            $duplicate = $stmt->get_result()->fetch_assoc();

            if ($duplicate) {
                $msg = 'Branch name already exists.';
            } elseif ($branchId > 0) {
              $stmt = $conn->prepare('UPDATE branches SET branch_name=?, name=? WHERE id=? AND deleted_at IS NULL');
              $stmt->bind_param('ssi', $name, $name, $branchId);
                if ($stmt->execute()) {
                    $msg = 'Branch updated.';
                    write_audit_log($conn, 'UPDATE_BRANCH', 'branches', $branchId, ['name' => $name]);
                } else {
                    $msg = 'Error: ' . $conn->error;
                }
            } else {
              $branchCode = generate_branch_code($conn, $name);
              $stmt = $conn->prepare('INSERT INTO branches (branch_code, branch_name, name, address, contact_no) VALUES (?, ?, ?, NULL, NULL)');
              $stmt->bind_param('sss', $branchCode, $name, $name);
                if ($stmt->execute()) {
                    $msg = 'Branch added.';
                    write_audit_log($conn, 'CREATE_BRANCH', 'branches', (int)$conn->insert_id, ['name' => $name]);
                } else {
                    $msg = 'Error: ' . $conn->error;
                }
            }
        }
        }
    }

        if ($action === 'delete_branch') {
          if (!$isSuperAdmin) {
            $msg = 'Branch admins cannot delete branches.';
          } else {
          $branchId = (int)($_POST['branch_id'] ?? 0);

          if ($branchId <= 0) {
            $msg = 'Branch is required.';
          } else {
            $countsStmt = $conn->prepare('SELECT
              (SELECT COUNT(*) FROM inventory WHERE branch_id=?) AS inventory_count,
              (SELECT COUNT(*) FROM orders WHERE branch_id=?) AS order_count,
              (SELECT COUNT(*) FROM users WHERE branch_id=?) AS user_count');
            $countsStmt->bind_param('iii', $branchId, $branchId, $branchId);
            $countsStmt->execute();
            $counts = $countsStmt->get_result()->fetch_assoc() ?: ['order_count' => 0, 'user_count' => 0];
            $countsStmt->close();

            $stmt = $conn->prepare('UPDATE branches SET deleted_at = NOW() WHERE id=? AND deleted_at IS NULL LIMIT 1');
            $stmt->bind_param('i', $branchId);
            if ($stmt->execute() && $stmt->affected_rows > 0) {
              $msg = 'Branch deleted.';
              write_audit_log($conn, 'DELETE_BRANCH', 'branches', $branchId, [
                'order_count' => (int)$counts['order_count'],
                'user_count' => (int)$counts['user_count'],
              ]);
            } else {
              $msg = 'Error: ' . $conn->error;
            }
            $stmt->close();
          }
          }
        }

}

// Branch admins can only see their own branch
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$branchFilter = '';
$params = [];
$types = '';
if (!$isSuperAdmin && $userBranchId > 0) {
  $branchFilter = ' AND b.id = ?';
  $params[] = $userBranchId;
  $types .= 'i';
}
if ($q !== '') {
  $branchFilter .= ' AND b.name LIKE ?';
  $params[] = '%' . $q . '%';
  $types .= 's';
}

// Count total
$countSql = 'SELECT COUNT(*) c FROM branches b WHERE b.deleted_at IS NULL' . $branchFilter;
$countStmt = $conn->prepare($countSql);
if ($params) { $countStmt->bind_param($types, ...$params); }
$countStmt->execute();
$totalBranches = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();
$totalPages = max(1, (int)ceil($totalBranches / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$branchesSql = 'SELECT b.id, b.name,
       (SELECT COUNT(*) FROM users u WHERE u.branch_id = b.id) AS user_count,
       (SELECT COUNT(*) FROM orders o WHERE o.branch_id = b.id) AS order_count,
       COALESCE((SELECT SUM(o2.total_amount) FROM orders o2 WHERE o2.branch_id = b.id AND o2.payment_status = "paid"), 0) AS paid_sales
     FROM branches b
     WHERE b.deleted_at IS NULL' . $branchFilter . '
     ORDER BY b.name LIMIT ? OFFSET ?';
$branchesStmt = $conn->prepare($branchesSql);
$branchParams = array_merge($params, [$perPage, $offset]);
$branchTypes  = $types . 'ii';
$branchesStmt->bind_param($branchTypes, ...$branchParams);
$branchesStmt->execute();
$branches = $branchesStmt->get_result();

render_header('Branch Management');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-xl font-bold text-slate-900">Branch Management</h2>
      <p class="mt-1 text-sm text-slate-500">Add and manage branches. User-branch assignment is handled in Accounts.</p>
    </div>
    <?php if ($isSuperAdmin): ?>
    <button type="button" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" onclick="openBranchModal()">
      Add Branch
    </button>
    <?php endif; ?>
  </div>

  <form method="get" class="mt-4 flex flex-wrap items-center gap-2">
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm w-64" type="search" name="q"
           value="<?= e($q) ?>" placeholder="Search branch name…">
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Search</button>
    <?php if ($q !== ''): ?>
      <a href="branches.php" class="text-sm text-slate-500 hover:underline">Clear</a>
    <?php endif; ?>
  </form>
  <p class="mt-2 text-xs text-slate-500"><?= number_format($totalBranches) ?> branch(es) found</p>

  <?php if ($msg): ?><div data-alert class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div><?php endif; ?>

  <?php if ($editBranch): ?>
    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
      Editing mode is active for: <strong><?= e($editBranch['name']) ?></strong>
    </p>
  <?php endif; ?>
</section>

<?php if ($isSuperAdmin): ?>
<div
  id="branchModal"
  class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 px-4"
  onclick="if (event.target === this) closeBranchModal()"
>
  <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl" onclick="event.stopPropagation()">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
      <h3 class="text-base font-semibold text-slate-900"><?= $editBranch ? 'Edit Branch' : 'Add Branch' ?></h3>
      <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-700" onclick="closeBranchModal()">&times;</button>
    </div>
    <form method="post" class="space-y-3 px-5 py-4">
      <input type="hidden" name="action" value="save_branch">
      <input type="hidden" name="branch_id" value="<?= (int)($editBranch['id'] ?? 0) ?>">
      <div>
        <label class="mb-1 block text-sm font-medium text-slate-700">Branch name</label>
        <input
          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
          name="name"
          required
          value="<?= e($editBranch['name'] ?? '') ?>"
          placeholder="e.g. Calapan Branch"
          autofocus
        >
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <?php if ($editBranch): ?>
          <a class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50" href="branches.php">Cancel Edit</a>
        <?php else: ?>
          <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50" onclick="closeBranchModal()">Cancel</button>
        <?php endif; ?>
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit"><?= $editBranch ? 'Update Branch' : 'Save Branch' ?></button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
function openBranchModal() {
  const modal = document.getElementById('branchModal');
  if (!modal) return;
  modal.classList.remove('hidden');
  modal.classList.add('flex');
}

function closeBranchModal() {
  const modal = document.getElementById('branchModal');
  if (!modal) return;
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}

document.addEventListener('keydown', function (event) {
  if (event.key === 'Escape') {
    closeBranchModal();
  }
});

<?php if ($editBranch): ?>
openBranchModal();
<?php endif; ?>
</script>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-4 py-3 text-left font-semibold">Branch</th>
          <th class="px-4 py-3 text-left font-semibold">Users</th>
          <th class="px-4 py-3 text-left font-semibold">Orders</th>
          <th class="px-4 py-3 text-left font-semibold">Paid Sales</th>
          <th class="px-4 py-3 text-left font-semibold">Action</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
        <?php while ($b = $branches->fetch_assoc()): ?>
          <tr class="hover:bg-slate-50">
            <td class="px-4 py-3 font-medium text-slate-900"><?= e($b['name']) ?></td>
            <td class="px-4 py-3"><?= (int)$b['user_count'] ?></td>
            <td class="px-4 py-3"><?= (int)$b['order_count'] ?></td>
            <td class="px-4 py-3">₱<?= number_format((float)$b['paid_sales'], 2) ?></td>
            <td class="px-4 py-3">
              <?php if ($isSuperAdmin): ?>
              <div class="flex items-center gap-3">
                <a class="font-semibold text-slate-900 hover:underline" href="branches.php?edit=<?= (int)$b['id'] ?>">Edit</a>
                <form method="post" onsubmit="return confirm('Are you sure you want to delete this?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_branch">
                  <input type="hidden" name="branch_id" value="<?= (int)$b['id'] ?>">
                  <button type="submit" class="font-semibold text-rose-600 hover:underline">Delete</button>
                </form>
              </div>
              <?php else: ?>
              <span class="text-slate-400">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($totalPages > 1): ?>
<div class="mt-4 flex items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-sm">
  <span><?= number_format($totalBranches) ?> branches · page <?= $page ?> of <?= $totalPages ?></span>
  <div class="flex flex-wrap gap-1">
    <?php for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++): ?>
      <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
         class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold
                <?= $p === $page ? 'bg-slate-900 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-100' ?>">
        <?= $p ?>
      </a>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<?php render_footer();