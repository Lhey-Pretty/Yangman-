<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin', 'staff', 'cashier', 'client']);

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
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-xl font-bold text-slate-900">Session Logs</h2>
      <p class="mt-1 text-sm text-slate-500">Login and logout history. <?= number_format($totalRows) ?> records found.</p>
    </div>
  </div>

  <form method="get" class="mt-4 flex flex-wrap gap-2">
    <input type="text" name="search" placeholder="Search session logs…"
           class="w-56 rounded-lg border border-slate-300 px-3 py-2 text-sm"
           value="<?= htmlspecialchars($search, ENT_QUOTES) ?>">
    <select name="action" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
      <option value="">All actions</option>
      <?php while ($a = $actionsRes->fetch_assoc()): ?>
        <option value="<?= htmlspecialchars($a['action'], ENT_QUOTES) ?>" <?= $action === $a['action'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($a['action'], ENT_QUOTES) ?>
        </option>
      <?php endwhile; ?>
    </select>
    <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Filter</button>
    <a href="session_logs.php" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-600 hover:bg-slate-50">Reset</a>
  </form>
</section>

<section class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-4 py-3 text-left font-semibold">Time</th>
          <th class="px-4 py-3 text-left font-semibold">User</th>
          <th class="px-4 py-3 text-left font-semibold">Action</th>
          <th class="px-4 py-3 text-left font-semibold">Details</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white">
      <?php $count = 0; while ($row = $rows->fetch_assoc()): $count++; ?>
        <tr class="hover:bg-slate-50">
          <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap"><?= htmlspecialchars($row['created_at'], ENT_QUOTES) ?></td>
          <td class="px-4 py-3">
            <div class="font-medium"><?= htmlspecialchars($row['user_name'] ?? 'System', ENT_QUOTES) ?></div>
            <div class="text-xs text-slate-400"><?= htmlspecialchars($row['user_email'] ?? '', ENT_QUOTES) ?></div>
          </td>
          <td class="px-4 py-3">
            <span class="inline-flex rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700">
              <?= htmlspecialchars($row['action'] ?? '', ENT_QUOTES) ?>
            </span>
          </td>
          <td class="px-4 py-3 max-w-xs text-xs text-slate-500">
            <?php
            $details = is_string($row['details'] ?? null) ? $row['details'] : '';
            $decoded = json_decode($details, true);
            if (is_array($decoded)):
            ?>
              <ul class="space-y-0.5">
                <?php foreach ($decoded as $key => $value): ?>
                  <?php if ($key === 'ip') continue; ?>
                  <li><span class="font-medium text-slate-600"><?= htmlspecialchars((string)$key, ENT_QUOTES) ?>:</span> <?= htmlspecialchars((string)$value, ENT_QUOTES) ?></li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <span><?= htmlspecialchars(substr($details, 0, 120), ENT_QUOTES) ?></span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endwhile; ?>
      <?php if ($count === 0): ?>
        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">No session records found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
    <span><?= number_format($totalRows) ?> records · page <?= $page ?> of <?= $totalPages ?></span>
    <div class="flex gap-1 flex-wrap">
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

<?php render_footer(); ?>
