<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'cashier']);

$user = current_user();
$fixedBranchId = (int)($user['branch_id'] ?? 0);
// Validate branch access
$requestedBranchId = (int)($_GET['branch_id'] ?? $_POST['branch_id'] ?? $fixedBranchId);
require_branch($requestedBranchId);

$msg = '';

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

$rangeStart = $dateFrom . ' 00:00:00';
$rangeEnd = $dateTo . ' 23:59:59';

// Build parameterized WHERE clause — no string interpolation of user data
$baseWhereParts = [
  '(o.payment_status = "paid" OR o.amount_paid > 0) AND o.status != "cancelled"',
  'o.created_at BETWEEN ? AND ?',
];
$baseParams = [$rangeStart, $rangeEnd];
$baseTypes  = 'ss';

if ($fixedBranchId > 0) {
  $baseWhereParts[] = 'o.branch_id = ?';
  $baseParams[] = $fixedBranchId;
  $baseTypes .= 'i';
}

if ($search !== '') {
  $like = '%' . $search . '%';
  $baseWhereParts[] = '(o.order_no LIKE ? OR u.full_name LIKE ? OR o.customer_name LIKE ? OR o.status LIKE ? OR o.payment_status LIKE ?)';
  array_push($baseParams, $like, $like, $like, $like, $like);
  $baseTypes .= 'sssss';
}

$whereSql = implode(' AND ', $baseWhereParts);

$totalsStmt = $conn->prepare(
  'SELECT COUNT(*) txn_count, COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) gross_total
   FROM orders o
   LEFT JOIN users u ON u.id = o.client_user_id
   WHERE ' . $whereSql
);
$totalsStmt->bind_param($baseTypes, ...$baseParams);
$totalsStmt->execute();
$totalsRow = $totalsStmt->get_result()->fetch_assoc();
$totalsStmt->close();

$txnCount = (int)($totalsRow['txn_count'] ?? 0);
$grossTotal = (float)($totalsRow['gross_total'] ?? 0);

// Best seller — parameterized
$bsWhereParts = [
  '(o.payment_status = "paid" OR o.amount_paid > 0) AND o.status != "cancelled"',
  'o.created_at BETWEEN ? AND ?',
];
$bsParams = [$rangeStart, $rangeEnd];
$bsTypes  = 'ss';
if ($fixedBranchId > 0) {
  $bsWhereParts[] = 'o.branch_id = ?';
  $bsParams[] = $fixedBranchId;
  $bsTypes .= 'i';
}
$bsStmt = $conn->prepare(
  'SELECT p.name product_name, SUM(oi.quantity) total_qty
   FROM orders o
   JOIN order_items oi ON oi.order_id = o.id
   JOIN products p ON p.id = oi.product_id
   WHERE ' . implode(' AND ', $bsWhereParts) . '
   GROUP BY p.id, p.name
   ORDER BY total_qty DESC, p.name ASC
   LIMIT 1'
);
$bsStmt->bind_param($bsTypes, ...$bsParams);
$bsStmt->execute();
$bestSellerRow = $bsStmt->get_result()->fetch_assoc();
$bsStmt->close();

$bestSellerName = $bestSellerRow['product_name'] ?? 'N/A';
$bestSellerQty = (int)($bestSellerRow['total_qty'] ?? 0);

$refTs = strtotime($dateTo);
$weekStart = date('Y-m-d', strtotime('monday this week', $refTs));
$weekEnd = date('Y-m-d', strtotime('sunday this week', $refTs));
$monthStart = date('Y-m-01', $refTs);
$monthEnd = date('Y-m-t', $refTs);
$yearStart = date('Y-01-01', $refTs);
$yearEnd = date('Y-12-31', $refTs);

$scopeParts = [
  '(o.payment_status = "paid" OR o.amount_paid > 0) AND o.status != "cancelled"',
];
$scopeParams = [];
$scopeTypes  = '';
if ($fixedBranchId > 0) {
  $scopeParts[] = 'o.branch_id = ?';
  $scopeParams[] = $fixedBranchId;
  $scopeTypes .= 'i';
}
$scopeWhere = implode(' AND ', $scopeParts);

// Helper to run a date-range sum query with parameterized dates
$runScopeSum = function(string $from, string $to) use ($conn, $scopeWhere, $scopeParams, $scopeTypes): float {
  $stmt = $conn->prepare(
    'SELECT COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) t FROM orders o WHERE ' . $scopeWhere . ' AND DATE(o.created_at) BETWEEN ? AND ?'
  );
  $params = array_merge($scopeParams, [$from, $to]);
  $types  = $scopeTypes . 'ss';
  $stmt->bind_param($types, ...$params);
  $stmt->execute();
  $val = (float)($stmt->get_result()->fetch_assoc()['t'] ?? 0);
  $stmt->close();
  return $val;
};

