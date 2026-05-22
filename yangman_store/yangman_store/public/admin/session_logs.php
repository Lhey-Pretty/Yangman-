<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin', 'staff', 'cashier', 'client']);

// Get current user and check role
$currentUser = current_user();
$isSuperAdmin = has_role(['super_admin']);

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;
$offset  = ($page - 1) * $perPage;
$search  = trim($_GET['search'] ?? '');
$action  = trim($_GET['action'] ?? '');

$where  = ['al.entity = ?'];
$params = ['session'];
$types  = 's';

if ($search !== '') {
    $where[] = '(al.action LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR al.details LIKE ?)';
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types .= 'ssss';
}
if ($action !== '') {
    $where[] = 'al.action = ?';
    $params[] = $action;
    $types .= 's';
}

// All roles may view session logs across branches; no branch-level filtering here

$whereSql = implode(' AND ', $where);

$countStmt = $conn->prepare("SELECT COUNT(*) c FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE {$whereSql}");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$dataStmt = $conn->prepare(
    "SELECT al.id, al.action, al.details, al.ip_address, al.created_at,
            u.full_name AS user_name, u.email AS user_email, u.role AS user_role
     FROM audit_logs al
     LEFT JOIN users u ON u.id = al.user_id
     WHERE {$whereSql}
     ORDER BY al.created_at DESC
     LIMIT ? OFFSET ?"
);
$allTypes = $types . 'ii';
$allParams = array_merge($params, [$perPage, $offset]);
$dataStmt->bind_param($allTypes, ...$allParams);
$dataStmt->execute();
$rows = $dataStmt->get_result();
$dataStmt->close();

$actionsRes = $conn->query("SELECT DISTINCT action FROM audit_logs WHERE entity='session' ORDER BY action");

render_header('Session Logs');
?>
<section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-4">
      <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 text-2xl text-indigo-600 shadow-sm border border-indigo-100">📋</div>
      <div>
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Session Logs</h2>
        <p class="mt-1 text-sm text-slate-500">Login and logout history. <?= number_format($totalRows) ?> records found.</p>
      </div>
    </div>
  </div>

  <form method="get" class="mt-6 flex flex-wrap gap-3">
    <input type="text" name="search" placeholder="Search session logs…"
           class="w-full sm:w-64 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
           value="<?= htmlspecialchars($search, ENT_QUOTES) ?>">
    <select name="action" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
      <option value="">All actions</option>
      <?php while ($a = $actionsRes->fetch_assoc()): ?>
        <option value="<?= htmlspecialchars($a['action'], ENT_QUOTES) ?>" <?= $action === $a['action'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($a['action'], ENT_QUOTES) ?>
        </option>
      <?php endwhile; ?>
    </select>
    <button class="rounded-xl bg-slate-900 px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 shadow-sm">Filter</button>
    <a href="session_logs.php" class="inline-flex items-center rounded-xl border border-slate-300 bg-white px-6 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">Reset</a>
  </form>
</section>

<section class="mt-6 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-6 py-4 text-left font-semibold">Time</th>
          <th class="px-6 py-4 text-left font-semibold">User</th>
          <th class="px-6 py-4 text-left font-semibold">Action</th>
          <th class="px-6 py-4 text-left font-semibold">Details</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white">
      <?php $count = 0; while ($row = $rows->fetch_assoc()): $count++; ?>
        <tr class="hover:bg-slate-50 transition">
          <td class="px-6 py-4 whitespace-nowrap">
            <p class="text-sm font-medium text-slate-800"><?= date('M j, Y', strtotime($row['created_at'])) ?></p>
            <p class="text-xs text-slate-500"><?= date('g:i:s a', strtotime($row['created_at'])) ?></p>
          </td>
          <td class="px-6 py-4">
            <p class="text-sm font-semibold text-slate-800"><?= htmlspecialchars($row['user_name'] ?? 'System', ENT_QUOTES) ?></p>
            <p class="mt-0.5 text-xs text-slate-500"><?= htmlspecialchars($row['user_email'] ?? '', ENT_QUOTES) ?></p>
            <?php if (!empty($row['user_role'])): ?>
              <p class="mt-0.5 text-xs text-slate-400 capitalize"><?= htmlspecialchars($row['user_role'], ENT_QUOTES) ?></p>
            <?php endif; ?>
          </td>
          <td class="px-6 py-4">
            <?php
              $act = strtolower($row['action'] ?? '');
              $aBadge = str_contains($act, 'login') && !str_contains($act, 'fail')
                ? 'bg-emerald-100 text-emerald-700 border-emerald-200'
                : (str_contains($act, 'fail') || str_contains($act, 'block')
                  ? 'bg-rose-100 text-rose-700 border-rose-200'
                  : 'bg-indigo-100 text-indigo-700 border-indigo-200');
            ?>
            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold border <?= $aBadge ?>">
              <?= htmlspecialchars($row['action'] ?? '', ENT_QUOTES) ?>
            </span>
          </td>
          <td class="px-6 py-4 max-w-md">
            <?php
            $details = is_string($row['details'] ?? null) ? $row['details'] : '';
            $decoded = json_decode($details, true);
            if (is_array($decoded)):
            ?>
              <ul class="space-y-0.5">
                <?php foreach ($decoded as $key => $value): ?>
                  <?php if ($key === 'ip') continue; ?>
                  <li class="text-xs"><span class="font-semibold text-slate-700"><?= htmlspecialchars((string)$key, ENT_QUOTES) ?>:</span> <span class="text-slate-600"><?= htmlspecialchars((string)$value, ENT_QUOTES) ?></span></li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <p class="text-xs text-slate-600"><?= htmlspecialchars(substr($details, 0, 120), ENT_QUOTES) ?></p>
            <?php endif; ?>
          </td>
        </tr>
      <?php endwhile; ?>
      <?php if ($count === 0): ?>
        <tr><td colspan="4" class="px-6 py-12 text-center text-slate-400">No session records found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 bg-slate-50 px-6 py-4 text-sm text-slate-600">
    <span><?= number_format($totalRows) ?> records · page <?= $page ?> of <?= $totalPages ?></span>
    <div class="flex gap-1.5 flex-wrap">
      <?php for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
           class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-xs font-bold transition <?= $p === $page ? 'bg-slate-900 text-white shadow-sm' : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-100' ?>">
          <?= $p ?>
        </a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
</section>

<?php render_footer(); ?>
