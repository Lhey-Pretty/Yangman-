<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
$isSuperAdmin = has_role(['super_admin']);
$isAdmin = has_role(['admin']);
$isCashier = has_role(['cashier']);
require_role(['super_admin', 'admin', 'staff', 'cashier']);

// Validate branch access
$requestedBranchId = (int)($_GET['branch_id'] ?? $_POST['branch_id'] ?? 0);
if ($requestedBranchId > 0) {
    require_branch($requestedBranchId);
}
$user = current_user();
$fixedBranchId = (int)($user['branch_id'] ?? 0);
$pageTitle = $isCashier ? 'Sales History' : (($isSuperAdmin || $isAdmin || has_role(['staff'])) ? 'Orders' : 'Sales View');
$canCreateOrder = false; // Disabled as per user request (orders are created via Canvasing or POS)

function bind_stmt_params(mysqli_stmt $stmt, string $types, array &$params): void {
  if ($types === '') {
    return;
  }

  $bindArgs = [$types];
  foreach ($params as $index => &$param) {
    $bindArgs[] = &$param;
  }
  call_user_func_array([$stmt, 'bind_param'], $bindArgs);
}

function normalize_order_status(string $status): string {
  $normalized = strtolower(trim($status));
  if ($normalized === 'confirmed') {
    return 'approved';
  }
  if ($normalized === 'in_production') {
    return 'processing';
  }
  return $normalized;
}

function order_status_label(string $status): string {
  $status = normalize_order_status($status);
  $labels = [
    'pending' => 'Pending',
    'approved' => 'Confirmed',
    'processing' => 'In Production',
    'ready_for_pickup' => 'Ready for Pickup',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
  ];
  return $labels[$status] ?? ucwords(str_replace('_', ' ', $status));
}

