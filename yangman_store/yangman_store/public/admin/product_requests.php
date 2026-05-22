<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin']);

$user = current_user();
$isSuperAdmin = has_role(['super_admin']);

// Helper function: Convert action names to human-readable format
function format_action(string $action): string {
    $actions = [
        'create_variant' => 'Create Variant',
        'delete_variant' => 'Delete Variant',
        'update_variant' => 'Update Variant',
        'delete_product' => 'Delete Product',
        'update_product' => 'Update Product',
    ];
    return $actions[$action] ?? ucfirst(str_replace('_', ' ', $action));
}

// Helper function: Format payload JSON to human-readable text
function format_payload(string $payloadJson): string {
    $payload = $payloadJson ? json_decode($payloadJson, true) : [];
    if (!is_array($payload) || empty($payload)) {
        return 'No changes';
    }
    
    $parts = [];
    
    // For product updates
    if (isset($payload['name'])) {
        $parts[] = 'Name: ' . htmlspecialchars($payload['name']);
    }
    if (isset($payload['description'])) {
        $desc = htmlspecialchars($payload['description']);
        if (strlen($desc) > 50) {
            $desc = substr($desc, 0, 47) . '...';
        }
        $parts[] = 'Description: ' . $desc;
    }
    if (isset($payload['image_url'])) {
        $parts[] = 'Image updated';
    }
    if (isset($payload['category_id'])) {
        $parts[] = 'Category ID: ' . $payload['category_id'];
    }
    
    // For variant operations
    if (isset($payload['size'])) {
        $parts[] = 'Size: ' . htmlspecialchars($payload['size']);
    }
    if (isset($payload['color'])) {
        $parts[] = 'Color: ' . htmlspecialchars($payload['color']);
    }
    if (isset($payload['extra_price'])) {
        $parts[] = 'Extra Price: ₱' . number_format((float)$payload['extra_price'], 2);
    }
    
    return !empty($parts) ? implode(' • ', $parts) : 'No changes';
}

