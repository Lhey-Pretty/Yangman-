<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin', 'staff']);

$user = current_user();
$userRole = $user['role'] ?? '';
$canAccessAllBranches = in_array($userRole, ['super_admin', 'admin'], true);

// Allow admin/super_admin to select branch, otherwise use assigned branch
$selectedBranchId = (int)($_GET['branch_id'] ?? 0);
if (!$canAccessAllBranches) {
    $selectedBranchId = (int)($user['branch_id'] ?? 0);
}
$branchId = $selectedBranchId;

// Branch info
$branchName = 'Your Branch';
if ($branchId > 0) {
    $bStmt = $conn->prepare('SELECT name FROM branches WHERE id=? AND deleted_at IS NULL LIMIT 1');
    $bStmt->bind_param('i', $branchId);
    $bStmt->execute();
    $bRow = $bStmt->get_result()->fetch_assoc();
    $branchName = $bRow['name'] ?? $branchName;
    $bStmt->close();
}

// Quick stats for branch
$pendingOrders = 0;
$inProduction = 0;
$readyPickup = 0;
$todaySales = 0.0;

if ($branchId > 0) {
    $pendingOrders = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE branch_id={$branchId} AND status='pending'")->fetch_assoc()['c'];
    $inProduction = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE branch_id={$branchId} AND status='processing'")->fetch_assoc()['c'];
    $readyPickup = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE branch_id={$branchId} AND status='ready_for_pickup'")->fetch_assoc()['c'];
    // Use LEAST(amount_paid, total_amount) logic: count only what was actually collected.
    // If amount_paid >= total_amount (fully paid), count total_amount.
    // If amount_paid < total_amount (partial), count amount_paid only.
    $todaySales = (float)$conn->query("SELECT COALESCE(SUM(IF(amount_paid >= total_amount AND total_amount > 0, total_amount, amount_paid)),0) t FROM orders WHERE branch_id={$branchId} AND DATE(created_at)=CURDATE() AND deleted_at IS NULL AND (payment_status='paid' OR amount_paid > 0) AND status != 'cancelled'")->fetch_assoc()['t'];
}

// Today's detailed trends
$todayOrdersCount = 0;
$todayAvgOrder = 0.0;
$topProductToday = null;
if ($branchId > 0) {
  $todayOrdersCount = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE branch_id={$branchId} AND DATE(created_at)=CURDATE() AND deleted_at IS NULL AND (payment_status='paid' OR amount_paid > 0) AND status != 'cancelled'")->fetch_assoc()['c'];
  $todayAvgOrder = (float)$conn->query("SELECT COALESCE(AVG(IF(payment_status='paid', total_amount, amount_paid)),0) a FROM orders WHERE branch_id={$branchId} AND DATE(created_at)=CURDATE() AND deleted_at IS NULL AND (payment_status='paid' OR amount_paid > 0) AND status != 'cancelled'")->fetch_assoc()['a'];

  $tpStmt = $conn->prepare(
    "SELECT p.product_name, SUM(oi.quantity) AS qty, MAX(o.created_at) AS last_sold
     FROM order_items oi
     JOIN orders o ON oi.order_id = o.id
     JOIN products p ON oi.product_id = p.id
     WHERE o.branch_id = ? AND DATE(o.created_at)=CURDATE() AND o.deleted_at IS NULL AND (o.payment_status='paid' OR o.amount_paid > 0) AND o.status != 'cancelled'
     GROUP BY p.id
     ORDER BY qty DESC LIMIT 1"
  );
  $tpStmt->bind_param('i', $branchId);
  $tpStmt->execute();
  $tpRow = $tpStmt->get_result()->fetch_assoc();
  if ($tpRow) {
    $topProductToday = $tpRow;
  }
  $tpStmt->close();
}

  // Top 3 products today (for cards) - sorted by total revenue
  $topProducts = [];
  if ($branchId > 0) {
    $tp3Stmt = $conn->prepare(
      "SELECT p.id, p.product_name, SUM(oi.quantity) AS qty, SUM(oi.quantity * COALESCE(oi.unit_price, 0)) AS total_sales, MAX(o.created_at) AS last_sold
       FROM order_items oi
       JOIN orders o ON oi.order_id = o.id
       JOIN products p ON oi.product_id = p.id
       WHERE o.branch_id = ? AND DATE(o.created_at)=CURDATE() AND o.deleted_at IS NULL AND (o.payment_status='paid' OR o.amount_paid > 0) AND o.status != 'cancelled'
       GROUP BY p.id
       ORDER BY total_sales DESC LIMIT 3"
    );
    $tp3Stmt->bind_param('i', $branchId);
    $tp3Stmt->execute();
    $tp3Res = $tp3Stmt->get_result();
    while ($r = $tp3Res->fetch_assoc()) {
      $topProducts[] = $r;
    }
    $tp3Stmt->close();
  }

  // Hourly sales for sparkline (0-23)
  $hourlySales = array_fill(0, 24, 0.0);
  if ($branchId > 0) {
    $hStmt = $conn->prepare(
      "SELECT HOUR(created_at) AS h, COALESCE(SUM(IF(amount_paid >= total_amount AND total_amount > 0, total_amount, amount_paid)),0) AS s
       FROM orders
       WHERE branch_id = ? AND DATE(created_at)=CURDATE() AND deleted_at IS NULL AND (payment_status='paid' OR amount_paid > 0) AND status != 'cancelled'
       GROUP BY h"
    );
    $hStmt->bind_param('i', $branchId);
    $hStmt->execute();
    $hRes = $hStmt->get_result();
    while ($hr = $hRes->fetch_assoc()) {
      $hour = (int)$hr['h'];
      $hourlySales[$hour] = (float)$hr['s'];
    }
    $hStmt->close();
  }
  $hourlyJson = json_encode($hourlySales);

