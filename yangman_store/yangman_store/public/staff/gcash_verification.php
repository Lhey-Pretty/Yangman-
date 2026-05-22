<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/audit.php';

require_login();
require_role(['admin', 'super_admin', 'cashier']);

$user = ensure_valid_user_session($conn);
if (!$user) {
    header('Location: ../../auth/login.php');
    exit;
}

$msg = '';
$msgType = 'success';

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $msg = 'Invalid request token. Please refresh and try again.';
        $msgType = 'error';
    } else {
    $action = $_POST['action'] ?? '';
    $orderId = (int)($_POST['order_id'] ?? 0);

    if ($action === 'approve_payment') {
        $upd = $conn->prepare('UPDATE orders SET payment_status="paid" WHERE id=? AND payment_method="gcash" AND payment_status="partial"');
        $upd->bind_param('i', $orderId);
        if ($upd->execute() && $upd->affected_rows > 0) {
            $upd->close();
            // Get order for audit
            $chk = $conn->prepare('SELECT order_no FROM orders WHERE id=?');
            $chk->bind_param('i', $orderId);
            $chk->execute();
            $o = $chk->get_result()->fetch_assoc();
            $chk->close();
            write_audit_log($conn, 'GCASH_PAYMENT_APPROVED', 'orders', $orderId, ['by' => $user['email']]);
            $msg = '✅ GCash payment approved for ' . $o['order_no'];
        } else {
            $msg = 'Could not approve payment. Order may not exist or not pending verification.';
            $msgType = 'error';
        }
    } elseif ($action === 'reject_payment') {
        $reason = $_POST['reason'] ?? '';
        $upd = $conn->prepare('UPDATE orders SET payment_status="unpaid" WHERE id=? AND payment_method="gcash"');
        $upd->bind_param('i', $orderId);
        if ($upd->execute()) {
            $upd->close();
            $chk = $conn->prepare('SELECT order_no FROM orders WHERE id=?');
            $chk->bind_param('i', $orderId);
            $chk->execute();
            $o = $chk->get_result()->fetch_assoc();
            $chk->close();
            write_audit_log($conn, 'GCASH_PAYMENT_REJECTED', 'orders', $orderId, ['reason' => $reason, 'by' => $user['email']]);
            $msg = '⚠️ GCash payment rejected for ' . $o['order_no'] . '. Customer will be notified to resubmit.';
        } else {
            $msg = 'Could not reject payment.';
            $msgType = 'error';
        }
    }
    } // end verify_csrf else
}

// Get pending GCash payments
$filter = $_GET['filter'] ?? 'pending'; // pending, all
$query = 'SELECT o.id, o.order_no, o.client_user_id, o.total_amount, o.gcash_proof_path, o.gcash_proof_uploaded_at, o.payment_status, o.created_at, u.full_name as client_name, u.email as client_email, b.name as branch_name FROM orders o
    LEFT JOIN users u ON o.client_user_id = u.id
    LEFT JOIN branches b ON o.branch_id = b.id
    WHERE o.payment_method="gcash" AND o.deleted_at IS NULL';

if ($filter === 'pending') {
    $query .= ' AND o.payment_status="partial"';
}

$query .= ' ORDER BY o.gcash_proof_uploaded_at DESC LIMIT 50';

$result = $conn->query($query);

render_header('GCash Payment Verification');
?>

<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="text-2xl font-bold text-slate-900">💳 GCash Payment Verification</h2>
    <p class="mt-1 text-slate-600">Review and approve GCash payment proofs from customers</p>

    <?php if ($msg): ?>
        <div class="mt-4 rounded-lg border <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?> px-4 py-3 text-sm">
            <?= e($msg) ?>
        </div>
    <?php endif; ?>

    <div class="mt-4 flex gap-2">
        <a href="?filter=pending" class="rounded-lg <?= $filter === 'pending' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?> px-4 py-2 text-sm font-semibold transition">
            ⏳ Pending Verification
        </a>
        <a href="?filter=all" class="rounded-lg <?= $filter === 'all' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?> px-4 py-2 text-sm font-semibold transition">
            📋 All GCash Orders
        </a>
    </div>