$msg = '';
$msgType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reqId = (int)($_POST['request_id'] ?? 0);
    if ($reqId <= 0) {
        $msg = 'Invalid request id.';
        $msgType = 'error';
    } else {
        $sel = $conn->prepare('SELECT * FROM product_change_requests WHERE id = ? LIMIT 1');
        $sel->bind_param('i', $reqId);
        $sel->execute();
        $row = $sel->get_result()->fetch_assoc();
        $sel->close();
        if (!$row) {
            $msg = 'Request not found.';
            $msgType = 'error';
        } elseif ($row['status'] !== 'pending') {
            $msg = 'Request already processed.';
            $msgType = 'error';
        } else {
            // Process approve/reject
            if ($action === 'approve') {
                $conn->begin_transaction();
                $ok = true;
                $payload = $row['payload'] ? json_decode($row['payload'], true) : [];
                try {
                    switch ($row['action']) {
                        case 'create_variant':
                            $pstmt = $conn->prepare('INSERT INTO product_variants (product_id, size, color, extra_price) VALUES (?,?,?,?)');
                            $pstmt->bind_param('issd', $payload['product_id'], $payload['size'], $payload['color'], $payload['extra_price']);
                            $pstmt->execute();
                            write_audit_log($conn, 'APPROVE_CREATE_VARIANT', 'product_change_requests', $reqId, $payload);
                            $pstmt->close();
                            break;
                        case 'delete_variant':
                            if (!empty($payload['variant_id'])) {
                                $d = $conn->prepare('DELETE FROM product_variants WHERE id=? LIMIT 1');
                                $d->bind_param('i', $payload['variant_id']);
                                $d->execute();
                                $d->close();
                                write_audit_log($conn, 'APPROVE_DELETE_VARIANT', 'product_change_requests', $reqId, $payload);
                            }
                            break;
                        case 'update_variant':
                            if (!empty($payload['variant_id'])) {
                                $u = $conn->prepare('UPDATE product_variants SET size=?, color=?, extra_price=? WHERE id=? LIMIT 1');
                                $u->bind_param('ssdi', $payload['size'], $payload['color'], $payload['extra_price'], $payload['variant_id']);
                                $u->execute();
                                $u->close();
                                write_audit_log($conn, 'APPROVE_UPDATE_VARIANT', 'product_change_requests', $reqId, $payload);
                            }
                            break;
                        case 'delete_product':
                            if (!empty($payload['product_id'])) {
                                $stmt = $conn->prepare('UPDATE products SET deleted_at = NOW(), is_active = 0 WHERE id = ? LIMIT 1');
                                $stmt->bind_param('i', $payload['product_id']);
                                $stmt->execute();
                                $stmt->close();
                                write_audit_log($conn, 'APPROVE_DELETE_PRODUCT', 'product_change_requests', $reqId, $payload);
                            }
                            break;
                        case 'update_product':
                            if (!empty($payload['product_id'])) {
                                $pid = (int)$payload['product_id'];
                                $fields = [];
                                $types = '';
                                $values = [];
                                if (isset($payload['name'])) { $fields[] = 'product_name = ?'; $types .= 's'; $values[] = $payload['name']; }
                                if (isset($payload['description'])) { $fields[] = 'description = ?'; $types .= 's'; $values[] = $payload['description']; }
                                if (isset($payload['image_url'])) { $fields[] = 'image_url = ?'; $types .= 's'; $values[] = $payload['image_url']; }
                                if (isset($payload['category_id'])) { $fields[] = 'category_id = ?'; $types .= 'i'; $values[] = (int)$payload['category_id']; }
                                if (!empty($fields)) {
                                    $sql = 'UPDATE products SET ' . implode(', ', $fields) . ' WHERE id = ? LIMIT 1';
                                    $types .= 'i';
                                    $values[] = $pid;
                                    $stmt = $conn->prepare($sql);
                                    $stmt->bind_param($types, ...$values);
                                    $stmt->execute();
                                    $stmt->close();
                                    write_audit_log($conn, 'APPROVE_UPDATE_PRODUCT', 'product_change_requests', $reqId, $payload);
                                }
                            }
                            break;
                        default:
                            // unknown action - mark as error
                            $ok = false;
                            break;
                    }
                    if ($ok) {
                        $u2 = $conn->prepare('UPDATE product_change_requests SET status = "approved", processed_by = ?, processed_at = NOW() WHERE id = ? LIMIT 1');
                        $u2->bind_param('ii', $user['id'], $reqId);
                        $u2->execute();
                        $u2->close();
                        $conn->commit();
                        $msg = 'Request approved and applied.';
                        $msgType = 'success';
                    } else {
                        $conn->rollback();
                        $msg = 'Failed to apply request.';
                        $msgType = 'error';
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $msg = 'Error applying request: ' . $e->getMessage();
                    $msgType = 'error';
                }
            } elseif ($action === 'reject') {
                $stmt = $conn->prepare('UPDATE product_change_requests SET status = "rejected", processed_by = ?, processed_at = NOW() WHERE id = ? LIMIT 1');
                $stmt->bind_param('ii', $user['id'], $reqId);
                if ($stmt->execute()) {
                    write_audit_log($conn, 'REJECT_PRODUCT_CHANGE', 'product_change_requests', $reqId, ['rejected_by' => $user['id']]);
                    $msg = 'Request rejected.';
                    $msgType = 'success';
                } else {
                    $msg = 'Failed to reject request.';
                    $msgType = 'error';
                }
                $stmt->close();
            }
        }
    }
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;

$totalReq = (int)($conn->query('SELECT COUNT(*) c FROM product_change_requests')->fetch_assoc()['c'] ?? 0);
$totalPages = max(1, (int)ceil($totalReq / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$sql = "SELECT pcr.*, u.full_name AS requester_name FROM product_change_requests pcr LEFT JOIN users u ON u.id = pcr.requested_by";
$sql .= ' ORDER BY pcr.created_at DESC LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset;
$rows = $conn->query($sql);

render_header('Pending Approvals');
?>

<?php if ($msg): ?>
<div class="mb-4 rounded-lg border px-4 py-3 text-sm font-medium <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?>">
  <?= e($msg) ?>
</div>
<?php endif; ?>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-4 py-3 text-left font-semibold">#</th>
          <th class="px-4 py-3 text-left font-semibold">Request Type</th>
          <th class="px-4 py-3 text-left font-semibold">Requester</th>
          <th class="px-4 py-3 text-left font-semibold">Changes</th>
          <th class="px-4 py-3 text-left font-semibold">Requested</th>
          <th class="px-4 py-3 text-left font-semibold">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
        <?php while ($r = $rows->fetch_assoc()): ?>
        <tr class="hover:bg-slate-50">
          <td class="px-4 py-3"><?= (int)$r['id'] ?></td>
          <td class="px-4 py-3">
            <div class="font-medium text-slate-900"><?= e(format_action($r['action'])) ?></div>
            <div class="text-xs text-slate-500 mt-1">
              <?php 
                $statusColors = [
                  'pending' => 'bg-amber-50 text-amber-700 border-amber-200',
                  'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                  'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
                ];
                $color = $statusColors[$r['status']] ?? 'bg-slate-50 text-slate-700 border-slate-200';
              ?>
              <span class="inline-block px-2 py-1 rounded border text-xs font-medium <?= $color ?>">
                <?= ucfirst($r['status']) ?>
              </span>
            </div>
          </td>
          <td class="px-4 py-3">
            <div class="font-medium text-slate-900"><?= e($r['requester_name'] ?? 'Unknown') ?></div>
            <div class="text-xs text-slate-500"><?= e($r['requested_by_role'] ?? '') ?></div>
          </td>
          <td class="px-4 py-3">
            <div class="text-sm text-slate-700 max-w-sm"><?= format_payload($r['payload']) ?></div>
          </td>
          <td class="px-4 py-3 text-xs text-slate-500"><?= e($r['created_at']) ?></td>
          <td class="px-4 py-3">
            <?php if ($isSuperAdmin): ?>
              <?php if ($r['status'] === 'pending'): ?>
              <div class="flex gap-2">
                <form method="post" style="display:inline-block" onsubmit="return confirm('Approve this request?')">
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                  <button class="rounded-lg bg-emerald-600 text-white px-3 py-1.5 text-xs font-medium hover:bg-emerald-700 transition">✓ Approve</button>
                </form>
                <form method="post" style="display:inline-block" onsubmit="return confirm('Reject this request?')">
                  <input type="hidden" name="action" value="reject">
                  <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                  <button class="rounded-lg bg-rose-600 text-white px-3 py-1.5 text-xs font-medium hover:bg-rose-700 transition">✕ Reject</button>
                </form>
              </div>
              <?php else: ?>
              <div class="text-xs text-slate-500">
                <div>Processed at</div>
                <div class="font-medium"><?= date('M d, Y', strtotime($r['processed_at'] ?? 'now')) ?></div>
              </div>
              <?php endif; ?>
            <?php else: ?>
              <div class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded px-2 py-1 text-center">
                Awaiting super_admin approval
              </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="mt-4 flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
    <span><?= number_format($totalReq) ?> requests · page <?= $page ?> of <?= $totalPages ?></span>
    <div class="flex flex-wrap gap-1">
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

