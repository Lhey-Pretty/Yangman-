<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'admin']);

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;

$severity = $_GET['severity'] ?? 'all';
$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-d');
$resolved = $_GET['resolved']  ?? 'all';

// Validate date format to prevent injection
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) $fromDate = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate))   $toDate   = date('Y-m-d');

// Whitelist severity values
$allowedSeverities = ['info', 'warning', 'error', 'critical'];

// Build parameterized WHERE clause
$whereParts = ['DATE(created_at) BETWEEN ? AND ?'];
$params     = [$fromDate, $toDate];
$types      = 'ss';

if ($severity !== 'all' && in_array($severity, $allowedSeverities, true)) {
    $whereParts[] = 'severity = ?';
    $params[]     = $severity;
    $types       .= 's';
}

if ($resolved === '1') {
    $whereParts[] = 'resolved = 1';
} elseif ($resolved === '0') {
    $whereParts[] = 'resolved = 0';
}

$whereSql = implode(' AND ', $whereParts);

// Handle POST actions before any output
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        // CSRF failure — redirect silently
        header('Location: error_logs.php');
        exit;
    }
    $action  = $_POST['action']   ?? '';
    $errorId = (int)($_POST['error_id'] ?? 0);

    if ($errorId > 0) {
        if ($action === 'mark_resolved') {
            $stmt = $conn->prepare('UPDATE error_logs SET resolved=1 WHERE id=?');
            $stmt->bind_param('i', $errorId);
            $stmt->execute();
            $stmt->close();
        } elseif ($action === 'mark_unresolved') {
            $stmt = $conn->prepare('UPDATE error_logs SET resolved=0 WHERE id=?');
            $stmt->bind_param('i', $errorId);
            $stmt->execute();
            $stmt->close();
        } elseif ($action === 'delete_error') {
            $stmt = $conn->prepare('DELETE FROM error_logs WHERE id=?');
            $stmt->bind_param('i', $errorId);
            $stmt->execute();
            $stmt->close();
        }
    }
    header('Location: error_logs.php');
    exit;
}

$countStmt = $conn->prepare("SELECT COUNT(*) c FROM error_logs WHERE {$whereSql}");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$rowParams = array_merge($params, [$perPage, $offset]);
$rowTypes  = $types . 'ii';
$rowStmt   = $conn->prepare(
    "SELECT id, error_type, error_message, severity, user_id, ip_address, created_at, resolved
     FROM error_logs WHERE {$whereSql} ORDER BY created_at DESC LIMIT ? OFFSET ?"
);
$rowStmt->bind_param($rowTypes, ...$rowParams);
$rowStmt->execute();
$result = $rowStmt->get_result();

render_header('Error Logs');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="text-xl font-bold text-slate-900">System Error Logs</h2>
    <p class="mt-1 text-sm text-slate-500">Monitor system errors and issues. <?= number_format($totalRows) ?> records found.</p>

    <form method="get" class="mt-4 grid gap-3 sm:grid-cols-5">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="date" name="from_date" value="<?= e($fromDate) ?>">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" type="date" name="to_date" value="<?= e($toDate) ?>">
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="severity">
            <option value="all">All Severities</option>
            <option value="info" <?= $severity === 'info' ? 'selected' : '' ?>>Info</option>
            <option value="warning" <?= $severity === 'warning' ? 'selected' : '' ?>>Warning</option>
            <option value="error" <?= $severity === 'error' ? 'selected' : '' ?>>Error</option>
            <option value="critical" <?= $severity === 'critical' ? 'selected' : '' ?>>Critical</option>
        </select>
        <select class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="resolved">
            <option value="all">All Status</option>
            <option value="0" <?= $resolved === '0' ? 'selected' : '' ?>>Unresolved</option>
            <option value="1" <?= $resolved === '1' ? 'selected' : '' ?>>Resolved</option>
        </select>
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Filter</button>
    </form>

    <div class="mt-4 text-sm text-slate-500">
        Showing <?= $totalRows > 0 ? (($offset + 1) . '-' . min($offset + $perPage, $totalRows)) : '0' ?> of <?= number_format($totalRows) ?> record(s)
    </div>

    <div class="mt-6 overflow-x-auto rounded-lg border border-slate-200">
        <table class="w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-100">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold">Time</th>
                    <th class="px-4 py-3 text-left font-semibold">Type</th>
                    <th class="px-4 py-3 text-left font-semibold">Severity</th>
                    <th class="px-4 py-3 text-left font-semibold">Message</th>
                    <th class="px-4 py-3 text-left font-semibold">User / IP</th>
                    <th class="px-4 py-3 text-left font-semibold">Status</th>
                    <th class="px-4 py-3 text-left font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                <?php while ($log = $result->fetch_assoc()): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 text-xs"><?= e(substr($log['created_at'], 0, 19)) ?></td>
                        <td class="px-4 py-3 text-xs"><?= e($log['error_type']) ?></td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-1 text-xs font-semibold
                                <?php
                                    switch ($log['severity']) {
                                        case 'info': echo 'bg-blue-100 text-blue-800'; break;
                                        case 'warning': echo 'bg-yellow-100 text-yellow-800'; break;
                                        case 'error': echo 'bg-red-100 text-red-800'; break;
                                        case 'critical': echo 'bg-red-200 text-red-900'; break;
                                        default: echo 'bg-gray-100 text-gray-800';
                                    }
                                ?>
                            "><?= e($log['severity']) ?></span>
                        </td>
                        <td class="px-4 py-3 max-w-xs truncate text-xs"><?= e(substr($log['error_message'], 0, 100)) ?></td>
                        <td class="px-4 py-3 text-xs"><?= $log['user_id'] ? e($log['user_id']) : e($log['ip_address']) ?></td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold
                                <?= (int)$log['resolved'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>
                            "><?= (int)$log['resolved'] === 1 ? 'Resolved' : 'Unresolved' ?></span>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="error_id" value="<?= (int)$log['id'] ?>">
                                <?php if ((int)$log['resolved'] === 0): ?>
                                    <button type="submit" name="action" value="mark_resolved" class="text-blue-600 hover:underline">Mark Resolved</button>
                                <?php else: ?>
                                    <button type="submit" name="action" value="mark_unresolved" class="text-blue-600 hover:underline">Mark Unresolved</button>
                                <?php endif; ?>
                            </form>
                            <form method="post" class="inline" onsubmit="return confirm('Delete this error log?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="error_id" value="<?= (int)$log['id'] ?>">
                                <button type="submit" name="action" value="delete_error" class="ml-2 text-red-600 hover:underline">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="mt-4 flex items-center justify-between border-t border-slate-200 pt-4 text-sm text-slate-600">
        <span>Page <?= $page ?> of <?= $totalPages ?></span>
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
<?php render_footer();