function order_status_badge_class(string $status): string {
  $status = normalize_order_status($status);
  $classes = [
    'pending' => 'bg-amber-100 text-amber-800',
    'approved' => 'bg-blue-100 text-blue-800',
    'processing' => 'bg-indigo-100 text-indigo-800',
    'ready_for_pickup' => 'bg-teal-100 text-teal-800',
    'completed' => 'bg-emerald-100 text-emerald-800',
    'cancelled' => 'bg-rose-100 text-rose-800',
  ];
  return $classes[$status] ?? 'bg-slate-100 text-slate-700';
}

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? 'create_order';

  if ($action === 'create_order') {
    if (!$canCreateOrder) {
      $msg = 'Create Order is disabled for super admin.';
    } else {
    $client = (int)$_POST['client_user_id'];
    $branch = $fixedBranchId > 0 ? $fixedBranchId : (int)$_POST['branch_id'];
    $type = $_POST['order_type'];
    $status = normalize_order_status((string)($_POST['status'] ?? 'pending'));
    $payMethod = $_POST['payment_method'] ?: null;
    $payStatus = $_POST['payment_status'];
    $salesSource = $_POST['sales_source'] ?? 'online';
    $orderNo = 'ORD-' . date('YmdHis') . '-' . random_int(100, 999);

    $stmt = $conn->prepare('INSERT INTO orders (order_no, client_user_id, branch_id, sales_source, order_type, status, subtotal, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $subtotal = 0;
    $totalAmount = 0;
    $stmt->bind_param('siisssdss', $orderNo, $client, $branch, $salesSource, $type, $status, $subtotal, $totalAmount, $payMethod, $payStatus);
    if ($stmt->execute()) {
      $orderId = $stmt->insert_id;
      $stmt->close();
      $msg = 'Order created: ' . $orderNo . '. You can now add sizes/quantities to this order.';
      write_audit_log($conn, 'CREATE_ORDER', 'orders', $orderId, [
        'order_no' => $orderNo,
        'branch_id' => $branch,
        'sales_source' => $salesSource,
        'order_type' => $type,
        'status' => $status,
      ]);
    } else {
      $msg = 'Error: ' . $conn->error;
    }
    }
  }

  if ($action === 'update_order') {
    $orderId = (int)($_POST['order_id'] ?? 0);
    $status = normalize_order_status((string)($_POST['status'] ?? 'pending'));
    $payMethod = $_POST['payment_method'] ?: null;
    $payStatus = $_POST['payment_status'] ?? 'unpaid';
    $hasNewTotal = isset($_POST['total_amount']) && $_POST['total_amount'] !== '';
    $newTotal = $hasNewTotal ? (float)($_POST['total_amount']) : null;

    $allowedStatus = ['pending', 'approved', 'processing', 'ready_for_pickup', 'completed', 'cancelled'];
    $allowedPaymentMethod = [null, 'cash', 'gcash'];
    $allowedPaymentStatus = ['unpaid', 'partial', 'paid', 'refunded'];

    if ($orderId <= 0 || !in_array($status, $allowedStatus, true) || !in_array($payMethod, $allowedPaymentMethod, true) || !in_array($payStatus, $allowedPaymentStatus, true)) {
      $msg = 'Invalid order update payload.';
    } else {
      // Fetch current amount_paid to validate payment_status consistency.
      // Prevent staff from manually marking 'paid' when amount_paid < total_amount.
      $chkStmt = $isSuperAdmin || $isAdmin
        ? $conn->prepare('SELECT amount_paid, total_amount FROM orders WHERE id=?')
        : $conn->prepare('SELECT amount_paid, total_amount FROM orders WHERE id=? AND branch_id=?');
      if ($isSuperAdmin || $isAdmin) {
        $chkStmt->bind_param('i', $orderId);
      } else {
        $chkStmt->bind_param('ii', $orderId, $fixedBranchId);
      }
      $chkStmt->execute();
      $chkRow = $chkStmt->get_result()->fetch_assoc();
      $chkStmt->close();

      if ($chkRow) {
        $curAmountPaid = (float)$chkRow['amount_paid'];
        $curTotal      = $hasNewTotal ? $newTotal : (float)$chkRow['total_amount'];
        // Auto-correct payment_status: cannot be 'paid' if amount_paid < total_amount
        if ($payStatus === 'paid' && $curTotal > 0 && $curAmountPaid < $curTotal) {
          $payStatus = $curAmountPaid > 0 ? 'partial' : 'unpaid';
        }
        // Cannot be 'unpaid' if there's already an amount_paid
        if ($payStatus === 'unpaid' && $curAmountPaid > 0) {
          $payStatus = $curAmountPaid >= $curTotal ? 'paid' : 'partial';
        }
      }

      if ($isSuperAdmin || $isAdmin) {
        if ($hasNewTotal) {
          $updateStmt = $conn->prepare('UPDATE orders SET status=?, payment_method=?, payment_status=?, total_amount=?, balance=GREATEST(0, ? - amount_paid) WHERE id=?');
          $updateStmt->bind_param('sssddi', $status, $payMethod, $payStatus, $newTotal, $newTotal, $orderId);
        } else {
          $updateStmt = $conn->prepare('UPDATE orders SET status=?, payment_method=?, payment_status=? WHERE id=?');
          $updateStmt->bind_param('sssi', $status, $payMethod, $payStatus, $orderId);
        }
      } else {
        if ($hasNewTotal) {
          $updateStmt = $conn->prepare('UPDATE orders SET status=?, payment_method=?, payment_status=?, total_amount=?, balance=GREATEST(0, ? - amount_paid) WHERE id=? AND branch_id=?');
          $updateStmt->bind_param('sssddii', $status, $payMethod, $payStatus, $newTotal, $newTotal, $orderId, $fixedBranchId);
        } else {
          $updateStmt = $conn->prepare('UPDATE orders SET status=?, payment_method=?, payment_status=? WHERE id=? AND branch_id=?');
          $updateStmt->bind_param('sssii', $status, $payMethod, $payStatus, $orderId, $fixedBranchId);
        }
      }
      if ($updateStmt->execute()) {
        if ($updateStmt->affected_rows >= 0) {
          $msg = 'Order updated successfully.';
          write_audit_log($conn, 'UPDATE_ORDER_STATUS', 'orders', $orderId, [
            'status' => $status,
            'payment_method' => $payMethod,
            'payment_status' => $payStatus,
            'branch_id' => $fixedBranchId,
          ]);
        }
      } else {
        $msg = 'Error updating order: ' . $conn->error;
      }
    }
  }

  if ($action === 'add_payment') {
    $orderId = (int)($_POST['order_id'] ?? 0);
    $payAmt = (float)($_POST['payment_amount'] ?? 0);
    if ($orderId > 0 && $payAmt > 0) {
      if ($isSuperAdmin || $isAdmin) {
        $getOrd = $conn->prepare('SELECT amount_paid, balance FROM orders WHERE id=?');
        $getOrd->bind_param('i', $orderId);
      } else {
        $getOrd = $conn->prepare('SELECT amount_paid, balance FROM orders WHERE id=? AND branch_id=?');
        $getOrd->bind_param('ii', $orderId, $fixedBranchId);
      }
      $getOrd->execute();
      $ord = $getOrd->get_result()->fetch_assoc();
      if ($ord) {
        $newAmountPaid = $ord['amount_paid'] + $payAmt;
        $newBalance = max(0, $ord['balance'] - $payAmt);
        $newPayStatus = $newBalance > 0 ? 'partial' : 'paid';

        $upd = $conn->prepare('UPDATE orders SET amount_paid=?, balance=?, payment_status=? WHERE id=?');
        $upd->bind_param('ddsi', $newAmountPaid, $newBalance, $newPayStatus, $orderId);
        if ($upd->execute()) {
          $msg = 'Payment added successfully. New Balance: ₱' . number_format($newBalance, 2);
          write_audit_log($conn, 'ADD_PAYMENT', 'orders', $orderId, [
            'payment_added' => $payAmt,
            'new_amount_paid' => $newAmountPaid,
            'new_balance' => $newBalance
          ]);
        } else {
          $msg = 'Error adding payment: ' . $conn->error;
        }
      } else {
        $msg = 'Order not found or access denied.';
      }
    }
  }
}

