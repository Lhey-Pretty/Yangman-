<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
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
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $orderId = (int)($_POST['order_id'] ?? 0);

  if (!verify_csrf()) {
    $msg = 'Invalid request token.';
  } elseif ($fixedBranchId <= 0) {
    $msg = 'Cashier account has no assigned branch. Please contact admin.';
  }

  if (empty($msg) && $fixedBranchId > 0 && $orderId > 0 && in_array($action, ['cancel_hold', 'release_hold'], true)) {
        $scopeWhere = 'id=? AND sales_source="pos" AND status="pending"';
        if ($fixedBranchId > 0) {
            $scopeWhere .= ' AND branch_id=' . $fixedBranchId;
        }

        if ($action === 'cancel_hold') {
            $stmt = $conn->prepare('UPDATE orders SET status="cancelled" WHERE ' . $scopeWhere);
            $stmt->bind_param('i', $orderId);
            if ($stmt->execute()) {
                $msg = 'Held transaction cancelled.';
                write_audit_log($conn, 'CANCEL_HELD_ORDER', 'orders', $orderId, []);
            }
        }

        if ($action === 'release_hold') {
          try {
            $conn->begin_transaction();

            $itemsStmt = $conn->prepare(
              'SELECT oi.product_id, oi.quantity, COALESCE(NULLIF(p.name,""), p.product_name) product_name
               FROM order_items oi
               JOIN products p ON p.id = oi.product_id
               WHERE oi.order_id = ?'
            );
            $itemsStmt->bind_param('i', $orderId);
            $itemsStmt->execute();
            $itemsRes = $itemsStmt->get_result();

            $orderItems = [];
            while ($row = $itemsRes->fetch_assoc()) {
              $orderItems[] = $row;
            }

            if (empty($orderItems)) {
              throw new RuntimeException('Held order has no items to release.');
            }

            foreach ($orderItems as $item) {
              $pid = (int)$item['product_id'];
              $qty = (int)$item['quantity'];
              $deducted = deduct_inventory_safely($conn, $fixedBranchId, $pid, $qty);
              if (!$deducted) {
                throw new RuntimeException('Insufficient stock for ' . $item['product_name'] . '.');
              }

              write_stock_movement(
                $conn,
                $fixedBranchId,
                $pid,
                'sale',
                $qty,
                'order',
                $orderId,
                'Released held POS transaction',
                (int)($user['id'] ?? 0) ?: null
              );
            }

            $stmt = $conn->prepare('UPDATE orders SET status="completed", payment_status="paid", payment_method=COALESCE(payment_method, "cash") WHERE ' . $scopeWhere);
            $stmt->bind_param('i', $orderId);
            $stmt->execute();

            if ($stmt->affected_rows <= 0) {
              throw new RuntimeException('Hold release scope mismatch or order already updated.');
            }

            $conn->commit();
            $msg = 'Held transaction completed with stock deduction.';
            write_audit_log($conn, 'RELEASE_HELD_ORDER', 'orders', $orderId, []);
          } catch (Throwable $ex) {
            $conn->rollback();
            $msg = 'Release failed: ' . $ex->getMessage();
          }
        }
    }
}

$q = trim($_GET['q'] ?? '');

$whereParts = ['o.sales_source="pos"', 'o.status="pending"'];
$whereParams = [];
$whereTypes  = '';

if ($fixedBranchId > 0) {
    $whereParts[] = 'o.branch_id = ?';
    $whereParams[] = $fixedBranchId;
    $whereTypes .= 'i';
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $whereParts[] = '(o.order_no LIKE ? OR COALESCE(NULLIF(o.customer_name,""), u.full_name) LIKE ?)';
    array_push($whereParams, $like, $like);
    $whereTypes .= 'ss';
}
$whereSql = implode(' AND ', $whereParts);

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;

