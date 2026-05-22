<?php
// ============================================================
//  audit_logs.php
//  REQ #5  : Parameterized queries
//  REQ #7  : Search, filter, sort, pagination
//  REQ #13 : Full audit trail display
//  REQ #14 : Printable report generation
// ============================================================
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin', 'staff', 'cashier', 'client']);

// ── REQ #7 filters ───────────────────────────────────────────
$search    = trim($_GET['search']  ?? '');
$action    = trim($_GET['action']  ?? '');
$entity    = trim($_GET['entity']  ?? '');
$userId    = (int)($_GET['user_id']  ?? 0);
$dateFrom  = $_GET['date_from'] ?? date('Y-m-d', strtotime('-29 days'));
$dateTo    = $_GET['date_to']   ?? date('Y-m-d');
$sortCol   = in_array($_GET['sort'] ?? '', ['created_at','action','entity','u.full_name'], true)
             ? $_GET['sort'] : 'created_at';
$sortDir   = ($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 25;
$offset    = ($page - 1) * $perPage;
$isPrint   = isset($_GET['print']);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = date('Y-m-d', strtotime('-29 days'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   $dateTo   = date('Y-m-d');
if ($dateFrom > $dateTo) [$dateFrom, $dateTo] = [$dateTo, $dateFrom];

// Build WHERE
$where  = ['DATE(al.created_at) BETWEEN ? AND ?'];
$params = [$dateFrom, $dateTo];
$types  = 'ss';

if ($search !== '') {
    $where[]  = '(al.action LIKE ? OR al.entity LIKE ? OR u.full_name LIKE ? OR al.details LIKE ?)';
    $like     = "%{$search}%";
    $params   = array_merge($params, [$like,$like,$like,$like]);
    $types   .= 'ssss';
}
if ($action !== '') { $where[] = 'al.action = ?'; $params[] = $action; $types .= 's'; }
if ($entity !== '') { $where[] = 'al.entity = ?'; $params[] = $entity; $types .= 's'; }
if ($userId > 0)    { $where[] = 'al.user_id = ?'; $params[] = $userId; $types .= 'i'; }

$whereStr = implode(' AND ', $where);

// Count
$cSql  = "SELECT COUNT(*) c FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE {$whereStr}";
$cStmt = $conn->prepare($cSql);
$cStmt->bind_param($types, ...$params);
$cStmt->execute();
$totalRows  = (int)$cStmt->get_result()->fetch_assoc()['c'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$cStmt->close();

// Data (no LIMIT in print mode)
$limitSql = $isPrint ? '' : " LIMIT ? OFFSET ?";
$dSql     = "SELECT al.id, al.action, al.entity, al.entity_id, al.details,
                    al.ip_address, al.created_at,
                    u.full_name AS user_name, u.email AS user_email,
                    b.name AS branch_name
             FROM audit_logs al
             LEFT JOIN users u    ON u.id = al.user_id
             LEFT JOIN branches b ON b.id = al.branch_id
             WHERE {$whereStr}
             ORDER BY al.{$sortCol} {$sortDir}
             {$limitSql}";
$dStmt    = $conn->prepare($dSql);
$allTypes  = $isPrint ? $types : ($types . 'ii');
$allParams = $isPrint ? $params : array_merge($params, [$perPage, $offset]);
$dStmt->bind_param($allTypes, ...$allParams);
$dStmt->execute();
$rows = $dStmt->get_result();
$dStmt->close();

// Distinct actions for filter dropdown
$actionsRes = $conn->query("SELECT DISTINCT action FROM audit_logs ORDER BY action");

// ── REQ #14: Print mode ──────────────────────────────────────
if ($isPrint):
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8">
<title>Audit Log Report – <?= date('Y-m-d') ?></title>
<style>
body{font-family:Arial,sans-serif;font-size:11px;margin:20px;color:#1e293b}
h1{font-size:16px;margin-bottom:4px}p.sub{color:#64748b;margin-bottom:12px}
table{width:100%;border-collapse:collapse}
th{background:#1e293b;color:#fff;padding:6px 8px;text-align:left;font-size:10px}
td{padding:5px 8px;border-bottom:1px solid #e2e8f0;vertical-align:top}
tr:nth-child(even) td{background:#f8fafc}
.badge{display:inline-block;padding:1px 6px;border-radius:9999px;font-size:9px;font-weight:700}
.badge-login{background:#dbeafe;color:#1d4ed8}
.badge-create{background:#d1fae5;color:#065f46}
.badge-update{background:#fef9c3;color:#854d0e}
.badge-delete{background:#fee2e2;color:#991b1b}
@media print{button{display:none}}
</style>
</head><body>
<h1>Audit Log Report</h1>
<p class="sub">Period: <?= htmlspecialchars($dateFrom) ?> to <?= htmlspecialchars($dateTo) ?> · Generated: <?= date('Y-m-d H:i:s') ?> · Total records: <?= number_format($totalRows) ?></p>
<button onclick="window.print()" style="margin-bottom:12px;padding:4px 12px;background:#1e293b;color:#fff;border:none;border-radius:6px;cursor:pointer">🖨 Print / Save PDF</button>
<table>
<thead><tr>
  <th>#</th><th>Timestamp</th><th>User</th><th>Branch</th><th>Action</th><th>Entity</th><th>ID</th><th>Details</th>
</tr></thead>
<tbody>
<?php $i = 0; while ($r = $rows->fetch_assoc()): $i++; ?>
<tr>
  <td><?= $i ?></td>
  <td><?= htmlspecialchars($r['created_at']) ?></td>
  <td><?= htmlspecialchars($r['user_name'] ?? 'System') ?></td>
  <td><?= htmlspecialchars($r['branch_name'] ?? '—') ?></td>
  <td>
    <?php
    $ac = strtolower($r['action'] ?? '');
    $cls = str_contains($ac,'login') ? 'badge-login' : (str_contains($ac,'create')||str_contains($ac,'register') ? 'badge-create' : (str_contains($ac,'update') ? 'badge-update' : (str_contains($ac,'delete')||str_contains($ac,'deactiv') ? 'badge-delete' : '')));
    ?>
    <span class="badge <?= $cls ?>"><?= htmlspecialchars($r['action']) ?></span>
  </td>
  <td><?= htmlspecialchars($r['entity'] ?? '') ?></td>
  <td><?= (int)($r['entity_id'] ?? 0) ?: '—' ?></td>
  <td style="max-width:200px;word-break:break-word;font-size:9px"><?= htmlspecialchars(is_string($r['details']) ? substr($r['details'],0,120) : '') ?></td>
</tr>
<?php endwhile; ?>
</tbody>
</table>
</body></html>
<?php exit; endif;

render_header('Audit Logs');
?>

<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-xl font-bold text-slate-900">Audit Logs</h2>
      <p class="mt-1 text-sm text-slate-500">All user actions and system changes. <?= number_format($totalRows) ?> records found.</p>
    </div>
    <!-- REQ #14: Print -->
    <a href="?<?= http_build_query(array_merge($_GET, ['print'=>'1'])) ?>" target="_blank"
       class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
      🖨 Print Report
    </a>
  </div>

  <form method="get" class="mt-4 flex flex-wrap gap-2">
    <input type="text" name="search" placeholder="Search…"
           class="rounded-lg border border-slate-300 px-3 py-2 text-sm w-44"
           value="<?= htmlspecialchars($search, ENT_QUOTES) ?>">
    <select name="action" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
      <option value="">All actions</option>
      <?php while ($a = $actionsRes->fetch_assoc()): ?>
        <option value="<?= htmlspecialchars($a['action'],ENT_QUOTES) ?>"
          <?= $action === $a['action'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($a['action'],ENT_QUOTES) ?>
        </option>
      <?php endwhile; ?>
    </select>
    <input type="date" name="date_from" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
           value="<?= htmlspecialchars($dateFrom,ENT_QUOTES) ?>">
    <input type="date" name="date_to"   class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
           value="<?= htmlspecialchars($dateTo,ENT_QUOTES) ?>">
    <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Filter</button>
    <a href="audit_logs.php" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-600 hover:bg-slate-50">Reset</a>
  </form>
</section>

<section class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm text-slate-900">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-4 py-3 text-left font-semibold">Time</th>
          <th class="px-4 py-3 text-left font-semibold">User</th>
          <th class="px-4 py-3 text-left font-semibold">Branch</th>
          <th class="px-4 py-3 text-left font-semibold">Action</th>
          <th class="px-4 py-3 text-left font-semibold">Entity</th>
          <th class="px-4 py-3 text-left font-semibold">Details</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white">
      <?php $count = 0; while ($r = $rows->fetch_assoc()): $count++;
        $ac = strtolower($r['action'] ?? '');
        $badge = str_contains($ac,'login') ? 'bg-blue-100 text-blue-700'
               : (str_contains($ac,'create')||str_contains($ac,'register') ? 'bg-emerald-100 text-emerald-700'
               : (str_contains($ac,'update') ? 'bg-amber-100 text-amber-700'
               : (str_contains($ac,'delete')||str_contains($ac,'deactiv') ? 'bg-rose-100 text-rose-700'
               : 'bg-slate-100 text-slate-600')));
        $details = is_string($r['details']) ? $r['details'] : '';
      ?>
        <tr class="hover:bg-slate-50">
          <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">
            <?= date('M j Y', strtotime($r['created_at'])) ?><br>
            <span class="text-slate-400"><?= date('g:i:s a', strtotime($r['created_at'])) ?></span>
          </td>
          <td class="px-4 py-3">
            <div class="font-medium"><?= htmlspecialchars($r['user_name'] ?? 'System', ENT_QUOTES) ?></div>
            <div class="text-xs text-slate-400"><?= htmlspecialchars($r['user_email'] ?? '', ENT_QUOTES) ?></div>
          </td>
          <td class="px-4 py-3 text-slate-500"><?= htmlspecialchars($r['branch_name'] ?? '—', ENT_QUOTES) ?></td>
          <td class="px-4 py-3">
            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold <?= $badge ?>">
              <?= htmlspecialchars($r['action'] ?? '', ENT_QUOTES) ?>
            </span>
          </td>
          <td class="px-4 py-3 text-slate-500">
            <?= htmlspecialchars($r['entity'] ?? '', ENT_QUOTES) ?>
            <?php if ($r['entity_id']): ?><span class="text-xs text-slate-400">#<?= (int)$r['entity_id'] ?></span><?php endif; ?>
          </td>
          <td class="px-4 py-3 max-w-xs">
            <?php
            $decoded = json_decode($details, true);
            if (is_array($decoded)):
            ?>
              <ul class="text-xs text-slate-500 space-y-0.5">
                <?php foreach ($decoded as $k => $v): ?>
                  <?php if ($k === 'ip') continue; ?>
                  <li><span class="font-medium text-slate-600"><?= htmlspecialchars($k, ENT_QUOTES) ?>:</span>
                      <?= htmlspecialchars((string)$v, ENT_QUOTES) ?></li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <span class="text-xs text-slate-400"><?= htmlspecialchars(substr($details, 0, 80), ENT_QUOTES) ?></span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endwhile; ?>
      <?php if ($count === 0): ?>
        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No audit records found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
    <span><?= number_format($totalRows) ?> records · page <?= $page ?> of <?= $totalPages ?></span>
    <div class="flex gap-1 flex-wrap">
      <?php for ($p = max(1,$page-3); $p <= min($totalPages,$page+3); $p++): ?>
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

<?php render_footer(); ?>
