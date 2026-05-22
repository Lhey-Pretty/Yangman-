<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'cashier']);

$user = current_user();
$branchId = (int)($user['branch_id'] ?? 0);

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

// Today's stats
$todaySales = 0.0;
$todayTxn = 0;
$holdItems = 0;
$weekSales = 0.0;

if ($branchId > 0) {
    $todaySales = (float)$conn->query(
        "SELECT COALESCE(SUM(IF(amount_paid >= total_amount AND total_amount > 0, total_amount, amount_paid)),0) t FROM orders WHERE branch_id={$branchId} AND DATE(created_at)=CURDATE() AND (payment_status='paid' OR amount_paid > 0) AND status != 'cancelled'"
    )->fetch_assoc()['t'];
    $todayTxn = (int)$conn->query(
        "SELECT COUNT(*) c FROM orders WHERE branch_id={$branchId} AND DATE(created_at)=CURDATE() AND (payment_status='paid' OR amount_paid > 0) AND status != 'cancelled'"
    )->fetch_assoc()['c'];
    $holdItems = (int)$conn->query(
        "SELECT COUNT(*) c FROM orders WHERE branch_id={$branchId} AND sales_source='pos' AND status='pending' AND DATE(created_at)=CURDATE()"
    )->fetch_assoc()['c'];
    $weekSales = (float)$conn->query(
        "SELECT COALESCE(SUM(IF(amount_paid >= total_amount AND total_amount > 0, total_amount, amount_paid)),0) t FROM orders WHERE branch_id={$branchId} AND YEARWEEK(created_at)=YEARWEEK(CURDATE()) AND (payment_status='paid' OR amount_paid > 0) AND status != 'cancelled'"
    )->fetch_assoc()['t'];
    
    // Check pending customizations
    $pendingCustom = (int)$conn->query(
        "SELECT COUNT(*) c FROM customization_requests cr JOIN orders o ON o.id = cr.order_id WHERE o.branch_id={$branchId} AND cr.work_status='pending'"
    )->fetch_assoc()['c'];
}

// Recent transactions pagination
$txnPage = max(1, (int)($_GET['txn_page'] ?? 1));
$txnPerPage = 10;
$txnTotalCount = 0;
$txnTotalPages = 1;
$recentTxn = [];

if ($branchId > 0) {
    // Get total count
    $countStmt = $conn->prepare("SELECT COUNT(*) c FROM orders o WHERE o.branch_id = ?");
    $countStmt->bind_param('i', $branchId);
    $countStmt->execute();
    $txnTotalCount = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
    $countStmt->close();
    
    $txnTotalPages = max(1, (int)ceil($txnTotalCount / $txnPerPage));
    if ($txnPage > $txnTotalPages) { $txnPage = $txnTotalPages; }
    $txnOffset = ($txnPage - 1) * $txnPerPage;
    
    $tStmt = $conn->prepare(
        "SELECT o.id, o.order_no, o.total_amount, o.payment_method, o.payment_status, o.status, o.sales_source, o.created_at, 
                COALESCE(u.full_name, NULLIF(NULLIF(o.customer_name, '0'), '')) AS customer_name
         FROM orders o
         LEFT JOIN users u ON u.id = o.client_user_id
         WHERE o.branch_id = ? AND NOT (o.status='pending' AND o.payment_status='unpaid' AND o.sales_source='pos')
         ORDER BY o.created_at DESC LIMIT ? OFFSET ?"
    );
    $tStmt->bind_param('iii', $branchId, $txnPerPage, $txnOffset);
    $tStmt->execute();
    $recentTxn = $tStmt->get_result();
    $tStmt->close();
}

render_header('Cashier Dashboard');
?>