$countStmt = $conn->prepare('SELECT COUNT(*) c FROM orders o LEFT JOIN users u ON u.id = o.client_user_id WHERE ' . $whereSql);
if ($whereParams) { $countStmt->bind_param($whereTypes, ...$whereParams); }
$countStmt->execute();
$totalHolds = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalHolds / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$holdsParams = array_merge($whereParams, [$perPage, $offset]);
$holdsTypes  = $whereTypes . 'ii';
$holdsStmt = $conn->prepare(
    'SELECT o.id, o.order_no, o.total_amount, o.payment_method, o.payment_status, o.created_at,
        COALESCE(NULLIF(o.customer_name, ""), u.full_name, "Walk-in Customer") client_name
     FROM orders o
     LEFT JOIN users u ON u.id = o.client_user_id
     WHERE ' . $whereSql . '
     ORDER BY o.id DESC
     LIMIT ? OFFSET ?'
);
$holdsStmt->bind_param($holdsTypes, ...$holdsParams);
$holdsStmt->execute();
$holds = $holdsStmt->get_result();

render_header('Cashier Hold Items');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Hold Items</h2>
  <p class="mt-1 text-sm text-slate-900">Pending POS transactions saved for later checkout.</p>
  <?php if ($msg): ?><div data-alert class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div><?php endif; ?>

  <form method="get" class="mt-4 flex flex-wrap items-center gap-3">
    <input class="min-w-56 rounded-lg border border-slate-300 px-3 py-2 text-sm" type="search" name="q" value="<?= e($q) ?>" placeholder="Search order no. or customer...">
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" type="submit">Search</button>
    <?php if ($q !== ''): ?>
      <a href="?" class="text-sm text-slate-500 hover:underline">Clear</a>
    <?php endif; ?>
  </form>
</section>

<section class="mt-5 rounded-2xl border border-slate-200 bg-white shadow-sm">
  <?php if ($holds->num_rows === 0): ?>
    <div class="px-6 py-14 text-center">
      <p class="text-lg font-semibold text-slate-800">No Hold Items</p>
      <p class="mt-1 text-sm text-slate-900">Use Buy Item then click Hold to store pending transactions.</p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-100 text-slate-900">
          <tr>
            <th class="px-4 py-3 text-left font-semibold">Order No</th>
            <th class="px-4 py-3 text-left font-semibold">Customer</th>
            <th class="px-4 py-3 text-left font-semibold">Payment</th>
            <th class="px-4 py-3 text-right font-semibold">Amount</th>
            <th class="px-4 py-3 text-left font-semibold">Held At</th>
            <th class="px-4 py-3 text-left font-semibold">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white text-slate-900">
          <?php while ($h = $holds->fetch_assoc()): ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3 font-semibold"><?= e($h['order_no']) ?></td>
              <td class="px-4 py-3"><?= e($h['client_name']) ?></td>
              <td class="px-4 py-3"><?= e(($h['payment_method'] ?? '-') . ' / ' . $h['payment_status']) ?></td>
              <td class="px-4 py-3 text-right font-semibold">₱<?= number_format((float)$h['total_amount'], 2) ?></td>
              <td class="px-4 py-3"><?= e($h['created_at']) ?></td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-2">
                  <form method="post">
                    <input type="hidden" name="action" value="release_hold">
                    <input type="hidden" name="order_id" value="<?= (int)$h['id'] ?>">
                    <?= csrf_field() ?>
                    <button class="rounded-lg bg-emerald-600 px-3 py-1 text-xs font-semibold text-white hover:bg-emerald-700" type="submit">Complete</button>
                  </form>
                  <form method="post" onsubmit="return confirm('Cancel this held transaction?');">
                    <input type="hidden" name="action" value="cancel_hold">
                    <input type="hidden" name="order_id" value="<?= (int)$h['id'] ?>">
                    <?= csrf_field() ?>
                    <button class="rounded-lg bg-rose-600 px-3 py-1 text-xs font-semibold text-white hover:bg-rose-700" type="submit">Cancel</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-5 py-3 text-sm text-slate-900">
      <span><?= number_format($totalHolds) ?> holds · page <?= $page ?> of <?= $totalPages ?></span>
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
  <?php endif; ?>
</section>
<?php render_footer();
