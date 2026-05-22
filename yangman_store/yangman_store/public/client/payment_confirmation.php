<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../includes/audit.php';

require_login();
require_role(['client']);

$user = ensure_valid_user_session($conn);
if (!$user) {
    header('Location: index.php?timeout=1');
    exit;
}

$userId = (int)$user['id'];
$orderId = (int)($_GET['order_id'] ?? 0);
$msg = '';
$msgType = 'success';

// Get order details
$orderStmt = $conn->prepare('SELECT * FROM orders WHERE id=? AND client_user_id=?');
$orderStmt->bind_param('ii', $orderId, $userId);
$orderStmt->execute();
$order = $orderStmt->get_result()->fetch_assoc();
$orderStmt->close();

if (!$order) {
    header('Location: my_orders.php');
    exit;
}

// Handle proof upload (for GCash)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'upload_proof') {
    if ($order['payment_method'] !== 'gcash' && $order['payment_method'] !== null) {
        $msg = 'This is not a GCash order.';
        $msgType = 'error';
    } elseif (empty($_FILES['gcash_proof']['tmp_name'])) {
        $msg = 'Please select a file to upload.';
        $msgType = 'error';
    } else {
        $uploadError = null;
        $proofPath = store_uploaded_image(
            $_FILES['gcash_proof'],
            __DIR__ . '/../uploads/gcash_proofs/',
            'uploads/gcash_proofs',
            'gcash_' . $userId . '_' . $orderId,
            ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            5 * 1024 * 1024,
            $uploadError
        );

        if (!$proofPath) {
            $msg = $uploadError ?: 'Unable to save proof.';
            $msgType = 'error';
        } else {
            $now = date('Y-m-d H:i:s');
            $upd = $conn->prepare('UPDATE orders SET gcash_proof_path=?, gcash_proof_uploaded_at=?, payment_status="partial", payment_method="gcash" WHERE id=?');
            $upd->bind_param('ssi', $proofPath, $now, $orderId);
            $upd->execute();

            write_audit_log($conn, 'GCASH_PROOF_UPLOADED', 'orders', $orderId, ['file' => basename($proofPath)]);
            $msg = '✅ Proof of payment uploaded! Staff will verify it shortly.';

            // Refresh order data
            $orderStmt = $conn->prepare('SELECT * FROM orders WHERE id=?');
            $orderStmt->bind_param('i', $orderId);
            $orderStmt->execute();
            $order = $orderStmt->get_result()->fetch_assoc();
            $orderStmt->close();
        }
    }
}