$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;
$offset = ($page - 1) * $perPage;
$scopeBranchId = $isSuperAdmin ? $requestedBranchId : $fixedBranchId;
$canManageOrders = has_role(['super_admin', 'admin', 'staff', 'cashier']);

$clients = $conn->query("SELECT id, full_name FROM users WHERE role='client' ORDER BY full_name");
$branches = $fixedBranchId > 0
  ? $conn->query('SELECT id, name FROM branches WHERE id=' . $fixedBranchId . ' AND deleted_at IS NULL ORDER BY name')
  : $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');

$where = [];
$params = [];
$types = '';

if (!$isSuperAdmin && $scopeBranchId > 0) {
  $where[] = 'o.branch_id = ?';
  $params[] = $scopeBranchId;
  $types .= 'i';
}

$where[] = 'NOT (o.status="pending" AND o.payment_status="unpaid" AND o.sales_source="pos")';

if ($search !== '') {
  $like = '%' . $search . '%';
  $where[] = '(o.order_no LIKE ? OR u.full_name LIKE ? OR b.name LIKE ? OR o.sales_source LIKE ? OR o.order_type LIKE ? OR o.status LIKE ? OR o.payment_method LIKE ? OR o.payment_status LIKE ?)';
  array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
  $types .= 'ssssssss';
}

$whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $conn->prepare(
  'SELECT COUNT(*) c
   FROM orders o
   LEFT JOIN users u ON u.id=o.client_user_id
   JOIN branches b ON b.id=o.branch_id' . $whereSql
);
bind_stmt_params($countStmt, $types, $params);
$countStmt->execute();
$totalRows = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$rowsStmt = $conn->prepare(
  'SELECT o.*,
     COALESCE(NULLIF(TRIM(u.full_name),""), NULLIF(NULLIF(TRIM(o.customer_name),""), "0"), "Walk-in") client_name,
     b.name branch_name,
     pn.product_names
   FROM orders o
   LEFT JOIN users u ON u.id = o.client_user_id
   JOIN branches b ON b.id = o.branch_id
   LEFT JOIN (
     SELECT oi.order_id,
            GROUP_CONCAT(DISTINCT COALESCE(NULLIF(p.name,""), p.product_name, "Unknown")
                         ORDER BY p.name SEPARATOR ", ") AS product_names
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     GROUP BY oi.order_id
   ) pn ON pn.order_id = o.id' . $whereSql . '
   ORDER BY o.id DESC
   LIMIT ? OFFSET ?'
);
$pagedParams = $params;
$pagedTypes = $types . 'ii';
$pagedParams[] = $perPage;
$pagedParams[] = $offset;
bind_stmt_params($rowsStmt, $pagedTypes, $pagedParams);
$rowsStmt->execute();
$rowsResult = $rowsStmt->get_result();

// Collect rows and fetch items in bulk (no N+1)
$rowsList = [];
while ($r = $rowsResult->fetch_assoc()) {
    $rowsList[] = $r;
}
$rowOrderIds = array_column($rowsList, 'id');