// Recent orders pagination
$orderPage = max(1, (int)($_GET['order_page'] ?? 1));
$orderPerPage = 10;
$orderTotalCount = 0;
$orderTotalPages = 1;
$recentOrders = [];

if ($branchId > 0) {
    // Get total count
    $countStmt = $conn->prepare("SELECT COUNT(*) c FROM orders o WHERE o.branch_id = ?");
    $countStmt->bind_param('i', $branchId);
    $countStmt->execute();
    $orderTotalCount = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
    $countStmt->close();
    
    $orderTotalPages = max(1, (int)ceil($orderTotalCount / $orderPerPage));
    if ($orderPage > $orderTotalPages) { $orderPage = $orderTotalPages; }
    $orderOffset = ($orderPage - 1) * $orderPerPage;
    
    $rStmt = $conn->prepare(
        "SELECT o.id, o.order_no, o.status, o.total_amount, o.amount_paid, o.order_type, o.payment_status, o.created_at, COALESCE(u.full_name, NULLIF(NULLIF(o.customer_name, '0'), '')) AS client_name
         FROM orders o
         LEFT JOIN users u ON u.id = o.client_user_id
         WHERE o.branch_id = ? AND NOT (o.status='pending' AND o.payment_status='unpaid' AND o.sales_source='pos')
         ORDER BY o.created_at DESC LIMIT ? OFFSET ?"
    );
    $rStmt->bind_param('iii', $branchId, $orderPerPage, $orderOffset);
    $rStmt->execute();
    $recentOrders = $rStmt->get_result();
    $rStmt->close();
}

// Pending customizations
$pendingCustom = 0;
if ($branchId > 0) {
    $pendingCustom = (int)$conn->query("SELECT COUNT(*) c FROM customization_requests cr JOIN orders o ON o.id = cr.order_id WHERE o.branch_id={$branchId} AND cr.work_status='pending'")->fetch_assoc()['c'];
}

render_header('Staff Panel');
?>