$itemsStmt = $conn->prepare('
    SELECT oi.*, p.name, p.image_url, pv.size, pv.color
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.id
    LEFT JOIN product_variants pv ON oi.variant_id = pv.id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
');
$itemsStmt->bind_param('i', $orderId);
$itemsStmt->execute();
$items = $itemsStmt->get_result();
$itemsStmt->close();

// Get GCash settings
$gcashQrImage = '';
$gcashAcctName = '';
$gcashNumber = '';

$settingsStmt = $conn->prepare('SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ("gcash_qr_image", "gcash_account_name", "gcash_number")');
$settingsStmt->execute();
$settingsResult = $settingsStmt->get_result();
while ($s = $settingsResult->fetch_assoc()) {
    if ($s['setting_key'] === 'gcash_qr_image') $gcashQrImage = $s['setting_value'] ?: '../assets/images/gcash_qr.jpg';
    if ($s['setting_key'] === 'gcash_account_name') $gcashAcctName = $s['setting_value'] ?: 'Store GCash';
    if ($s['setting_key'] === 'gcash_number') $gcashNumber = $s['setting_value'] ?? '';
}
$settingsStmt->close();

// Resolve QR image path: ensure file exists relative to this script, otherwise fallback to public assets
$qrCandidate = __DIR__ . '/' . $gcashQrImage;
if (!file_exists($qrCandidate)) {
    $fallback = __DIR__ . '/../assets/images/gcash_qr.jpg';
    if (file_exists($fallback)) {
        $gcashQrImage = '../assets/images/gcash_qr.jpg';
    } else {
        // last-resort: use a path from web root
        $gcashQrImage = '/assets/images/gcash_qr.jpg';
    }
}

render_header('Order Confirmation');
?>

<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="text-2xl font-bold text-slate-900">Order Placed Successfully! ✅</h2>
    <p class="mt-2 text-slate-600">Order Number: <span class="font-mono font-bold text-slate-900"><?= e($order['order_no']) ?></span></p>

    <?php if ($msg): ?>
        <div class="mt-4 rounded-lg border <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?> px-4 py-3 text-sm">
            <?= e($msg) ?>
        </div>
    <?php endif; ?>
</section>

<!-- Order Details -->
<section class="mt-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <h3 class="text-lg font-bold text-slate-900">Order Details</h3>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div class="rounded-lg bg-slate-50 p-3">
            <p class="text-xs text-slate-500">Total Amount</p>
            <p class="text-lg font-bold text-emerald-700">₱<?= number_format((float)$order['total_amount'], 2) ?></p>
        </div>
        <div class="rounded-lg bg-slate-50 p-3">
            <p class="text-xs text-slate-500">Payment Method</p>
            <p class="text-sm font-semibold text-slate-900"><?= $order['payment_method'] === 'gcash' ? '📱 GCash' : '💵 Cash' ?></p>
        </div>
        <div class="rounded-lg bg-slate-50 p-3">
            <p class="text-xs text-slate-500">Order Status</p>
            <p class="text-sm font-semibold text-slate-900">Pending</p>
        </div>
        <div class="rounded-lg bg-slate-50 p-3">
            <p class="text-xs text-slate-500">Payment Status</p>
            <p class="text-sm font-semibold">
                <?php
                    $paymentStatuses = [
                        'unpaid' => '⏳ Awaiting Payment',
                        'partial' => '⏳ Awaiting Verification',
                        'paid' => '✅ Paid',
                    ];
                    echo $paymentStatuses[$order['payment_status']] ?? $order['payment_status'];
                ?>
            </p>
        </div>
    </div>

    <h4 class="mt-6 font-bold text-slate-900">Items Ordered</h4>
    <div class="mt-3 rounded-lg border border-slate-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-100 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-2 text-left font-semibold">Product</th>
                    <th class="px-4 py-2 text-left font-semibold">Item</th>
                    <th class="px-4 py-2 text-center font-semibold">Size</th>
                    <th class="px-4 py-2 text-center font-semibold">Qty</th>
                    <th class="px-4 py-2 text-right font-semibold">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($item = $items->fetch_assoc()): ?>
                    <tr class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-4 py-3 w-20">
                            <?php
                                $imgSrc = '../assets/images/placeholder.png';
                                if (!empty($item['image_url'])) {
                                    $imgSrc = strpos($item['image_url'], 'http') === 0 ? $item['image_url'] : '../' . ltrim($item['image_url'], '/');
                                }
                            ?>
                            <img src="<?= e($imgSrc) ?>" alt="<?= e($item['name']) ?>" class="h-12 w-12 rounded object-cover border" onerror="this.src='../assets/images/placeholder.png'">
                        </td>
                        <td class="px-4 py-3"><?= e($item['name']) ?></td>
                        <td class="px-4 py-3 text-center"><?= e($item['selected_size'] ?: '-') ?></td>
                        <td class="px-4 py-3 text-center"><?= (int)$item['quantity'] ?></td>
                        <td class="px-4 py-3 text-right font-semibold">₱<?= number_format((float)$item['line_total'], 2) ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($order['payment_method'] === 'gcash'): ?>
    <!-- GCash Payment Section -->
    <section class="mt-5 rounded-2xl border-2 border-blue-300 bg-blue-50 p-6 shadow-sm">
        <h3 class="text-lg font-bold text-slate-900">📱 GCash Payment Instructions</h3>

        <div class="mt-4 flex flex-col gap-6 sm:flex-row">
            <!-- QR Code -->
            <div class="flex flex-col items-center gap-3 sm:w-48">
                <div class="overflow-hidden rounded-xl border-4 border-blue-500 bg-white p-3 shadow-lg">
                    <img id="gcashQrImg" src="<?= e($gcashQrImage) ?>" alt="GCash QR Code" class="h-40 w-40 object-contain">
                </div>
                <span class="rounded-full bg-blue-600 px-4 py-1 text-xs font-bold text-white">Scan to Pay</span>
                <p class="text-center text-xs text-slate-600">Amount: <span class="font-bold text-blue-700">₱<?= number_format((float)$order['total_amount'], 2) ?></span></p>
            </div>

            <!-- Payment Info -->
            <div class="flex-1">
                <div class="rounded-xl bg-white p-4 mb-4">
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-600 mb-2">GCash Account</p>
                    <p class="text-lg font-bold text-slate-900"><?= e($gcashAcctName) ?></p>
                    <?php if ($gcashNumber): ?>
                        <p class="text-sm text-slate-600 font-mono"><?= e($gcashNumber) ?></p>
                    <?php endif; ?>
                </div>

                <div class="rounded-lg bg-blue-100 border border-blue-300 p-4">
                    <h4 class="font-bold text-slate-900 mb-2">Steps:</h4>
                    <ol class="space-y-2 text-sm text-slate-700">
                        <li>1️⃣ <span class="font-semibold">Scan the QR code</span> using your GCash app</li>
                        <li>2️⃣ <span class="font-semibold">Send ₱<?= number_format((float)$order['total_amount'], 2) ?></span> to <?= e($gcashAcctName) ?></li>
                        <li>3️⃣ <span class="font-semibold">Take a screenshot</span> of the successful transaction</li>
                        <li>4️⃣ <span class="font-semibold">Upload the proof below</span></li>
                    </ol>
                </div>
            </div>
        </div>

        <!-- Proof Upload -->
        <div class="mt-6 rounded-xl border-2 border-dashed border-blue-400 bg-white p-6">
            <?php if ($order['gcash_proof_path']): ?>
                <!-- Proof Already Uploaded -->
                <div class="text-center">
                    <p class="text-sm font-bold text-emerald-700 mb-3">✅ Proof of Payment Uploaded</p>
                    <a href="<?= e($order['gcash_proof_path']) ?>" target="_blank" class="inline-block">
                        <img src="<?= e($order['gcash_proof_path']) ?>" alt="Payment Proof" class="h-32 rounded-lg border-2 border-emerald-300 shadow hover:opacity-80 transition cursor-pointer">
                    </a>
                    <p class="mt-2 text-xs text-slate-500">Uploaded: <?= e(date('M d, Y H:i', strtotime($order['gcash_proof_uploaded_at']))) ?></p>

                    <?php if ($order['payment_status'] === 'partial'): ?>
                        <details class="mt-4 text-left">
                            <summary class="text-sm text-blue-600 cursor-pointer hover:underline font-semibold">Replace proof</summary>
                            <form method="post" enctype="multipart/form-data" class="mt-3 space-y-3">
                                <input type="hidden" name="action" value="upload_proof">
                                <input type="file" name="gcash_proof" accept="image/*" required class="block w-full text-sm text-slate-600 file:rounded-lg file:border-0 file:bg-blue-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-blue-700">
                                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition">📤 Upload New Proof</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <!-- Upload Form -->
                <form method="post" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="action" value="upload_proof">
                    <div>
                        <label class="block text-sm font-bold text-slate-900 mb-2">📸 Upload Screenshot of Payment</label>
                        <p class="text-xs text-slate-600 mb-3">Upload a clear screenshot showing the successful GCash transaction. Accepted formats: JPG, PNG, WebP, GIF</p>
                        <input id="gcashProofInput" type="file" name="gcash_proof" accept="image/*" required class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-blue-700">
                    </div>
                    <button id="gcashProofSubmit" type="submit" class="w-full rounded-lg bg-emerald-600 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-700 transition">✅ Upload Proof & Submit</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
<?php else: ?>
    <!-- Cash Payment Info -->
    <section class="mt-5 rounded-2xl border-2 border-amber-300 bg-amber-50 p-6 shadow-sm">
        <h3 class="text-lg font-bold text-slate-900">💵 Cash Payment</h3>
        <p class="mt-3 text-sm text-slate-700">Please prepare the amount <span class="font-bold text-amber-900">₱<?= number_format((float)$order['total_amount'], 2) ?></span> to be paid upon delivery or pickup.</p>
        <div class="mt-4 rounded-lg bg-white p-4 border border-amber-200">
            <p class="text-xs text-slate-500">Your order has been created and is awaiting processing.</p>
        </div>
    </section>
<?php endif; ?>

<?php if ($order['payment_method'] === 'gcash'): ?>
    <script>
        (function(){
            const qr = document.getElementById('gcashQrImg');
            const fileInputs = Array.from(document.querySelectorAll('input[type=file][name="gcash_proof"]'));

            // Helper to disable/enable related submit buttons for each input
            function setFormControlsEnabled(enabled) {
                fileInputs.forEach(i => {
                    i.disabled = !enabled;
                    const form = i.closest('form');
                    if (form) {
                        const submit = form.querySelector('button[type=submit], input[type=submit]');
                        if (submit) submit.disabled = !enabled;
                    }
                });
            }

            // Disable file inputs and submit initially if no proof uploaded
            if (!<?= $order['gcash_proof_path'] ? 'true' : 'false' ?>) {
                setFormControlsEnabled(false);
            }

            // When QR image loads successfully, enable controls
            if (qr) {
                if (qr.complete) {
                    setFormControlsEnabled(true);
                } else {
                    qr.addEventListener('load', function(){ setFormControlsEnabled(true); });
                    qr.addEventListener('error', function(){ /* keep disabled if QR not available */ });
                }
            }
        })();
    </script>
<?php endif; ?>

<!-- Next Steps -->
<section class="mt-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <h3 class="font-bold text-slate-900">What's Next?</h3>
    <ol class="mt-3 space-y-2 text-sm text-slate-700">
        <li>✓ Order created: <span class="font-semibold"><?= e($order['order_no']) ?></span></li>
        <?php if ($order['payment_method'] === 'gcash'): ?>
            <li><?= $order['payment_status'] === 'partial' ? '✓' : '○' ?> <span class="font-semibold">Payment proof uploaded</span> — awaiting staff verification</li>
            <li>○ Staff approves payment — order moves to processing</li>
        <?php else: ?>
            <li>○ Staff receives order and marks as approved</li>
        <?php endif; ?>
        <li>○ Staff produces your order</li>
        <li>○ Your order is ready for pickup/delivery</li>
        <li>○ Order completed</li>
    </ol>
    <div class="mt-4 flex gap-2">
        <a href="my_orders.php" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold !text-white hover:bg-slate-700 transition">📋 View My Orders</a>
        <a href="shop.php" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">🛍️ Continue Shopping</a>
    </div>
</section>

<?php render_footer();