// Fetch all order items for this page in one query
$staffOrderItems = [];
if (!empty($rowOrderIds)) {
    $placeholders = implode(',', array_fill(0, count($rowOrderIds), '?'));
    $bulkTypes    = str_repeat('i', count($rowOrderIds));
    $bulkStmt = $conn->prepare(
        "SELECT oi.order_id,
                COALESCE(NULLIF(p.name,''), p.product_name, 'Unknown') AS product_name,
                COALESCE(NULLIF(oi.selected_size,''), v.size, '—')      AS size,
                COALESCE(NULLIF(v.color,''), '—')                       AS color,
                oi.quantity,
                oi.unit_price,
                oi.line_total
         FROM order_items oi
         LEFT JOIN products p         ON p.id = oi.product_id
         LEFT JOIN product_variants v ON v.id = oi.variant_id
         WHERE oi.order_id IN ({$placeholders})
         ORDER BY oi.order_id ASC, oi.id ASC"
    );
    $bulkStmt->bind_param($bulkTypes, ...$rowOrderIds);
    $bulkStmt->execute();
    $bulkRes = $bulkStmt->get_result();
    while ($bRow = $bulkRes->fetch_assoc()) {
        $staffOrderItems[(int)$bRow['order_id']][] = $bRow;
    }
    $bulkStmt->close();
}

render_header($pageTitle);
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900"><?= e($pageTitle) ?></h2>
  <p class="mt-1 text-sm text-slate-500"><?= $isCashier ? 'Review order history and process payment-related updates.' : ($canCreateOrder ? 'Create orders and monitor branch sales/payment status.' : 'Review orders and monitor branch sales/payment status.') ?></p>
  <?php if ($msg): ?><div data-alert class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div><?php endif; ?>

  <form method="get" class="mt-4 flex flex-wrap items-center gap-3">
    <?php if ($isSuperAdmin): ?>
      <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="branch_id">
        <option value="">All branches</option>
        <?php
        $branchFilterRows = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
        while ($branchOption = $branchFilterRows->fetch_assoc()):
        ?>
          <option value="<?= (int)$branchOption['id'] ?>" <?= $requestedBranchId === (int)$branchOption['id'] ? 'selected' : '' ?>><?= e($branchOption['name']) ?></option>
        <?php endwhile; ?>
      </select>
    <?php endif; ?>
    <input class="min-w-64 rounded-lg border border-slate-300 px-3 py-2 text-sm" type="search" name="q" value="<?= e($search) ?>" placeholder="Search order, customer, branch, status">
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" type="submit">Search</button>
  </form>

  <div class="mt-4 text-sm text-slate-500">
    Showing <?= $totalRows > 0 ? (($offset + 1) . '-' . min($offset + $perPage, $totalRows)) : '0' ?> of <?= number_format($totalRows) ?> order(s)
  </div>

  <?php if ($canCreateOrder): ?>
    <div class="mt-4">
      <button type="button" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" onclick="openCreateOrderModal()">Create Order</button>
    </div>
  <?php endif; ?>
</section>

<?php if ($canCreateOrder): ?>
<!-- Create Order Modal -->
<div id="createOrderModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 px-4" onclick="if(event.target===this)closeCreateOrderModal()">
  <div class="w-full max-w-2xl rounded-2xl bg-white shadow-2xl" onclick="event.stopPropagation()">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
      <h3 class="text-base font-semibold text-slate-900">Create Order</h3>
      <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-700" onclick="closeCreateOrderModal()">&times;</button>
    </div>
    <form method="post" class="space-y-3 px-5 py-4">
      <input type="hidden" name="action" value="create_order">
      <div class="grid gap-3 sm:grid-cols-2">
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="client_user_id" required>
          <option value="">Client</option>
          <?php mysqli_data_seek($clients, 0); while($c=$clients->fetch_assoc()): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?></option><?php endwhile; ?>
        </select>
        <?php if ($fixedBranchId > 0): ?>
          <?php mysqli_data_seek($branches, 0); $branchRow = $branches->fetch_assoc(); ?>
          <input type="hidden" name="branch_id" value="<?= (int)$branchRow['id'] ?>">
          <div class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm text-slate-700">
            Branch: <span class="font-semibold"><?= e($branchRow['name']) ?></span>
          </div>
        <?php else: ?>
          <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="branch_id" required>
            <option value="">Branch</option>
            <?php mysqli_data_seek($branches, 0); while($b=$branches->fetch_assoc()): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option><?php endwhile; ?>
          </select>
        <?php endif; ?>
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="order_type">
          <option value="regular">regular</option>
          <option value="customized">customized</option>
        </select>
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="sales_source">
          <option value="online">online</option>
          <option value="canvasing">Custom Order</option>
          <option value="pos">pos</option>
        </select>
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="status">
          <option value="pending">Pending</option>
          <option value="approved">Confirmed</option>
          <option value="processing">In Production</option>
          <option value="ready_for_pickup">Ready for Pickup</option>
          <option value="completed">Completed</option>
          <option value="cancelled">Cancelled</option>
        </select>
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="payment_method">
          <option value="">(none)</option>
          <option value="cash">cash</option>
          <option value="gcash">gcash</option>
        </select>
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="payment_status">
          <option value="unpaid">unpaid</option>
          <option value="partial">partial</option>
          <option value="paid">paid</option>
          <option value="refunded">refunded</option>
        </select>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50" onclick="closeCreateOrderModal()">Cancel</button>
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" type="submit">Create Order</button>
      </div>
    </form>
  </div>