$weekSales  = $runScopeSum($weekStart, $weekEnd);
$monthSales = $runScopeSum($monthStart, $monthEnd);
$yearSales  = $runScopeSum($yearStart, $yearEnd);

$hourStmt = $conn->prepare(
  'SELECT HOUR(o.created_at) sale_hour, COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) total_sales
   FROM orders o
   WHERE ' . $scopeWhere . '
     AND o.created_at BETWEEN ? AND ?
   GROUP BY HOUR(o.created_at)
   ORDER BY sale_hour ASC'
);
$hourParams = array_merge($scopeParams, [$rangeStart, $rangeEnd]);
$hourTypes  = $scopeTypes . 'ss';
$hourStmt->bind_param($hourTypes, ...$hourParams);
$hourStmt->execute();
$hourRows = $hourStmt->get_result();
$hourStmt->close();

$hourMap = [];
while ($h = $hourRows->fetch_assoc()) {
  $hourMap[(int)$h['sale_hour']] = (float)$h['total_sales'];
}

$hourLabels = [];
$hourData = [];
for ($hour = 0; $hour < 24; $hour++) {
  $hourLabels[] = date('g A', strtotime(sprintf('%02d:00:00', $hour)));
  $hourData[] = $hourMap[$hour] ?? 0;
}
$maxHourSales = !empty($hourData) ? max($hourData) : 0;


render_header('Cashier Sales');
?>
<section class="ui-panel p-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-xl font-bold text-slate-900">Sales Analytics</h2>
      <p class="mt-1 text-sm text-slate-900">Daily key metrics with dynamic date range and peak-hour tracking.</p>
    </div>
    <form method="get" class="flex flex-wrap items-center gap-2">
      <input class="soft-input" type="date" name="date_from" value="<?= e($dateFrom) ?>">
      <input class="soft-input" type="date" name="date_to" value="<?= e($dateTo) ?>">
      <input class="soft-input" type="text" name="q" value="<?= e($search) ?>" placeholder="Search receipt, status, customer">
      <button class="soft-button" type="submit">Filter</button>
    </form>
  </div>
</section>

<?php if ($msg): ?>
  <div data-alert class="mt-4 mx-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 shadow-sm"><?= e($msg) ?></div>
<?php endif; ?>

<section class="mt-5 grid gap-4 md:grid-cols-3">
  <article class="metric-card metric-card--orange">
    <p class="text-xs uppercase tracking-wide text-orange-100">Total Sales (Selected Range)</p>
    <h3 class="mt-2 text-4xl font-bold">₱<?= number_format($grossTotal, 2) ?></h3>
    <p class="mt-2 text-xs text-orange-100">Week: ₱<?= number_format($weekSales, 2) ?> • Month: ₱<?= number_format($monthSales, 2) ?> • Year: ₱<?= number_format($yearSales, 2) ?></p>
  </article>
  <article class="metric-card metric-card--green">
    <p class="text-xs uppercase tracking-wide text-emerald-100">Total Transactions</p>
    <h3 class="mt-2 text-4xl font-bold"><?= $txnCount ?></h3>
    <p class="mt-2 text-xs text-emerald-100">Customers served in selected range</p>
  </article>
  <article class="metric-card metric-card--blue">
    <p class="text-xs uppercase tracking-wide text-blue-100">Best Seller Item</p>
    <h3 class="mt-2 text-2xl font-bold"><?= e($bestSellerName) ?></h3>
    <p class="mt-2 text-xs text-blue-100">Total sold: <?= $bestSellerQty ?> item(s)</p>
  </article>
</section>

<section class="mt-5 chart-shell">
  <h3 class="text-lg font-semibold text-slate-900">Hourly Sales Trend (Peak Hours)</h3>
  <p class="mt-1 text-sm text-slate-900">Responsive hourly distribution for the selected date range.</p>
  <div class="mt-4 grid gap-2 sm:grid-cols-2">
    <?php foreach ($hourLabels as $idx => $hourLabel):
      $amount = (float)($hourData[$idx] ?? 0);
      $pct = $maxHourSales > 0 ? ($amount / $maxHourSales) * 100 : 0;
    ?>
      <div class="rounded-xl border border-slate-200 bg-white p-3">
        <div class="mb-1 flex items-center justify-between text-xs">
          <span class="font-medium text-slate-900"><?= e($hourLabel) ?></span>
          <span class="font-semibold text-slate-800">&#8369;<?= number_format($amount, 2) ?></span>
        </div>
        <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
          <div class="h-full rounded-full bg-orange-500" style="width:<?= number_format($pct, 2, '.', '') ?>%"></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>


<?php render_footer();