</section>

<?php if ($result->num_rows === 0): ?>
    <section class="mt-5 rounded-2xl border border-slate-200 bg-white p-8 text-center text-slate-500">
        No GCash payments to review right now.
    </section>
<?php else: ?>
    <section class="mt-5 space-y-4">
        <?php while ($order = $result->fetch_assoc()): ?>
            <div class="rounded-2xl border <?= $order['payment_status'] === 'partial' ? 'border-amber-300 ring-2 ring-amber-200' : 'border-slate-200' ?> bg-white shadow-sm overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-b border-slate-100">
                    <div>
                        <span class="font-mono font-bold text-slate-900"><?= e($order['order_no']) ?></span>
                        <span class="ml-2 text-xs text-slate-500"><?= e($order['branch_name'] ?? 'Unknown') ?></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $order['payment_status'] === 'partial' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?>">
                            <?= $order['payment_status'] === 'partial' ? '⏳ Awaiting Review' : '✅ Approved' ?>
                        </span>
                    </div>
                </div>

                <div class="px-6 py-4 grid gap-6 sm:grid-cols-2">
                    <!-- Order Info -->
                    <div>
                        <p class="text-xs text-slate-500 mb-1">Customer</p>
                        <p class="font-semibold text-slate-900"><?= e($order['client_name'] ?? 'Unknown') ?></p>
                        <p class="text-xs text-slate-600"><?= e($order['client_email'] ?? '') ?></p>

                        <p class="text-xs text-slate-500 mt-3 mb-1">Amount</p>
                        <p class="text-lg font-bold text-emerald-700">₱<?= number_format((float)$order['total_amount'], 2) ?></p>

                        <p class="text-xs text-slate-500 mt-3 mb-1">Proof Uploaded</p>
                        <p class="text-xs text-slate-700"><?= date('M d, Y H:i', strtotime($order['gcash_proof_uploaded_at'])) ?></p>
                    </div>

                    <!-- Proof Preview -->
                    <div>
                        <p class="text-xs text-slate-500 mb-2">Payment Proof</p>
                        <a href="<?= e($order['gcash_proof_path']) ?>" target="_blank" class="inline-block">
                            <img src="<?= e($order['gcash_proof_path']) ?>" alt="Payment Proof" class="h-32 rounded-lg border-2 border-slate-200 shadow hover:opacity-80 transition cursor-pointer">
                        </a>
                        <p class="mt-2 text-xs text-slate-600">
                            <a href="<?= e($order['gcash_proof_path']) ?>" target="_blank" class="text-blue-600 hover:underline">View full size →</a>
                        </p>
                    </div>
                </div>

                <?php if ($order['payment_status'] === 'partial'): ?>
                    <!-- Action Buttons -->
                    <div class="px-6 py-4 border-t border-slate-100 flex flex-wrap gap-3">
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="approve_payment">
                            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                            <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 transition">
                                ✅ Approve Payment
                            </button>
                        </form>

                        <details class="inline-block">
                            <summary class="rounded-lg bg-rose-100 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-200 cursor-pointer transition">
                                ❌ Reject
                            </summary>
                            <form method="post" class="mt-2 rounded-lg bg-rose-50 border border-rose-200 p-4 space-y-3">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reject_payment">
                                <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                <div>
                                    <label class="text-xs font-semibold text-slate-700">Reason (optional)</label>
                                    <textarea name="reason" class="w-full mt-1 rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-700 placeholder-slate-400" placeholder="e.g., Amount doesn't match, proof unclear, etc." rows="2"></textarea>
                                </div>
                                <button type="submit" class="w-full rounded-lg bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700 transition">
                                    Reject Payment
                                </button>
                            </form>
                        </details>
                    </div>
                <?php endif; ?>
            </div>
        <?php endwhile; ?>
    </section>
<?php endif; ?>

<?php render_footer();