<div class="space-y-6">

  <!-- Header -->
  <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-xl font-bold text-slate-900">Staff Panel</h2>
        <p class="mt-1 text-sm text-slate-500">Branch: <span class="font-semibold text-slate-700"><?= e($branchName) ?></span></p>
      </div>
      <div class="flex gap-2">
        <a href="orders.php" title="Orders" aria-label="Orders" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 transition" style="color: #ffffff !important;">Orders</a>
        <a href="customization.php" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 transition">Custom Orders</a>
      </div>
    </div>
  </section>

  <!-- Quick Stats -->
  <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <p class="text-xs font-semibold uppercase tracking-wider text-amber-600">Pending Orders</p>
      <p class="mt-2 text-3xl font-extrabold text-slate-900"><?= number_format($pendingOrders) ?></p>
      <p class="mt-1 text-xs text-slate-400">Awaiting confirmation</p>
    </article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <p class="text-xs font-semibold uppercase tracking-wider text-blue-600">In Production</p>
      <p class="mt-2 text-3xl font-extrabold text-slate-900"><?= number_format($inProduction) ?></p>
      <p class="mt-1 text-xs text-slate-400">Currently being made</p>
    </article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <p class="text-xs font-semibold uppercase tracking-wider text-emerald-600">Ready for Pickup</p>
      <p class="mt-2 text-3xl font-extrabold text-slate-900"><?= number_format($readyPickup) ?></p>
      <p class="mt-1 text-xs text-slate-400">Awaiting customer</p>
    </article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <p class="text-xs font-semibold uppercase tracking-wider text-orange-600">Today's Sales</p>
      <p class="mt-2 text-3xl font-extrabold text-slate-900">&#8369;<?= number_format($todaySales, 0) ?></p>
      <p class="mt-1 text-xs text-slate-400">Paid revenue today</p>
    </article>
  </div>


  <!-- Recent Orders -->
  <section class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
    <div class="border-b border-slate-200 px-5 py-4 flex items-center justify-between">
      <h3 class="text-base font-bold text-slate-900">Recent Orders</h3>
      <a href="orders.php" class="text-sm font-semibold text-slate-600 hover:text-slate-900 hover:underline">View All</a>
    </div>
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-slate-600">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase">Order #</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase">Client</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase">Status</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase">Amount</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase">Date</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white">
          <?php if ($recentOrders): while ($o = $recentOrders->fetch_assoc()): ?>
            <?php
              $statusColors = [
                'pending' => 'bg-amber-100 text-amber-700',
                'approved' => 'bg-blue-100 text-blue-700',
                'processing' => 'bg-indigo-100 text-indigo-700',
                'ready_for_pickup' => 'bg-emerald-100 text-emerald-700',
                'completed' => 'bg-slate-100 text-slate-600',
                'cancelled' => 'bg-rose-100 text-rose-700',
              ];
              $statusBadge = $statusColors[$o['status']] ?? 'bg-slate-100 text-slate-600';
            ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= e($o['order_no']) ?></td>
              <td class="px-4 py-3 text-slate-600"><?= e($o['client_name'] ?? '—') ?></td>
              <td class="px-4 py-3">
                <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $statusBadge ?>"><?= ucwords(str_replace('_', ' ', $o['status'])) ?></span>
              </td>
              <td class="px-4 py-3 font-medium text-slate-900">
                <?php if ((float)$o['total_amount'] == 0 && ($o['order_type'] ?? '') === 'customized'): ?>
                  <span class="text-xs text-slate-400 italic">Pending Quote</span>
                <?php elseif ($o['payment_status'] === 'partial' || ((float)$o['amount_paid'] > 0 && (float)$o['amount_paid'] < (float)$o['total_amount'])): ?>
                  <div class="flex flex-col">
                    <div class="flex items-center gap-1.5 mb-0.5">
                      <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800 uppercase tracking-wider">Partial Payment</span>
                    </div>
                    <span class="text-xs text-emerald-600 font-bold">Paid: &#8369;<?= number_format((float)$o['amount_paid'], 2) ?></span>
                    <span class="text-[11px] text-slate-500">Total: &#8369;<?= number_format((float)$o['total_amount'], 2) ?></span>
                  </div>
                <?php else: ?>
                  <div class="flex flex-col gap-0.5">
                    <?php 
                      $pStat = strtolower($o['payment_status'] ?? 'unpaid');
                      if ($pStat === 'paid') {
                          echo '<span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wider">PAID</span>';
                      } elseif ($pStat === 'unpaid') {
                          echo '<span class="text-[10px] font-bold text-rose-600 uppercase tracking-wider">UNPAID</span>';
                      } elseif ($pStat === 'refunded') {
                          echo '<span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">REFUNDED</span>';
                      }
                    ?>
                    <span class="text-sm">&#8369;<?= number_format((float)$o['total_amount'], 2) ?></span>
                  </div>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 text-xs text-slate-400"><?= date('M j, Y g:i A', strtotime($o['created_at'])) ?></td>
            </tr>
          <?php endwhile; endif; ?>
          <?php if (!$recentOrders || $recentOrders->num_rows === 0): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">No orders yet for this branch.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($orderTotalPages > 1): ?>
    <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-5 py-3 text-sm text-slate-600">
      <span><?= number_format($orderTotalCount) ?> orders · page <?= $orderPage ?> of <?= $orderTotalPages ?></span>
      <div class="flex flex-wrap gap-1">
        <?php if ($orderPage > 1): ?>
          <a href="?<?= http_build_query(array_merge($_GET, ['order_page' => 1])) ?>"
             class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
            ‹‹
          </a>
          <a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $orderPage - 1])) ?>"
             class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
            ‹
          </a>
        <?php endif; ?>
        <?php for ($p = max(1, $orderPage - 2); $p <= min($orderTotalPages, $orderPage + 2); $p++): ?>
          <a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $p])) ?>"
             class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $orderPage ? 'bg-slate-900 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-100' ?>">
            <?= $p ?>
          </a>
        <?php endfor; ?>
        <?php if ($orderPage < $orderTotalPages): ?>
          <a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $orderPage + 1])) ?>"
             class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
            ›
          </a>
          <a href="?<?= http_build_query(array_merge($_GET, ['order_page' => $orderTotalPages])) ?>"
             class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold">
            ››
          </a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </section>

  <!-- Daily Trends removed from bottom (moved above Quick Stats) -->

</div>

<?php render_footer(); ?>