<div class="mx-auto max-w-7xl space-y-6">

  <!-- Header -->
  <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div class="flex items-center gap-4">
        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-2xl shadow-sm border border-emerald-100 text-emerald-600">📊</div>
        <div>
          <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Cashier Dashboard</h2>
          <p class="mt-1 text-sm text-slate-900 font-medium">Branch: <span class="font-bold text-slate-900"><?= e($branchName) ?></span></p>
        </div>
      </div>
      <a href="pos.php" class="rounded-xl bg-emerald-600 px-6 py-3 text-sm font-bold text-white shadow-sm hover:bg-emerald-700 hover:shadow-md transition">
        Open POS Terminal
      </a>
    </div>
  </section>

  <!-- Pending Customization Alert -->
  <?php if (!empty($pendingCustom) && $pendingCustom > 0): ?>
  <div class="rounded-2xl border border-indigo-200 bg-indigo-50 p-5 text-sm flex items-center justify-between shadow-sm">
    <div class="flex items-center gap-3">
      <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-indigo-600">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
      </div>
      <span class="text-indigo-900 font-medium"><span class="font-extrabold text-indigo-700"><?= $pendingCustom ?></span> pending customization request(s) need your attention.</span>
    </div>
    <a href="../staff/customization.php" class="rounded-xl bg-indigo-600 px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-indigo-700 hover:shadow-md transition">View Requests</a>
  </div>
  <?php endif; ?>

  <!-- Quick Stats -->
  <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm hover:shadow-md transition">
      <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Today's Sales</p>
      <p class="mt-2 text-3xl font-black text-slate-900">&#8369;<?= number_format($todaySales, 0) ?></p>
      <p class="mt-1 text-xs font-medium text-slate-500">Paid revenue today</p>
    </article>
    <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm hover:shadow-md transition">
      <p class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Transactions</p>
      <p class="mt-2 text-3xl font-black text-slate-900"><?= number_format($todayTxn) ?></p>
      <p class="mt-1 text-xs font-medium text-slate-500">Paid orders today</p>
    </article>
    <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm hover:shadow-md transition">
      <p class="text-[11px] font-bold uppercase tracking-wider text-amber-600">On Hold</p>
      <p class="mt-2 text-3xl font-black text-slate-900"><?= number_format($holdItems) ?></p>
      <p class="mt-1 text-xs font-medium text-slate-900">Held orders today</p>
    </article>
    <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm hover:shadow-md transition">
      <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">This Week</p>
      <p class="mt-2 text-3xl font-black text-slate-900">&#8369;<?= number_format($weekSales, 0) ?></p>
      <p class="mt-1 text-xs font-medium text-slate-900">Week to date revenue</p>
    </article>
  </div>

  <div class="grid gap-6 lg:grid-cols-3">
    <!-- Quick Actions -->
    <div class="lg:col-span-1 space-y-4">
      <h3 class="text-lg font-bold text-slate-900 px-1">Quick Actions</h3>
      <div class="grid gap-4">
        <a href="pos.php" class="flex items-center gap-4 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm hover:shadow-md transition hover:border-emerald-200 group">
          <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600 group-hover:bg-emerald-100 transition">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
          </div>
          <div>
            <p class="font-bold text-slate-900">Point of Sale</p>
            <p class="text-xs font-medium text-slate-900 mt-0.5">Process new transaction</p>
          </div>
        </a>
        <a href="cashier_hold_items.php" class="flex items-center gap-4 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm hover:shadow-md transition hover:border-amber-200 group">
          <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-amber-600 group-hover:bg-amber-100 transition">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          </div>
          <div>
            <p class="font-bold text-slate-900">Hold Items</p>
            <p class="text-xs font-medium text-slate-900 mt-0.5">Resume pending orders</p>
          </div>
        </a>
        <a href="cashier_sales.php" class="flex items-center gap-4 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm hover:shadow-md transition hover:border-blue-200 group">
          <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 group-hover:bg-blue-100 transition">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
          </div>
          <div>
            <p class="font-bold text-slate-900">Sales Report</p>
            <p class="text-xs font-medium text-slate-900 mt-0.5">View transaction history</p>
          </div>
        </a>
      </div>
    </div>

    <!-- Recent Transactions -->
    <div class="lg:col-span-2">
      <section class="h-full rounded-3xl border border-slate-200 bg-white shadow-sm flex flex-col overflow-hidden">
        <div class="border-b border-slate-100 px-6 py-5 flex items-center justify-between bg-white">
          <h3 class="text-lg font-bold text-slate-900">Recent Transactions</h3>
          <a href="cashier_transaction_history.php" class="rounded-lg bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-900 hover:bg-slate-100 hover:text-slate-900 transition border border-slate-200">View All</a>
        </div>
        <div class="overflow-x-auto flex-1">
          <table class="min-w-full divide-y divide-slate-100 text-sm">
            <thead class="bg-slate-50">
              <tr>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-900">Order #</th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-900">Customer</th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-900">Amount</th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-900">Payment</th>
                <th class="px-6 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-900">Time</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-50 bg-white">
              <?php if ($recentTxn): while ($t = $recentTxn->fetch_assoc()): ?>
                <tr class="hover:bg-slate-50 transition group">
                  <td class="px-6 py-4 font-bold text-slate-900"><?= e($t['order_no']) ?></td>
                  <td class="px-6 py-4 font-medium text-slate-700"><?= e($t['customer_name'] ?? 'Walk-in') ?></td>
                  <td class="px-6 py-4 font-bold text-slate-900">&#8369;<?= number_format((float)$t['total_amount'], 2) ?></td>
                  <td class="px-6 py-4">
                    <?php
                      $pm = $t['payment_method'] ?? '';
                      $ps = $t['payment_status'] ?? '';
                      $pmColor = $pm === 'gcash' ? 'bg-blue-100 text-blue-700' : ($pm === 'cash' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500');
                      $psColor = $ps === 'paid' ? 'bg-emerald-100 text-emerald-700' : ($ps === 'partial' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700');
                    ?>
                    <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold <?= $pmColor ?>"><?= $pm ?: '—' ?></span>
                    <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold <?= $psColor ?>"><?= $ps ?></span>
                  </td>
                  <td class="px-6 py-4 text-xs text-slate-500"><?= date('M j, g:i A', strtotime($t['created_at'])) ?></td>
                </tr>
              <?php endwhile; endif; ?>
              <?php if (!$recentTxn || $recentTxn->num_rows === 0): ?>
                <tr><td colspan="5" class="px-6 py-12 text-center text-slate-400">No orders found for this branch.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($txnTotalPages > 1): ?>
        <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50 px-6 py-4 text-xs font-medium text-slate-900">
          <span><?= number_format($txnTotalCount) ?> transactions</span>
          <div class="flex flex-wrap gap-1">
            <?php if ($txnPage > 1): ?>
              <a href="?<?= http_build_query(array_merge($_GET, ['txn_page' => $txnPage - 1])) ?>" class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 text-slate-900 hover:bg-white bg-slate-100 font-bold transition">‹</a>
            <?php endif; ?>
            <?php for ($p = max(1, $txnPage - 2); $p <= min($txnTotalPages, $txnPage + 2); $p++): ?>
              <a href="?<?= http_build_query(array_merge($_GET, ['txn_page' => $p])) ?>" class="inline-flex h-7 w-7 items-center justify-center rounded-lg font-bold transition <?= $p === $txnPage ? 'bg-slate-900 text-white shadow-sm' : 'border border-slate-200 bg-slate-100 text-slate-900 hover:bg-white' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($txnPage < $txnTotalPages): ?>
              <a href="?<?= http_build_query(array_merge($_GET, ['txn_page' => $txnPage + 1])) ?>" class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 text-slate-900 hover:bg-white bg-slate-100 font-bold transition">›</a>
            <?php endif; ?>
          </div>
        </div>
        <?php endif; ?>
      </section>
    </div>
  </div>

</div>

<?php render_footer(); ?>
