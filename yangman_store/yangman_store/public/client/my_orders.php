<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../controllers/OrderController.php';
require_login();
require_role(['client']);

$user = ensure_valid_user_session($conn);
if (!$user) {
  header('Location: index.php?timeout=1');
  exit;
}

$context = order_page_context($conn, $user);
extract($context);

// $orders is now a plain array (already fetched in controller)
$ordersList = $orders;

$qrCandidate = __DIR__ . '/' . ($gcashQrImage ?? '../assets/images/gcash_qr.jpg');
if (!file_exists($qrCandidate)) {
  $fallback = __DIR__ . '/../assets/images/gcash_qr.jpg';
  if (file_exists($fallback)) {
    $gcashQrImage = '../assets/images/gcash_qr.jpg';
  } else {
    $gcashQrImage = '/assets/images/gcash_qr.jpg';
  }
}

$userId = (int)$user['id'];

function client_order_status_label(string $status): string {
  $labels = [
    'pending'          => 'Pending',
    'approved'         => 'Confirmed',
    'processing'       => 'In Production',
    'ready_for_pickup' => 'Ready for Pickup',
    'completed'        => 'Completed',
    'cancelled'        => 'Cancelled',
  ];
  return $labels[$status] ?? ucwords(str_replace('_', ' ', $status));
}

render_header('My Orders');
?>

