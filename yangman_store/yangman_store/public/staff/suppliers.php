<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin', 'staff']);
// Validate branch access
$requestedBranchId = (int)($_GET['branch_id'] ?? $_POST['branch_id'] ?? 0);
if ($requestedBranchId > 0) {
    require_branch($requestedBranchId);
}

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['supplier_name'] ?? '');
    $person = trim($_POST['contact_person'] ?? '');
    $contactNo = trim($_POST['contact_no'] ?? '');
    $address = trim($_POST['address'] ?? '');

    if ($name === '') {
        $msg = 'Supplier name is required.';
    } else {
        $stmt = $conn->prepare('INSERT INTO suppliers (supplier_name, contact_person, contact_no, address) VALUES (?, ?, ?, ?)');
        if ($stmt) {
            $stmt->bind_param('ssss', $name, $person, $contactNo, $address);
            if ($stmt->execute()) {
                $msg = 'Supplier added successfully.';
                write_audit_log($conn, 'CREATE_SUPPLIER', 'suppliers', (int)$conn->insert_id, [
                    'supplier_name' => $name,
                    'contact_person' => $person,
                    'contact_no' => $contactNo,
                ]);
            } else {
                $msg = 'An error occurred. Please try again.';
                log_error($conn, 'DB_ERROR', $conn->error, __FILE__, __LINE__);
            }
            $stmt->close();
        }
    }
}

// Search and pagination
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$whereParts = ['deleted_at IS NULL'];
$whereParams = [];
$whereTypes  = '';
if ($q !== '') {
    $like = '%' . $q . '%';
    $whereParts[] = '(supplier_name LIKE ? OR contact_person LIKE ? OR contact_no LIKE ?)';
    array_push($whereParams, $like, $like, $like);
    $whereTypes .= 'sss';
}
$whereSql = implode(' AND ', $whereParts);

$countStmt = $conn->prepare('SELECT COUNT(*) c FROM suppliers WHERE ' . $whereSql);
if ($whereParams) {
    $countStmt->bind_param($whereTypes, ...$whereParams);
}
$countStmt->execute();
$totalRows = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$rowsStmt = $conn->prepare(
    'SELECT id, supplier_name, contact_person, contact_no, address, created_at FROM suppliers WHERE ' . $whereSql . ' ORDER BY id DESC LIMIT ? OFFSET ?'
);
$rowsParams = array_merge($whereParams, [$perPage, $offset]);
$rowsTypes  = $whereTypes . 'ii';
$rowsStmt->bind_param($rowsTypes, ...$rowsParams);
$rowsStmt->execute();
$rows = $rowsStmt->get_result();

render_header('Suppliers');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Suppliers</h2>
  <p class="mt-1 text-sm text-slate-500">Add and maintain supplier records used in stock entries.</p>
  <?php if ($msg): ?><div data-alert class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div><?php endif; ?>

  <form method="get" class="mt-4 flex flex-wrap items-center gap-3">
    <input class="min-w-56 rounded-lg border border-slate-300 px-3 py-2 text-sm" type="search" name="q" value="<?= e($q) ?>" placeholder="Search supplier, contact...">
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" type="submit">Search</button>
    <?php if ($q !== ''): ?>
      <a href="?" class="text-sm text-slate-500 hover:underline">Clear</a>
    <?php endif; ?>
  </form>

  <div class="mt-4">
    <button type="button" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" onclick="openAddSupplierModal()">Add Supplier</button>
  </div>
</section>

<!-- Add Supplier Modal -->
<div id="addSupplierModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 px-4" onclick="if(event.target===this)closeAddSupplierModal()">
  <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl" onclick="event.stopPropagation()">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
      <h3 class="text-base font-semibold text-slate-900">Add Supplier</h3>
      <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-700" onclick="closeAddSupplierModal()">&times;</button>
    </div>
    <form method="post" class="space-y-3 px-5 py-4">
      <div class="grid gap-3 sm:grid-cols-2">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="supplier_name" placeholder="Supplier name" required>
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="contact_person" placeholder="Contact person">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="contact_no" placeholder="Contact number">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="address" placeholder="Address">
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50" onclick="closeAddSupplierModal()">Cancel</button>
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" type="submit">Add Supplier</button>
      </div>
    </form>
  </div>
</div>
<script>
function openAddSupplierModal() {
  const m = document.getElementById('addSupplierModal');
  m.classList.remove('hidden');
  m.classList.add('flex');
}
function closeAddSupplierModal() {
  const m = document.getElementById('addSupplierModal');
  m.classList.add('hidden');
  m.classList.remove('flex');
}
document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeAddSupplierModal(); });
</script>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
      <tr>
        <th class="px-4 py-3 text-left font-semibold">Supplier</th>
        <th class="px-4 py-3 text-left font-semibold">Contact Person</th>
        <th class="px-4 py-3 text-left font-semibold">Contact No.</th>
        <th class="px-4 py-3 text-left font-semibold">Address</th>
        <th class="px-4 py-3 text-left font-semibold">Created</th>
      </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
      <?php $rowCount = 0; while($r = $rows->fetch_assoc()): $rowCount++; ?>
        <tr class="hover:bg-slate-50">
          <td class="px-4 py-3 font-medium"><?= e($r['supplier_name']) ?></td>
          <td class="px-4 py-3"><?= e($r['contact_person'] ?? '-') ?></td>
          <td class="px-4 py-3"><?= e($r['contact_no'] ?? '-') ?></td>
          <td class="px-4 py-3"><?= e($r['address'] ?? '-') ?></td>
          <td class="px-4 py-3 text-xs text-slate-500"><?= e($r['created_at']) ?></td>
        </tr>
      <?php endwhile; ?>
      <?php if ($rowCount === 0): ?>
        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">No suppliers found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
    <span><?= number_format($totalRows) ?> suppliers · page <?= $page ?> of <?= $totalPages ?></span>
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
</section>
<?php render_footer();