</div>
<script>
function openCreateOrderModal() {
  const m = document.getElementById('createOrderModal');
  if (!m) return;
  m.classList.remove('hidden');
  m.classList.add('flex');
}
function closeCreateOrderModal() {
  const m = document.getElementById('createOrderModal');
  if (!m) return;
  m.classList.add('hidden');
  m.classList.remove('flex');
}
document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeCreateOrderModal(); });
</script>
<?php endif; ?>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
      <tr>
        <th class="px-4 py-3 text-left font-semibold">Order No</th>
        <th class="px-4 py-3 text-left font-semibold">Products</th>
        <th class="px-4 py-3 text-left font-semibold">Client</th>
        <th class="px-4 py-3 text-left font-semibold">Branch</th>
        <th class="px-4 py-3 text-left font-semibold">Type</th>
        <th class="px-4 py-3 text-left font-semibold">Status</th>
        <th class="px-4 py-3 text-left font-semibold">Total</th>
        <th class="px-4 py-3 text-left font-semibold">Balance</th>
        <th class="px-4 py-3 text-left font-semibold">Payment</th>
        <th class="px-4 py-3 text-left font-semibold">GCash Proof</th>
        <th class="px-4 py-3 text-left font-semibold">Process</th>
      </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
      <?php foreach ($rowsList as $r): ?>
        <tr class="hover:bg-slate-50">
          <td class="px-4 py-3">
            <div class="font-medium text-slate-900"><?= e($r['order_no']) ?></div>
          </td>
          <td class="px-4 py-3">
            <?php if (!empty($r['product_names'])): ?>
              <div class="max-w-[180px]">
                <?php foreach (explode(', ', $r['product_names']) as $pName): ?>
                  <span class="mb-1 inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-800"><?= e(trim($pName)) ?></span>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <span class="text-xs text-slate-400 italic">No items</span>
            <?php endif; ?>
          </td>
          <td class="px-4 py-3"><?= e($r['client_name']) ?></td>
          <td class="px-4 py-3"><?= e($r['branch_name']) ?></td>
          <td class="px-4 py-3 capitalize"><?= e($r['order_type']) ?></td>
          <td class="px-4 py-3">
            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= e(order_status_badge_class((string)$r['status'])) ?>">
              <?= e(order_status_label((string)$r['status'])) ?>
            </span>
          </td>
          <td class="px-4 py-3 font-medium">₱<?= number_format((float)$r['total_amount'],2) ?></td>
          <td class="px-4 py-3 font-medium text-rose-600">₱<?= number_format((float)($r['balance'] ?? 0),2) ?></td>
          <td class="px-4 py-3">
            <div class="text-xs font-semibold"><?= e(ucfirst($r['payment_status'])) ?></div>
            <div class="text-[10px] text-slate-500">Paid: ₱<?= number_format((float)($r['amount_paid'] ?? 0), 2) ?></div>
            <div class="text-[10px] text-slate-500"><?= e($r['payment_method'] ?: 'none') ?></div>
          </td>
          <td class="px-4 py-3">
            <?php if ($r['payment_method'] === 'gcash'): ?>
              <?php if (!empty($r['gcash_proof_path'])): ?>
                <a href="<?= e($r['gcash_proof_path']) ?>" target="_blank" title="View proof (uploaded <?= e(substr($r['gcash_proof_uploaded_at'] ?? '', 0, 10)) ?>)">
                  <img src="<?= e($r['gcash_proof_path']) ?>" alt="Proof" class="h-14 w-14 rounded-lg border-2 border-emerald-400 object-cover hover:opacity-80 transition shadow">
                </a>
                <p class="text-xs text-emerald-600 mt-1">Uploaded</p>
              <?php else: ?>
                <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700">Awaiting</span>
              <?php endif; ?>
            <?php else: ?>
              <span class="text-xs text-slate-400">—</span>
            <?php endif; ?>
          </td>
          <td class="px-4 py-3 min-w-[220px]">
            <?php if ($canManageOrders): ?>
              <form method="post" class="space-y-2">
                <input type="hidden" name="action" value="update_order">
                <input type="hidden" name="order_id" value="<?= (int)$r['id'] ?>">
                <?php if ($r['order_type'] === 'customized'): ?>
                  <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-slate-600 whitespace-nowrap">Quote Price:</label>
                    <input type="number" step="0.01" name="total_amount" value="<?= (float)$r['total_amount'] ?>" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900" placeholder="Set price..." required>
                  </div>
                <?php endif; ?>
                <div class="grid grid-cols-3 gap-1.5">
                  <select class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 truncate" name="status">
                    <option value="pending" <?= $r['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="approved" <?= $r['status'] === 'approved' ? 'selected' : '' ?>>Confirmed</option>
                    <option value="processing" <?= $r['status'] === 'processing' ? 'selected' : '' ?>>In Production</option>
                    <option value="ready_for_pickup" <?= $r['status'] === 'ready_for_pickup' ? 'selected' : '' ?>>Ready for Pickup</option>
                    <option value="completed" <?= $r['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="cancelled" <?= $r['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                  </select>
                  <select class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900" name="payment_method">
                    <option value="" <?= empty($r['payment_method']) ? 'selected' : '' ?>>(none)</option>
                    <option value="cash" <?= $r['payment_method'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                    <option value="gcash" <?= $r['payment_method'] === 'gcash' ? 'selected' : '' ?>>GCash</option>
                  </select>
                  <select class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900" name="payment_status">
                    <option value="unpaid" <?= $r['payment_status'] === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                    <option value="partial" <?= $r['payment_status'] === 'partial' ? 'selected' : '' ?>>Partial</option>
                    <option value="paid" <?= $r['payment_status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
                    <option value="refunded" <?= $r['payment_status'] === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                  </select>
                </div>
                <button class="w-full rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-slate-700 transition" type="submit">Save</button>
              </form>
              <?php if ((float)($r['balance'] ?? 0) > 0): ?>
              <form method="post" class="mt-2 flex items-center gap-2">
                <input type="hidden" name="action" value="add_payment">
                <input type="hidden" name="order_id" value="<?= (int)$r['id'] ?>">
                <input type="number" step="0.01" name="payment_amount" placeholder="Add payment..." class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900" required max="<?= (float)$r['balance'] ?>">
                <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 whitespace-nowrap">Pay</button>
              </form>
              <?php endif; ?>
            <?php else: ?>
              <span class="text-xs text-slate-500">View only</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($totalPages > 1): ?>
  <?php
    $baseParams = [];
    if ($search !== '') {
      $baseParams['q'] = $search;
    }
    if ($isSuperAdmin && $requestedBranchId > 0) {
      $baseParams['branch_id'] = $requestedBranchId;
    }
    $buildPageUrl = function (int $targetPage) use ($baseParams): string {
      $params = $baseParams;
      $params['page'] = $targetPage;
      return app_url('staff/orders.php') . '?' . http_build_query($params);
    };
    $startPage = max(1, $page - 2);
    $endPage = min($totalPages, $page + 2);
  ?>
  <section class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
    <div class="text-sm text-slate-600">Page <?= $page ?> of <?= $totalPages ?></div>
    <div class="flex flex-wrap items-center gap-2">
      <a class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm <?= $page <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-slate-50' ?>" href="<?= e($buildPageUrl(max(1, $page - 1))) ?>">Prev</a>
      <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
        <a class="rounded-lg px-3 py-1.5 text-sm <?= $p === $page ? 'bg-slate-900 text-white' : 'border border-slate-300 hover:bg-slate-50' ?>" href="<?= e($buildPageUrl($p)) ?>"><?= $p ?></a>
      <?php endfor; ?>
      <a class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm <?= $page >= $totalPages ? 'pointer-events-none opacity-40' : 'hover:bg-slate-50' ?>" href="<?= e($buildPageUrl(min($totalPages, $page + 1))) ?>">Next</a>
    </div>
  </section>
<?php endif; ?>
<?php render_footer();
