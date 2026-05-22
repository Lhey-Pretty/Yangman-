<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'cashier']);
// Validate branch access
$requestedBranchId = (int)($_GET['branch_id'] ?? $_POST['branch_id'] ?? 0);
if ($requestedBranchId > 0) {
    require_branch($requestedBranchId);
}
$user = current_user();
$fixedBranchId = (int)($user['branch_id'] ?? 0);
$search = trim($_GET['q'] ?? '');
$dateFrom = $_GET['date_from'] ?? date('Y-m-d');
$dateTo = $_GET['date_to'] ?? date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}
if ($dateFrom > $dateTo) {
    $tmp = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo = $tmp;
}

// Build parameterized WHERE clause — no real_escape_string for user data
$rangeStart = $dateFrom . ' 00:00:00';
$rangeEnd   = $dateTo   . ' 23:59:59';

$whereParts = [
    'o.created_at BETWEEN ? AND ?',
];
$params = [$rangeStart, $rangeEnd];
$types  = 'ss';

if ($fixedBranchId > 0) {
    $whereParts[] = 'o.branch_id = ?';
    $params[] = $fixedBranchId;
    $types .= 'i';
}
if ($search !== '') {
    $whereParts[] = '(o.order_no LIKE ? OR c.full_name LIKE ? OR ca.full_name LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
    $types .= 'sss';
}

$whereParts[] = 'NOT (o.status="pending" AND o.payment_status="unpaid" AND o.sales_source="pos")';

$whereSql = implode(' AND ', $whereParts);

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;

$countStmt = $conn->prepare(
    'SELECT COUNT(*) c FROM orders o
     LEFT JOIN users c  ON c.id  = o.client_user_id
     LEFT JOIN users ca ON ca.id = o.processed_by
     WHERE ' . $whereSql
);
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$rowsParams = array_merge($params, [$perPage, $offset]);
$rowsTypes  = $types . 'ii';
$rowsStmt = $conn->prepare(
    'SELECT o.id, o.order_no, o.created_at, o.total_amount, o.status, o.payment_method, o.payment_status,
            c.full_name  client_name,
            ca.full_name cashier_name
     FROM orders o
     LEFT JOIN users c  ON c.id  = o.client_user_id
     LEFT JOIN users ca ON ca.id = o.processed_by
     WHERE ' . $whereSql . '
     ORDER BY o.id DESC
     LIMIT ? OFFSET ?'
);
$rowsStmt->bind_param($rowsTypes, ...$rowsParams);
$rowsStmt->execute();
$rows = $rowsStmt->get_result();

render_header('Cashier Transaction History');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Transaction History</h2>
  <p class="mt-1 text-sm text-slate-500">Detailed transaction log with cashier accountability.</p>

  <form method="get" class="mt-4 grid gap-3 sm:grid-cols-4">
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="date" name="date_from" value="<?= e($dateFrom) ?>">
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="date" name="date_to" value="<?= e($dateTo) ?>">
    <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" name="q" value="<?= e($search) ?>" placeholder="Search order, customer, cashier">
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Filter</button>
  </form>
</section>

<section class="mt-5 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-x-auto">
  <table class="min-w-full divide-y divide-slate-200 text-sm">
    <thead class="bg-slate-100 text-slate-700">
      <tr>
        <th class="px-4 py-3 text-left font-semibold">Transaction ID / Order No.</th>
        <th class="px-4 py-3 text-left font-semibold">Date & Time</th>
        <th class="px-4 py-3 text-left font-semibold">Cashier Name</th>
        <th class="px-4 py-3 text-left font-semibold">Customer</th>
        <th class="px-4 py-3 text-left font-semibold">Payment</th>
        <th class="px-4 py-3 text-right font-semibold">Total</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
      <?php if ($rows->num_rows === 0): ?>
        <tr>
          <td colspan="6" class="px-4 py-10 text-center text-slate-500">No transactions found for selected filters.</td>
        </tr>
      <?php else: ?>
        <?php while ($r = $rows->fetch_assoc()): ?>
          <tr class="hover:bg-slate-50">
            <td class="px-4 py-3 font-semibold"><?= e($r['order_no']) ?></td>
            <td class="px-4 py-3"><?= e($r['created_at']) ?></td>
            <td class="px-4 py-3"><?= e($r['cashier_name'] ?? 'N/A') ?></td>
            <td class="px-4 py-3"><?= e($r['client_name'] ?? 'Walk-in') ?></td>
            <td class="px-4 py-3"><?= e(($r['payment_method'] ?? '-') . ' / ' . $r['payment_status']) ?></td>
            <td class="px-4 py-3 text-right font-semibold">₱<?= number_format((float)$r['total_amount'], 2) ?></td>
          </tr>
        <?php endwhile; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ($totalPages > 1): ?>
  <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-5 py-3 text-sm text-slate-600">
    <span><?= number_format($totalRows) ?> records · page <?= $page ?> of <?= $totalPages ?></span>
    <div class="flex flex-wrap gap-1">
      <?php for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
           class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $page ? 'bg-slate-900 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-100' ?>">
          <?= $p ?>
        </a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
</section>
<?php render_footer();
