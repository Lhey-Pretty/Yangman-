<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();

$user     = current_user();
$isSuperAdmin = has_role(['super_admin']);
$isAdmin  = has_role(['admin']);
$isClient = has_role(['client']);
$isStaff  = has_role(['staff']);
$isCashier = has_role(['cashier']);

$dashboardTitle = $isSuperAdmin ? 'Super Admin Dashboard' : ($isAdmin ? 'Branch Admin Dashboard' : ($isStaff ? 'Staff Panel' : ($isClient ? 'Client Dashboard' : 'Dashboard')));

$selectedBranchId = (int)($_GET['branch_id'] ?? 0);
// Only super_admin can view all branches - admins are locked to their assigned branch
if (!$isSuperAdmin) {
    $selectedBranchId = (int)($user['branch_id'] ?? 0);
}

$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-29 days'));
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = date('Y-m-d', strtotime('-29 days'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   $dateTo   = date('Y-m-d');
if ($dateFrom > $dateTo) [$dateFrom, $dateTo] = [$dateTo, $dateFrom];

$branchClause          = $selectedBranchId > 0 ? ' AND o.branch_id=' . $selectedBranchId : '';
$branchClauseInventory = $selectedBranchId > 0 ? ' WHERE i.branch_id=' . $selectedBranchId : '';

// KPI queries
$totalProducts = (int)$conn->query('SELECT COUNT(*) c FROM products WHERE is_active=1 AND deleted_at IS NULL')->fetch_assoc()['c'];
$totalOrders   = (int)$conn->query('SELECT COUNT(*) c FROM orders o WHERE 1=1' . $branchClause)->fetch_assoc()['c'];
$totalSalesPaid = (float)$conn->query('SELECT COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) t FROM orders o WHERE o.status != "cancelled"' . $branchClause)->fetch_assoc()['t'];
$pendingCustom = (int)$conn->query("SELECT COUNT(*) c FROM customization_requests cr JOIN orders o ON o.id = cr.order_id WHERE o.status != 'cancelled'" . $branchClause)->fetch_assoc()['c'];
$pendingOrdersCount = (int)$conn->query('SELECT COUNT(*) c FROM orders o WHERE o.status="pending"' . $branchClause)->fetch_assoc()['c'];
$activeOrdersCount = (int)$conn->query('SELECT COUNT(*) c FROM orders o WHERE o.status IN ("pending","approved","processing","ready_for_pickup")' . $branchClause)->fetch_assoc()['c'];

// Inventory deducted from orders (track sales-inventory link)
$inventoryDeductedCount = (int)$conn->query(
    'SELECT COUNT(DISTINCT oi.order_id) c FROM order_items oi 
     JOIN orders o ON o.id = oi.order_id 
     WHERE o.payment_status="paid" AND o.status IN ("completed","processing")' . $branchClause
)->fetch_assoc()['c'];



$branches = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');

// 7-day daily sales for sparkline
$daily7Rows = $conn->query(
    'SELECT DATE(o.created_at) d, COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) total
     FROM orders o WHERE o.deleted_at IS NULL AND (o.payment_status="paid" OR o.amount_paid > 0) AND o.status != "cancelled"' . $branchClause . '
     AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(o.created_at) ORDER BY d ASC'
);
$daily7Map = [];
while ($row = $daily7Rows->fetch_assoc()) $daily7Map[$row['d']] = (float)$row['total'];
$daily7Labels = [];
$daily7Data   = [];
for ($i = 6; $i >= 0; $i--) {
    $key = date('Y-m-d', strtotime("-{$i} days"));
    $daily7Labels[] = date('D', strtotime($key));
    $daily7Data[]   = $daily7Map[$key] ?? 0;
}

// 6-month trend
$monthlyRows = $conn->query(
    'SELECT DATE_FORMAT(o.created_at,"%Y-%m") ym, COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) total
     FROM orders o WHERE o.deleted_at IS NULL AND (o.payment_status="paid" OR o.amount_paid > 0) AND o.status != "cancelled"' . $branchClause . '
     GROUP BY DATE_FORMAT(o.created_at,"%Y-%m") ORDER BY ym ASC'
);
$monthlyMap = [];
while ($row = $monthlyRows->fetch_assoc()) $monthlyMap[$row['ym']] = (float)$row['total'];
$salesLabels = []; $salesData = [];
for ($i = 5; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("-{$i} months"));
    $salesLabels[] = date('M Y', strtotime($key . '-01'));
    $salesData[]   = $monthlyMap[$key] ?? 0;
}

// Branch bar chart
$branchChartTitle = $selectedBranchId > 0 ? 'Paid Sales (Branch)' : 'Sales by Branch';
$branchSalesRows = $conn->query(
    'SELECT b.name, COALESCE(SUM(CASE WHEN (o.payment_status="paid" OR o.amount_paid > 0) AND o.status != "cancelled" AND o.deleted_at IS NULL THEN IF(o.payment_status="paid", o.total_amount, o.amount_paid) ELSE 0 END),0) total
     FROM branches b
     LEFT JOIN orders o ON o.branch_id=b.id' . ($selectedBranchId > 0 ? ' AND o.branch_id=' . $selectedBranchId : '') . '
     WHERE b.deleted_at IS NULL' . ($selectedBranchId > 0 ? ' AND b.id=' . $selectedBranchId : '') . '
     GROUP BY b.id, b.name ORDER BY total DESC LIMIT 11'
);
$branchLabels = []; $branchSalesData = [];
while ($row = $branchSalesRows->fetch_assoc()) {
    $branchLabels[]    = $row['name'];
    $branchSalesData[] = (float)$row['total'];
}

// Source donut
$sourceRows = $conn->query(
    'SELECT o.sales_source, COUNT(*) total_count, COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) total_amount
     FROM orders o WHERE o.deleted_at IS NULL AND (o.payment_status="paid" OR o.amount_paid > 0) AND o.status != "cancelled"' . $branchClause . ' GROUP BY o.sales_source'
);
$sourceBreakdown = []; $sourceLabels = []; $sourceAmounts = [];
while ($row = $sourceRows->fetch_assoc()) {
    $sourceBreakdown[] = $row;
    $sourceLabels[]    = strtoupper($row['sales_source']);
    $sourceAmounts[]   = (float)$row['total_amount'];
}

$maxSalesTrend   = !empty($salesData) ? max($salesData) : 0;
$maxBranchSales  = !empty($branchSalesData) ? max($branchSalesData) : 0;
$maxDailySales   = !empty($daily7Data) ? max($daily7Data) : 0;
$sourceTotalPaid = !empty($sourceAmounts) ? array_sum($sourceAmounts) : 0;

// Date-range summary — use parameterized queries, not real_escape_string
$rangeStart = $dateFrom . ' 00:00:00';
$rangeEnd   = $dateTo   . ' 23:59:59';
$scopeParts = ['(o.payment_status="paid" OR o.amount_paid > 0) AND o.status != "cancelled"'];
if ($selectedBranchId > 0) $scopeParts[] = 'o.branch_id=' . (int)$selectedBranchId;
if ($isCashier)            $scopeParts[] = 'o.sales_source="pos"';
$scopeSql = implode(' AND ', $scopeParts);

$rangeSummaryStmt = $conn->prepare(
    'SELECT COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) total_sales, COUNT(*) total_txn
     FROM orders o
     WHERE ' . $scopeSql . ' AND o.created_at BETWEEN ? AND ?'
);
$rangeSummaryStmt->bind_param('ss', $rangeStart, $rangeEnd);
$rangeSummaryStmt->execute();
$rangeSummary = $rangeSummaryStmt->get_result()->fetch_assoc();
$rangeSummaryStmt->close();
$todaySales        = (float)($rangeSummary['total_sales'] ?? 0);
$todayTransactions = (int)($rangeSummary['total_txn'] ?? 0);

$refTs     = strtotime($dateTo);
$weekStart  = date('Y-m-d', strtotime('monday this week', $refTs));
$weekEnd    = date('Y-m-d', strtotime('sunday this week', $refTs));
$monthStart = date('Y-m-01', $refTs);
$monthEnd   = date('Y-m-t', $refTs);
$yearStart  = date('Y-01-01', $refTs);
$yearEnd    = date('Y-12-31', $refTs);

$weekStmt = $conn->prepare('SELECT COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) t FROM orders o WHERE ' . $scopeSql . ' AND DATE(o.created_at) BETWEEN ? AND ?');
$weekStmt->bind_param('ss', $weekStart, $weekEnd); $weekStmt->execute();
$weekSales = (float)$weekStmt->get_result()->fetch_assoc()['t']; $weekStmt->close();

$monthStmt = $conn->prepare('SELECT COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) t FROM orders o WHERE ' . $scopeSql . ' AND DATE(o.created_at) BETWEEN ? AND ?');
$monthStmt->bind_param('ss', $monthStart, $monthEnd); $monthStmt->execute();
$monthSales = (float)$monthStmt->get_result()->fetch_assoc()['t']; $monthStmt->close();

$yearStmt = $conn->prepare('SELECT COALESCE(SUM(IF(o.amount_paid >= o.total_amount AND o.total_amount > 0, o.total_amount, o.amount_paid)),0) t FROM orders o WHERE ' . $scopeSql . ' AND DATE(o.created_at) BETWEEN ? AND ?');
$yearStmt->bind_param('ss', $yearStart, $yearEnd); $yearStmt->execute();
$yearSales = (float)$yearStmt->get_result()->fetch_assoc()['t']; $yearStmt->close();

$bestStmt = $conn->prepare(
    'SELECT COALESCE(NULLIF(p.name,""), p.product_name) product_name, SUM(oi.quantity) sold_qty
     FROM orders o
     JOIN order_items oi ON oi.order_id=o.id
     JOIN products p ON p.id=oi.product_id
     WHERE ' . $scopeSql . ' AND o.created_at BETWEEN ? AND ?
     GROUP BY p.id ORDER BY sold_qty DESC LIMIT 1'
);
$bestStmt->bind_param('ss', $rangeStart, $rangeEnd);
$bestStmt->execute();
$bestSellerRow = $bestStmt->get_result()->fetch_assoc();
$bestStmt->close();
$bestSellerName = $bestSellerRow['product_name'] ?? 'N/A';
$bestSellerQty  = (int)($bestSellerRow['sold_qty'] ?? 0);
$salesCardLabel = ($dateFrom === date('Y-m-d') && $dateTo === date('Y-m-d')) ? 'Today\'s Sales' : 'Sales (Range)';

render_header($dashboardTitle);
?>

<style>
:root {
  --dash-shadow-soft: 0 2px 12px rgba(15,23,42,0.06);
  --dash-shadow: 0 8px 24px rgba(15,23,42,0.10);
  --dash-border: rgba(15,23,42,0.07);
  --chart-height: 10rem;
}
body {
  font-family: Inter, ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
  background: linear-gradient(135deg,#f0f4ff 0%,#f8fafc 60%,#fff7ed 100%);
  color: #0f172a;
}
.space-y-8 { position: relative; }
.dash-section { margin-bottom: 1.5rem; }

/* Panel */
.ui-panel {
  background: #fff;
  border: 1px solid var(--dash-border);
  border-radius: 20px;
  box-shadow: var(--dash-shadow-soft);
}

/* KPI Cards */
.metric-card {
  position: relative;
  overflow: hidden;
  border-radius: 16px;
  padding: 1rem 1.1rem 0.9rem;
  border: 1px solid transparent;
  transition: transform 180ms ease, box-shadow 180ms ease;
}
.metric-card:hover {
  transform: translateY(-2px);
  box-shadow: var(--dash-shadow);
}
.metric-card .mc-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 36px; height: 36px;
  border-radius: 10px;
  font-size: 17px;
  flex-shrink: 0;
}
.metric-card .mc-label {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.09em;
  text-transform: uppercase;
  opacity: 0.75;
}
.metric-card .mc-value {
  font-size: 1.55rem;
  font-weight: 800;
  letter-spacing: -0.04em;
  line-height: 1.15;
  margin-top: 3px;
}
.metric-card .mc-sub {
  font-size: 12.5px;
  opacity: 0.70;
  margin-top: 6px;
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
}

.metric-card--orange {
  background: linear-gradient(135deg,#ff6b35 0%,#f97316 50%,#ea580c 100%);
  color: #fff;
  border-color: rgba(249,115,22,0.3);
}
.metric-card--orange .mc-icon { background: rgba(255,255,255,0.2); }

.metric-card--green {
  background: linear-gradient(135deg,#059669 0%,#10b981 60%,#34d399 100%);
  color: #fff;
  border-color: rgba(16,185,129,0.3);
}
.metric-card--green .mc-icon { background: rgba(255,255,255,0.2); }

.metric-card--blue {
  background: linear-gradient(135deg,#2563eb 0%,#3b82f6 60%,#60a5fa 100%);
  color: #fff;
  border-color: rgba(59,130,246,0.3);
}
.metric-card--blue .mc-icon { background: rgba(255,255,255,0.2); }

/* Summary strip */
.summary-strip {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(110px,1fr));
  gap: 0;
  background: #fff;
  border: 1.5px solid rgba(15,23,42,0.18);
  border-radius: 14px;
  overflow: hidden;
  box-shadow: var(--dash-shadow-soft);
}
.summary-strip-item {
  padding: 1rem 1.4rem;
  border-right: 1px solid var(--dash-border);
  transition: background 160ms;
}
.summary-strip-item:last-child { border-right: none; }
.summary-strip-item:hover { background: #f8fafc; }
.summary-strip-item .ss-label {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #64748b;
}
.summary-strip-item .ss-value {
  font-size: 1.2rem;
  font-weight: 800;
  color: #0f172a;
  letter-spacing: -0.03em;
  margin-top: 4px;
}
.summary-strip-item .ss-badge {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-size: 10px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 99px;
  margin-top: 5px;
}

/* Chart shells */
.chart-shell {
  background: #fff;
  border: 1px solid var(--dash-border);
  border-radius: 16px;
  padding: 0.9rem 1rem 0.85rem;
  box-shadow: var(--dash-shadow-soft);
}
.chart-shell .cs-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 10px;
}
.chart-shell .cs-title {
  font-size: 0.82rem;
  font-weight: 700;
  color: #0f172a;
  letter-spacing: -0.01em;
}
.chart-shell .cs-sub {
  font-size: 10px;
  color: #94a3b8;
  margin-top: 1px;
}
.chart-shell .cs-badge {
  font-size: 9.5px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 99px;
  background: #f1f5f9;
  color: #64748b;
  white-space: nowrap;
  flex-shrink: 0;
}
.chart-shell > div.h-64 {
  height: var(--chart-height, 10rem) !important;
}
.chart-shell canvas { width:100% !important; height:100% !important; display:block; }

@media(min-width:1280px){ :root{--chart-height:12rem;} }
@media(min-width:1024px) and (max-width:1279px){ :root{--chart-height:11rem;} }
@media(min-width:768px) and (max-width:1023px){ :root{--chart-height:10rem;} }
@media(max-width:767px){ :root{--chart-height:9rem;} }

/* Filter panel */
.soft-input {
  border-radius: 10px;
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  color: #0f172a;
  padding: 7px 12px;
  font-size: 13px;
  transition: border-color 150ms;
}
.soft-input:focus { border-color:#3b82f6; outline:none; background:#fff; }
.soft-button {
  border-radius: 10px;
  background: linear-gradient(135deg,#0f172a 0%,#1e293b 100%);
  color: #fff;
  padding: 7px 18px;
  font-size: 13px;
  font-weight: 600;
  border: none;
  cursor: pointer;
  transition: opacity 150ms, transform 150ms;
}
.soft-button:hover { opacity:0.88; transform:translateY(-1px); }

</style>

<div class="space-y-8">

  <!-- Header + Filters -->
  <div class="ui-panel p-4 dash-section">
    <div class="flex flex-wrap items-center justify-between gap-5">
      <div class="flex items-center gap-3">
        <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-xl overflow-hidden shadow-sm" style="background:#fff;border:2px solid #f97316;">
          <img src="<?= e(app_url('assets/images/logo.png')) ?>" alt="Yangman" style="width:100%;height:100%;object-fit:cover;">
        </div>
        <div>
          <h2 class="text-base font-extrabold tracking-tight text-slate-900"><?= e($dashboardTitle) ?></h2>
          <?php if (!$isSuperAdmin && $selectedBranchId > 0):
              $branchNameStmt = $conn->prepare('SELECT name FROM branches WHERE id=? AND deleted_at IS NULL LIMIT 1');
              $branchNameStmt->bind_param('i', $selectedBranchId);
              $branchNameStmt->execute();
              $branchNameRow = $branchNameStmt->get_result()->fetch_assoc();
              $branchNameStmt->close();
              $currentBranchName = $branchNameRow['name'] ?? 'Your Branch';
          ?>
            <p class="mt-0.5 text-sm text-slate-500">Branch: <span class="font-semibold text-slate-700"><?= e($currentBranchName) ?></span></p>
          <?php else: ?>
            <p class="mt-0.5 text-sm text-slate-500">11 branches &nbsp;·&nbsp; POS &nbsp;·&nbsp; Online Orders &nbsp;·&nbsp; Custom Shirts</p>
          <?php endif; ?>
        </div>
      </div>
      <form method="get" class="flex flex-wrap items-center gap-2">
        <?php if ($isSuperAdmin): ?>
          <select name="branch_id" class="soft-input">
            <option value="0">All Branches</option>
            <?php while ($b = $branches->fetch_assoc()): ?>
              <option value="<?= (int)$b['id'] ?>" <?= $selectedBranchId === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
            <?php endwhile; ?>
          </select>
        <?php else: ?>
          <input type="hidden" name="branch_id" value="<?= (int)$selectedBranchId ?>">
        <?php endif; ?>
        <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5">
          <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          <input class="border-none bg-transparent text-sm text-slate-700 outline-none" type="date" name="date_from" value="<?= e($dateFrom) ?>">
          <span class="text-xs text-slate-400">—</span>
          <input class="border-none bg-transparent text-sm text-slate-700 outline-none" type="date" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <button class="soft-button" type="submit">Apply Filter</button>
      </form>
    </div>
  </div>

  <!-- KPI Metric Cards -->
  <div class="grid gap-3 sm:grid-cols-3 dash-section">

    <article class="metric-card metric-card--orange">
      <div style="text-align:center;">
        <p class="mc-label"><?= e($salesCardLabel) ?></p>
        <p class="mc-value">&#8369;<?= number_format($todaySales, 2) ?></p>
        <div class="mc-sub" style="justify-content:center;">
          <span>Wk &#8369;<?= number_format($weekSales, 0) ?></span>
          <span>Mo &#8369;<?= number_format($monthSales, 0) ?></span>
          <span>Yr &#8369;<?= number_format($yearSales, 0) ?></span>
        </div>
      </div>
    </article>

    <article class="metric-card metric-card--green">
      <div style="text-align:center;">
        <p class="mc-label">Completed Orders</p>
        <p class="mc-value"><?= number_format($todayTransactions) ?></p>
        <div class="mc-sub" style="justify-content:center;"><span>Paid &amp; completed in range</span></div>
      </div>
    </article>

    <article class="metric-card metric-card--blue">
      <div style="text-align:center;">
        <p class="mc-label">Best Seller</p>
        <p class="mc-value" style="font-size:1.25rem"><?= e($bestSellerName) ?></p>
        <div class="mc-sub" style="justify-content:center;"><span><?= $bestSellerQty ?> units sold in range</span></div>
      </div>
    </article>

  </div>

  <!-- Summary Strip -->
  <div class="summary-strip dash-section">
    <div class="summary-strip-item">
      <p class="ss-label">Active Products</p>
      <p class="ss-value"><?= number_format($totalProducts) ?></p>
      <span class="ss-badge" style="background:#f0fdf4;color:#16a34a;">● Live</span>
    </div>
    <div class="summary-strip-item">
      <p class="ss-label">Total Orders</p>
      <p class="ss-value"><?= number_format($totalOrders) ?></p>
      <span class="ss-badge" style="background:#eff6ff;color:#2563eb;">● All time</span>
    </div>
    <div class="summary-strip-item">
      <p class="ss-label">Revenue (Paid)</p>
      <p class="ss-value">&#8369;<?= number_format($totalSalesPaid, 0) ?></p>
      <span class="ss-badge" style="background:#fff7ed;color:#ea580c;">● Collected</span>
    </div>
    <div class="summary-strip-item">
      <p class="ss-label">Custom Orders</p>
      <p class="ss-value"><?= number_format($pendingCustom) ?></p>
      <span class="ss-badge" style="background:#fefce8;color:#ca8a04;">● Total</span>
    </div>
    <div class="summary-strip-item">
      <p class="ss-label">Active Orders</p>
      <p class="ss-value" style="<?= $activeOrdersCount > 0 ? 'color:#2563eb' : '' ?>"><?= number_format($activeOrdersCount) ?></p>
      <span class="ss-badge" style="background:#eff6ff;color:#2563eb;">● In Progress</span>
    </div>
    <div class="summary-strip-item">
      <p class="ss-label">Pending Orders</p>
      <p class="ss-value" style="<?= $pendingOrdersCount > 0 ? 'color:#7c3aed' : '' ?>"><?= number_format($pendingOrdersCount) ?></p>
      <span class="ss-badge" style="background:#f5f3ff;color:#7c3aed;">● Awaiting</span>
    </div>
  </div>

  

  </div>

  <?php if (!$isClient): ?>
  <?php $chartColsClass = $isSuperAdmin ? 'lg:grid-cols-2' : 'lg:grid-cols-3'; ?>
  <div class="grid gap-3 grid-cols-1 md:grid-cols-2 <?= $chartColsClass ?> dash-section" style="margin-top:1.5rem;">
    <article class="chart-shell">
      <div class="cs-head">
        <div>
          <p class="cs-title">Sales Trend</p>
          <p class="cs-sub">Monthly paid revenue</p>
        </div>
        <span class="cs-badge">Last 6 months</span>
      </div>
      <div style="height:320px;">
        <canvas id="salesTrendChart"></canvas>
      </div>
    </article>

    <?php if ($isSuperAdmin): ?>
    <article class="chart-shell">
      <div class="cs-head">
        <div>
          <p class="cs-title"><?= e($branchChartTitle) ?></p>
          <p class="cs-sub">Paid sales per branch</p>
        </div>
        <span class="cs-badge">By branch</span>
      </div>
      <div style="height:320px;">
        <canvas id="branchSalesChart"></canvas>
      </div>
    </article>
    <?php endif; ?>

    <article class="chart-shell">
      <div class="cs-head">
        <div>
          <p class="cs-title">Daily Sales</p>
          <p class="cs-sub">Revenue per day</p>
        </div>
        <span class="cs-badge">Last 7 days</span>
      </div>
      <div style="height:320px;">
        <canvas id="dailySalesChart"></canvas>
      </div>
    </article>

    <article class="chart-shell">
      <div class="cs-head">
        <div>
          <p class="cs-title">Order Source Breakdown</p>
          <p class="cs-sub">Online Shop vs POS vs Canvasing</p>
        </div>
        <span class="cs-badge">By channel</span>
      </div>
      <div style="height:320px;">
        <canvas id="salesMixChart"></canvas>
      </div>
    </article>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <script>
  (() => {
    const salesTrendEl = document.getElementById('salesTrendChart');
    const branchSalesEl = document.getElementById('branchSalesChart');
    const dailySalesEl = document.getElementById('dailySalesChart');
    const salesMixEl = document.getElementById('salesMixChart');

    // Enhanced animation plugin for staggered bar entrance
    const staggeredAnimationPlugin = {
      id: 'staggeredAnimation',
      afterDatasetsDraw(chart) {
        if (chart.config.type !== 'bar') return;
        // Re-render with staggered timing already handled by chart.js animation
      }
    };

    // Moving line pointer with pulse effect
    const movingLinePointerPlugin = {
      id: 'movingLinePointer',
      afterInit(chart, _args, opts) {
        if (chart.config.type !== 'line') return;
        const state = { t: 0, lastTs: performance.now(), speed: Number(opts?.speed) || 0.08 };
        chart.$movingPointer = state;

        const tick = (now) => {
          if (!chart.canvas || !chart.ctx) return;
          const dt = Math.max(0, (now - state.lastTs) / 1000);
          state.lastTs = now;
          state.t = (state.t + dt * state.speed) % 1;
          chart.draw();
          chart.$movingPointerRaf = requestAnimationFrame(tick);
        };

        chart.$movingPointerRaf = requestAnimationFrame(tick);
      },
      afterDatasetsDraw(chart, _args, opts) {
        if (chart.config.type !== 'line') return;
        const meta = chart.getDatasetMeta(0);
        const points = meta?.data || [];
        if (points.length < 2 || !chart.$movingPointer) return;

        const raw = chart.$movingPointer.t * (points.length - 1);
        const i = Math.floor(raw);
        const frac = raw - i;
        const p0 = points[i];
        const p1 = points[Math.min(i + 1, points.length - 1)];
        if (!p0 || !p1) return;

        const x = p0.x + (p1.x - p0.x) * frac;
        const y = p0.y + (p1.y - p0.y) * frac;

        const ctx = chart.ctx;
        ctx.save();

        const haloRadius = Number(opts?.haloRadius) || 16;
        const dotRadius = Number(opts?.dotRadius) || 6;
        const color = opts?.color || '#ea580c';

        // Outer glow effect
        const outerGlow = ctx.createRadialGradient(x, y, 0, x, y, haloRadius * 1.5);
        outerGlow.addColorStop(0, 'rgba(234, 88, 12, 0.3)');
        outerGlow.addColorStop(1, 'rgba(234, 88, 12, 0)');
        ctx.fillStyle = outerGlow;
        ctx.beginPath();
        ctx.arc(x, y, haloRadius * 1.5, 0, Math.PI * 2);
        ctx.fill();

        // Inner glow
        const gradient = ctx.createRadialGradient(x, y, 0, x, y, haloRadius);
        gradient.addColorStop(0, 'rgba(234, 88, 12, 0.6)');
        gradient.addColorStop(1, 'rgba(234, 88, 12, 0.15)');
        ctx.fillStyle = gradient;
        ctx.beginPath();
        ctx.arc(x, y, haloRadius, 0, Math.PI * 2);
        ctx.fill();

        // Center dot with enhanced glow
        ctx.fillStyle = color;
        ctx.shadowColor = 'rgba(234, 88, 12, 0.5)';
        ctx.shadowBlur = 12;
        ctx.beginPath();
        ctx.arc(x, y, dotRadius, 0, Math.PI * 2);
        ctx.fill();

        // Outer ring
        ctx.strokeStyle = '#ffffff';
        ctx.lineWidth = 2.5;
        ctx.beginPath();
        ctx.arc(x, y, dotRadius, 0, Math.PI * 2);
        ctx.stroke();

        ctx.restore();
      },
      destroy(chart) {
        if (chart.$movingPointerRaf) {
          cancelAnimationFrame(chart.$movingPointerRaf);
        }
      }
    };

    const axisColor = '#cbd5e1';
    const labelColor = '#475569';
    const gridColor = 'rgba(148, 163, 184, 0.12)';

    // Sales Trend - Line chart with enhanced gradient
    if (salesTrendEl) {
      const canvas = salesTrendEl;
      const ctx = canvas.getContext('2d');
      
      new Chart(salesTrendEl, {
        type: 'line',
        plugins: [movingLinePointerPlugin],
        data: {
          labels: <?= json_encode($salesLabels, JSON_UNESCAPED_UNICODE) ?>,
          datasets: [{
            label: 'Paid Sales',
            data: <?= json_encode($salesData, JSON_UNESCAPED_UNICODE) ?>,
            borderColor: '#f97316',
            backgroundColor: (context) => {
              const ctx = context.chart.ctx;
              const gradient = ctx.createLinearGradient(0, 0, 0, 400);
              gradient.addColorStop(0, 'rgba(249, 115, 22, 0.25)');
              gradient.addColorStop(1, 'rgba(249, 115, 22, 0.02)');
              return gradient;
            },
            pointBackgroundColor: '#ea580c',
            pointBorderColor: '#ffffff',
            pointRadius: 5,
            pointHoverRadius: 8,
            pointShadowBlur: 10,
            borderWidth: 3,
            tension: 0.4,
            fill: true,
            segment: {
              borderColor: '#f97316'
            }
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: {
            duration: 1200,
            easing: 'easeInOutQuart',
            delay: (ctx) => {
              if (ctx.type === 'data') {
                return ctx.dataIndex * 80;
              }
              return 0;
            }
          },
          plugins: {
            movingLinePointer: {
              speed: 0.09,
              color: '#ea580c',
              dotRadius: 6,
              haloRadius: 16
            },
            legend: { display: false },
            tooltip: {
              backgroundColor: 'rgba(15, 23, 42, 0.9)',
              titleColor: '#fff',
              bodyColor: '#f1f5f9',
              borderColor: '#f97316',
              borderWidth: 1,
              padding: 12,
              titleFont: { size: 13, weight: 'bold' },
              bodyFont: { size: 12 },
              displayColors: false,
              callbacks: {
                label: (ctx) => '₱' + Number(ctx.parsed.y || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
              }
            }
          },
          scales: {
            x: {
              ticks: { color: labelColor, font: { size: 11, weight: '500' } },
              grid: { color: gridColor },
              border: { color: axisColor, display: false }
            },
            y: {
              beginAtZero: true,
              ticks: {
                color: labelColor,
                font: { size: 11, weight: '500' },
                callback: (value) => '₱' + Number(value).toLocaleString('en-US')
              },
              grid: { color: gridColor },
              border: { color: axisColor, display: false }
            }
          }
        }
      });
    }

    // Branch Sales - Horizontal bar with gradient
    if (branchSalesEl) {
      new Chart(branchSalesEl, {
        type: 'bar',
        data: {
          labels: <?= json_encode($branchLabels, JSON_UNESCAPED_UNICODE) ?>,
          datasets: [{
            label: 'Branch Sales',
            data: <?= json_encode($branchSalesData, JSON_UNESCAPED_UNICODE) ?>,
            backgroundColor: (context) => {
              const total = context.chart.data.labels.length || 11;
              const dark = [30, 58, 138];
              const light = [147, 197, 253];
              const t = total <= 1 ? 0 : context.dataIndex / (total - 1);
              const r = Math.round(dark[0] + (light[0] - dark[0]) * t);
              const g = Math.round(dark[1] + (light[1] - dark[1]) * t);
              const b = Math.round(dark[2] + (light[2] - dark[2]) * t);
              return `rgb(${r},${g},${b})`;
            },
            borderRadius: 8,
            borderSkipped: false,
            barThickness: 22,
          }]
        },
        options: {
          indexAxis: 'y',
          responsive: true,
          maintainAspectRatio: false,
          animation: {
            duration: 1000,
            easing: 'easeOutElastic',
            delay: (ctx) => ctx.dataIndex * 100
          },
          plugins: {
            legend: { display: false },
            tooltip: {
              backgroundColor: 'rgba(15, 23, 42, 0.9)',
              titleColor: '#fff',
              bodyColor: '#f1f5f9',
              borderColor: '#3b82f6',
              borderWidth: 1,
              padding: 12,
              callbacks: {
                label: (ctx) => ' ₱' + Number(ctx.parsed.x || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
              }
            }
          },
          scales: {
            x: {
              beginAtZero: true,
              ticks: {
                color: labelColor,
                font: { size: 11, weight: '500' },
                callback: (value) => '₱' + Number(value).toLocaleString('en-US')
              },
              grid: { color: gridColor },
              border: { color: axisColor, display: false }
            },
            y: {
              ticks: { color: labelColor, font: { size: 11, weight: '500' } },
              grid: { display: false },
              border: { color: axisColor, display: false }
            }
          }
        }
      });
    }

    // Daily Sales - Vibrant gradient bars
    if (dailySalesEl) {
      new Chart(dailySalesEl, {
        type: 'bar',
        data: {
          labels: <?= json_encode($daily7Labels, JSON_UNESCAPED_UNICODE) ?>,
          datasets: [{
            label: 'Daily Sales',
            data: <?= json_encode($daily7Data, JSON_UNESCAPED_UNICODE) ?>,
            backgroundColor: (context) => {
              const gradients = [
                { start: 'rgba(249, 115, 22, 0.8)', end: 'rgba(249, 115, 22, 0.5)' },
                { start: 'rgba(251, 146, 60, 0.8)', end: 'rgba(251, 146, 60, 0.5)' },
                { start: 'rgba(245, 158, 11, 0.8)', end: 'rgba(245, 158, 11, 0.5)' },
                { start: 'rgba(250, 204, 21, 0.8)', end: 'rgba(250, 204, 21, 0.5)' },
                { start: 'rgba(96, 165, 250, 0.8)', end: 'rgba(96, 165, 250, 0.5)' },
                { start: 'rgba(59, 130, 246, 0.8)', end: 'rgba(59, 130, 246, 0.5)' },
                { start: 'rgba(37, 99, 235, 0.8)', end: 'rgba(37, 99, 235, 0.5)' }
              ];
              const gradient = context.chart.ctx.createLinearGradient(0, 0, 0, 300);
              const { start, end } = gradients[context.dataIndex % gradients.length];
              gradient.addColorStop(0, start);
              gradient.addColorStop(1, end);
              return gradient;
            },
            borderRadius: 10,
            borderSkipped: false,
            borderWidth: 0,
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: {
            duration: 1200,
            easing: 'easeOutBounce',
            delay: (ctx) => ctx.dataIndex * 120
          },
          plugins: {
            legend: { display: false },
            tooltip: {
              backgroundColor: 'rgba(15, 23, 42, 0.9)',
              titleColor: '#fff',
              bodyColor: '#f1f5f9',
              borderColor: '#f97316',
              borderWidth: 1,
              padding: 12,
              callbacks: {
                label: (ctx) => ' ₱' + Number(ctx.parsed.y || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
              }
            }
          },
          scales: {
            x: {
              ticks: { color: labelColor, font: { size: 11, weight: '500' } },
              grid: { color: gridColor },
              border: { color: axisColor, display: false }
            },
            y: {
              beginAtZero: true,
              ticks: {
                color: labelColor,
                font: { size: 11, weight: '500' },
                callback: (value) => '₱' + Number(value).toLocaleString('en-US')
              },
              grid: { color: gridColor },
              border: { color: axisColor, display: false }
            }
          }
        }
      });
    }

    // Sales Mix - Doughnut with smooth animations
    if (salesMixEl) {
      new Chart(salesMixEl, {
        type: 'doughnut',
        data: {
          labels: <?= json_encode($sourceLabels, JSON_UNESCAPED_UNICODE) ?>,
          datasets: [{
            data: <?= json_encode($sourceAmounts, JSON_UNESCAPED_UNICODE) ?>,
            backgroundColor: ['#f97316', '#3b82f6', '#10b981', '#8b5cf6', '#ec4899'],
            borderColor: '#ffffff',
            borderWidth: 3,
            hoverOffset: 12,
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '68%',
          animation: {
            duration: 1000,
            easing: 'easeInOutQuad',
            delay: (ctx) => ctx.dataIndex * 150
          },
          plugins: {
            legend: {
              position: 'bottom',
              labels: {
                color: labelColor,
                usePointStyle: true,
                pointStyle: 'circle',
                font: { size: 12, weight: '500' },
                padding: 20
              }
            },
            tooltip: {
              backgroundColor: 'rgba(15, 23, 42, 0.9)',
              titleColor: '#fff',
              bodyColor: '#f1f5f9',
              borderColor: '#f97316',
              borderWidth: 1,
              padding: 12,
              displayColors: true,
              callbacks: {
                label: (ctx) => {
                  const total = (ctx.dataset.data || []).reduce((sum, value) => sum + Number(value || 0), 0);
                  const value = Number(ctx.parsed || 0);
                  const pct = total > 0 ? (value / total) * 100 : 0;
                  return ` ${ctx.label}: ₱${value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} (${pct.toFixed(1)}%)`;
                }
              }
            }
          }
        }
      });
    }
  })();
  </script>

  <?php else: ?>
  <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800">
    Customer dashboard is limited. Back-office modules are for admin/staff/cashier only.
  </div>
  <?php endif; ?>

</div>

<?php render_footer(); ?>