<style>
  .order-card { transition: box-shadow 0.15s; }
  .order-card:hover { box-shadow: 0 4px 24px 0 rgba(0,0,0,0.10); }
  .status-step { position: relative; }
  .status-step:not(:last-child)::after {
    content: '';
    position: absolute;
    top: 11px;
    left: calc(50% + 12px);
    width: calc(100% - 24px);
    height: 2px;
    background: #e2e8f0;
  }
  .status-step.done:not(:last-child)::after { background: #10b981; }
</style>

<!-- Page Header -->
<div class="mb-5">
  <h2 class="text-2xl font-bold text-slate-900">My Orders</h2>
  <p class="mt-1 text-sm text-slate-500">Track your orders and manage payments.</p>
</div>

<!-- Search Bar -->
<div class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
  <form method="get" class="flex flex-wrap items-center gap-2">
    <div class="relative flex-1 min-w-[200px]">
      <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
      <input class="w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 py-2.5 text-sm focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200"
             type="search" name="q"
             value="<?= e($search ?? '') ?>"
             placeholder="Search order number, status…">
    </div>
    <button class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-700 transition-colors" type="submit">Search</button>
    <?php if (!empty($search)): ?>
      <a href="my_orders.php" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm text-slate-500 hover:bg-slate-50 transition-colors">Clear</a>
    <?php endif; ?>
    <span class="ml-auto text-sm text-slate-400"><?= number_format($orderPagination['total']) ?> order(s)</span>
  </form>
</div>

<?php if ($msg): ?>
  <div class="mb-4 rounded-xl border <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?> px-4 py-3 text-sm font-medium">
    <?= e($msg) ?>
  </div>
<?php endif; ?>

<!-- GCash Highlight Banner -->
<?php if ($highlightOrder && $highlightOrder['payment_method'] === 'gcash' && !in_array($highlightOrder['payment_status'], ['paid']) && !in_array($highlightOrder['status'], ['completed','cancelled'])): ?>
  <div class="mb-5 rounded-2xl border-2 border-blue-300 bg-gradient-to-r from-blue-50 to-indigo-50 p-5 shadow-sm">
    <div class="flex flex-wrap gap-5 items-start">
      <div class="flex items-center gap-4">
        <div class="rounded-2xl border-4 border-blue-400 bg-white p-2 shadow">
          <img src="<?= e($gcashQrImage) ?>" alt="GCash QR" class="h-32 w-32 object-contain">
        </div>
        <div>
          <p class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-1">GCash Payment</p>
          <p class="text-base font-bold text-slate-900"><?= e($gcashAcctName) ?></p>
          <?php if ($gcashNumber): ?>
            <p class="text-sm text-slate-600"><?= e($gcashNumber) ?></p>
          <?php endif; ?>
          <p class="mt-2 text-sm text-slate-500">Amount due: <span class="font-bold text-blue-700 text-base">₱<?= number_format((float)$highlightOrder['total_amount'],2) ?></span></p>
          <p class="mt-1 text-xs text-slate-400">Scan QR or send to the number above, then upload your proof.</p>
        </div>
      </div>
      <div class="sm:ml-auto flex flex-col justify-center">
        <a href="payment_confirmation.php?order_id=<?= (int)$highlightOrder['id'] ?>"
           class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white hover:bg-blue-700 transition-colors shadow">
          <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
          Upload Proof for <?= e($highlightOrder['order_no']) ?>
        </a>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Empty State -->
<?php if (!$ordersList): ?>
  <div class="rounded-2xl border border-slate-200 bg-white p-16 text-center shadow-sm">
    <svg class="mx-auto h-16 w-16 text-slate-200 mb-4" fill="none" stroke="currentColor" stroke-width="1.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
    <p class="text-slate-500 font-medium">No orders yet.</p>
    <a href="shop.php" class="mt-3 inline-block rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-700 transition-colors">Browse Shop</a>
  </div>
<?php endif; ?>

<!-- Orders List -->
<div class="space-y-4">
<?php foreach ($ordersList as $r): ?>
  <?php
    $isGcash    = $r['payment_method'] === 'gcash';
    $needsProof = $isGcash && empty($r['gcash_proof_path']) && !in_array($r['status'], ['completed','cancelled']);
    $hasProof   = $isGcash && !empty($r['gcash_proof_path']);
    $canPayOnline = in_array($r['payment_status'], ['unpaid','partial']) && !in_array($r['status'], ['completed','cancelled']) && $r['total_amount'] > 0;
    $showPaymentPrompt = $isGcash || ($r['order_type'] === 'customized' && $canPayOnline);

    // Status config
    $statusConfig = [
      'pending'          => ['label' => 'Pending',          'color' => 'bg-amber-100 text-amber-800',   'icon' => '🕐'],
      'approved'         => ['label' => 'Confirmed',        'color' => 'bg-blue-100 text-blue-800',     'icon' => '✅'],
      'processing'       => ['label' => 'In Production',    'color' => 'bg-indigo-100 text-indigo-800', 'icon' => '⚙️'],
      'ready_for_pickup' => ['label' => 'Ready for Pickup', 'color' => 'bg-teal-100 text-teal-800',     'icon' => '📦'],
      'completed'        => ['label' => 'Completed',        'color' => 'bg-emerald-100 text-emerald-800','icon' => '🎉'],
      'cancelled'        => ['label' => 'Cancelled',        'color' => 'bg-rose-100 text-rose-800',     'icon' => '✕'],
    ];
    $payConfig = [
      'unpaid'   => ['label' => 'Unpaid',   'color' => 'bg-rose-100 text-rose-700'],
      'partial'  => ['label' => 'Partial',  'color' => 'bg-amber-100 text-amber-700'],
      'paid'     => ['label' => 'Paid',     'color' => 'bg-emerald-100 text-emerald-700'],
      'refunded' => ['label' => 'Refunded', 'color' => 'bg-slate-100 text-slate-600'],
    ];
    $sc  = $statusConfig[$r['status']] ?? ['label' => ucwords(str_replace('_',' ',$r['status'])), 'color' => 'bg-slate-100 text-slate-700', 'icon' => '•'];
    $pc  = $payConfig[$r['payment_status']] ?? ['label' => ucfirst($r['payment_status']), 'color' => 'bg-slate-100 text-slate-600'];

    // Progress steps (skip for cancelled)
    $steps = ['pending','approved','processing','ready_for_pickup','completed'];
    $currentStepIdx = array_search($r['status'], $steps);

    $items = $orderItems[(int)$r['id']] ?? [];
  ?>

  <div class="order-card rounded-2xl border <?= $needsProof ? 'border-amber-300 ring-2 ring-amber-100' : 'border-slate-200' ?> bg-white shadow-sm overflow-hidden">

    <!-- Card Header -->
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/60 px-5 py-3">
      <div class="flex items-center gap-3 flex-wrap">
        <span class="font-mono text-sm font-bold text-slate-800"><?= e($r['order_no']) ?></span>
        <span class="text-slate-300">|</span>
        <span class="text-xs text-slate-500"><?= e($r['branch_name']) ?></span>
        <span class="text-slate-300">|</span>
        <span class="text-xs text-slate-400"><?= e($r['created_at']) ?></span>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <!-- Order Status Badge -->
        <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-bold <?= $sc['color'] ?>">
          <span><?= $sc['icon'] ?></span>
          <span><?= e($sc['label']) ?></span>
        </span>
        <!-- Payment Badge -->
        <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $pc['color'] ?>"><?= e($pc['label']) ?></span>
        <!-- Payment Method -->
        <?php if ($isGcash): ?>
          <span class="rounded-full bg-blue-100 px-3 py-1 text-xs font-semibold text-blue-700">📱 GCash</span>
        <?php elseif ($r['payment_method'] === 'cash'): ?>
          <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">💵 Cash</span>
        <?php else: ?>
          <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-500"><?= ($r['order_type'] ?? '') === 'customized' && (float)$r['total_amount'] == 0 ? '— Pending Quote' : '— Pending Payment' ?></span>
        <?php endif; ?>
      </div>
    </div>

    <!-- Progress Tracker (hide for cancelled) -->
    <?php if ($r['status'] !== 'cancelled' && $currentStepIdx !== false): ?>
    <div class="border-b border-slate-100 px-5 py-4 bg-white">
      <div class="flex items-start justify-between">
        <?php foreach ($steps as $i => $step): ?>
          <?php
            $isDone    = $i <= $currentStepIdx;
            $isCurrent = $i === $currentStepIdx;
            $stepLabels = ['Pending','Confirmed','In Production','Ready','Completed'];
            $stepIcons  = ['🕐','✅','⚙️','📦','🎉'];
          ?>
          <div class="status-step <?= $isDone ? 'done' : '' ?> flex-1 flex flex-col items-center text-center">
            <div class="flex h-6 w-6 items-center justify-center rounded-full text-xs
              <?= $isCurrent ? 'bg-slate-900 text-white ring-4 ring-slate-200 font-bold' : ($isDone ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-400') ?>">
              <?php if ($isDone && !$isCurrent): ?>
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
              <?php else: ?>
                <?= $i + 1 ?>
              <?php endif; ?>
            </div>
            <span class="mt-1.5 text-[10px] font-semibold leading-tight <?= $isCurrent ? 'text-slate-900' : ($isDone ? 'text-emerald-600' : 'text-slate-400') ?>">
              <?= $stepLabels[$i] ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Items -->
    <?php if ($items): ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($items as $item): ?>
      <div class="flex items-center gap-4 px-5 py-4">
        <!-- Product Image -->
        <div class="h-16 w-16 flex-shrink-0 overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
          <?php
            $imgSrc = '';
            if (!empty($item['image_url'])) {
              $raw = $item['image_url'];
              if (preg_match('#^https?://#i', $raw)) {
                $imgSrc = $raw;
              } else {
                $raw = ltrim(preg_replace('#^\.\./+#', '', $raw), '/');
                $imgSrc = app_url($raw);
              }
            }
          ?>
          <?php if ($imgSrc): ?>
            <img src="<?= e($imgSrc) ?>" alt="<?= e($item['product_name']) ?>" class="h-full w-full object-cover">
          <?php else: ?>
            <div class="flex h-full w-full items-center justify-center text-slate-300">
              <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="3"/><path stroke-linecap="round" d="M3 9l4-4 4 4 4-4 4 4"/></svg>
            </div>
          <?php endif; ?>
        </div>

        <!-- Product Info -->
        <div class="flex-1 min-w-0">
          <p class="font-semibold text-slate-900 text-sm truncate"><?= e($item['product_name']) ?></p>
          <div class="mt-0.5 flex flex-wrap gap-2 text-xs text-slate-500">
            <?php
              $displaySize = trim($item['size'] ?? '');
              if ($displaySize === '—') $displaySize = '';
            ?>
            <?php if ($displaySize !== ''): ?>
              <span class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700">Size: <?= e($displaySize) ?></span>
            <?php endif; ?>
            <span class="text-slate-400">x<?= (int)$item['quantity'] ?></span>
          </div>
        </div>

        <!-- Price -->
        <div class="text-right flex-shrink-0">
          <p class="text-sm font-bold text-slate-900">₱<?= number_format((float)$item['line_total'], 2) ?></p>
          <p class="text-xs text-slate-400">₱<?= number_format((float)$item['unit_price'], 2) ?> each</p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php elseif (($r['order_type'] ?? '') === 'customized'): ?>
    <div class="flex flex-col sm:flex-row items-start gap-4 px-5 py-4 border-b border-slate-100 last:border-b-0">
      <!-- Reference Image -->
      <div class="h-24 w-24 sm:h-32 sm:w-32 flex-shrink-0 overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
        <?php if (!empty($r['image_url'])): ?>
          <a href="<?= e(app_url($r['image_url'])) ?>" target="_blank" title="Click to view full image">
            <img src="<?= e(app_url($r['image_url'])) ?>" alt="Reference Image" class="h-full w-full object-cover transition hover:opacity-80">
          </a>
        <?php else: ?>
          <div class="flex h-full w-full flex-col items-center justify-center p-2 text-center text-slate-300">
            <svg class="mb-1 h-6 w-6 sm:h-8 sm:w-8" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <span class="text-[10px] leading-tight">No Image</span>
          </div>
        <?php endif; ?>
      </div>
      
      <!-- Customization Details -->
      <div class="flex-1 min-w-0 text-sm">
        <p class="font-bold text-slate-900">Custom Design: <?= e($r['shirt_type'] ?: 'Shirt') ?></p>
        <div class="mt-1.5 flex flex-wrap gap-2 text-xs text-slate-600">
          <?php if (!empty($r['shirt_size'])): ?>
            <span class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-0.5 font-bold text-indigo-700"><?= e($r['shirt_size']) ?></span>
          <?php endif; ?>
          <?php if (!empty($r['shirt_color'])): ?>
            <span>Color: <span class="font-semibold text-slate-800"><?= e($r['shirt_color']) ?></span></span>
          <?php endif; ?>
        </div>
        <?php if (!empty($r['design_description'])): ?>
          <p class="mt-2 text-xs text-slate-500 line-clamp-3 sm:line-clamp-none leading-relaxed"><?= nl2br(e($r['design_description'])) ?></p>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Card Footer -->
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/40 px-5 py-3">
      <!-- Order Total -->
      <div class="flex items-center gap-4 text-sm">
        <span class="text-slate-500">Order Total:</span>
        <?php if ((float)$r['total_amount'] == 0 && ($r['order_type'] ?? '') === 'customized'): ?>
          <span class="text-slate-400 italic text-xs">Pending Quote</span>
        <?php else: ?>
          <span class="text-lg font-bold text-slate-900">₱<?= number_format((float)$r['total_amount'], 2) ?></span>
        <?php endif; ?>
        <?php if (!empty($r['target_date'])): ?>
          <span class="text-xs text-slate-400">· Target: <?= e($r['target_date']) ?></span>
        <?php endif; ?>
      </div>

      <!-- Action Buttons -->
      <div class="flex flex-wrap items-center gap-2">
        <?php if ($showPaymentPrompt): ?>
          <?php if ($hasProof): ?>
            <!-- Proof uploaded -->
            <div class="flex items-center gap-2">
              <a href="<?= e($r['gcash_proof_path']) ?>" target="_blank" class="group relative">
                <img src="<?= e($r['gcash_proof_path']) ?>" alt="GCash Proof" class="h-10 w-10 rounded-lg object-cover border-2 border-emerald-300 hover:opacity-80 transition">
                <span class="absolute -top-1 -right-1 flex h-4 w-4 items-center justify-center rounded-full bg-emerald-500 text-white text-[9px]">✓</span>
              </a>
              <div>
                <p class="text-xs font-semibold text-emerald-700">Proof Uploaded</p>
                <p class="text-[10px] text-slate-400"><?= e(substr($r['gcash_proof_uploaded_at'] ?? '', 0, 10)) ?></p>
              </div>
              <?php if (in_array($r['payment_status'], ['unpaid','partial']) && !in_array($r['status'], ['completed','cancelled'])): ?>
                <a href="payment_confirmation.php?order_id=<?= (int)$r['id'] ?>"
                   class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100 transition-colors">
                  Replace
                </a>
              <?php endif; ?>
            </div>
          <?php elseif ($needsProof || ($canPayOnline && empty($r['gcash_proof_path']))): ?>
            <!-- Needs proof -->
            <a href="payment_confirmation.php?order_id=<?= (int)$r['id'] ?>"
               class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700 transition-colors shadow-sm">
              <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
              Upload Payment Proof
            </a>
          <?php endif; ?>
        <?php elseif ($canPayOnline && $r['payment_method'] === 'cash'): ?>
          <!-- Cash unpaid — show payment details link -->
          <a href="payment_confirmation.php?order_id=<?= (int)$r['id'] ?>"
             class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-white hover:bg-amber-600 transition-colors shadow-sm">
            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a5 5 0 00-10 0v2M5 9h14l1 12H4L5 9z"/></svg>
            View Payment Details
          </a>
        <?php elseif ($canPayOnline && $r['payment_method'] === ''): ?>
          <!-- No payment method set yet -->
          <a href="payment_confirmation.php?order_id=<?= (int)$r['id'] ?>"
             class="inline-flex items-center gap-2 rounded-xl bg-slate-700 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800 transition-colors shadow-sm">
            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01"/></svg>
            View Order & Pay
          </a>
        <?php endif; ?>

        <!-- Shop Again -->
        <a href="shop.php"
           class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
          Shop Again
        </a>
      </div>
    </div>

  </div>
<?php endforeach; ?>
</div>

<!-- Pagination -->
<?php if ($orderPagination['totalPages'] > 1): ?>
<div class="mt-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-slate-600">
    <span><?= number_format($orderPagination['total']) ?> orders · Page <?= $orderPagination['page'] ?> of <?= $orderPagination['totalPages'] ?></span>
    <div class="flex flex-wrap gap-1.5">
      <?php if ($orderPagination['page'] > 1): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $orderPagination['page'] - 1])) ?>"
           class="inline-flex h-9 items-center gap-1 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
          ← Prev
        </a>
      <?php endif; ?>
      <?php for ($p = max(1, $orderPagination['page'] - 3); $p <= min($orderPagination['totalPages'], $orderPagination['page'] + 3); $p++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
           class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-xs font-bold transition-colors
             <?= $p === $orderPagination['page'] ? 'bg-slate-900 text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
          <?= $p ?>
        </a>
      <?php endfor; ?>
      <?php if ($orderPagination['page'] < $orderPagination['totalPages']): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $orderPagination['page'] + 1])) ?>"
           class="inline-flex h-9 items-center gap-1 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
          Next →
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<?php render_footer(); ?>
