<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../controllers/CartController.php';
require_login();
require_role(['client']);

$user = ensure_valid_user_session($conn);
if (!$user) {
  header('Location: index.php?timeout=1');
  exit;
}

$context = cart_page_context($conn, $user);
extract($context);

$cartTotal = 0.0;
$previewItems = [];

if (is_array($rows)) {
  foreach ($rows as $row) {
    $img = trim((string)($row['image_url'] ?? ''));
    if ($img !== '' && !preg_match('#^https?://#i', $img)) {
      $img = preg_replace('#^\./+#', '', $img);
      $img = preg_replace('#^\.\./+#', '', $img);
      $row['image_url'] = app_url($img);
    }
    $row['line_total'] = (float)$row['unit_price'] * (int)$row['quantity'];
    $cartTotal += $row['line_total'];
    $previewItems[] = $row;
  }
} elseif ($rows instanceof mysqli_result) {
  while ($row = $rows->fetch_assoc()) {
    $img = trim((string)($row['image_url'] ?? ''));
    if ($img !== '' && !preg_match('#^https?://#i', $img)) {
      $img = preg_replace('#^\./+#', '', $img);
      $img = preg_replace('#^\.\./+#', '', $img);
      $row['image_url'] = app_url($img);
    }
    $row['line_total'] = (float)$row['unit_price'] * (int)$row['quantity'];
    $cartTotal += $row['line_total'];
    $previewItems[] = $row;
  }
} else {
  // defensive: if $rows is falsy, leave previewItems empty
}

render_header('My Cart');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">My Cart</h2>
    <p class="mt-1 text-sm text-slate-500">Review items, then use Buy Now on the item you want. Quantity changes are handled when adding the item.</p>
  <?php if ($msg): ?>
    <div data-alert class="mt-3 rounded-lg border <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?> px-3 py-2 text-sm"><?= e($msg) ?></div>
  <?php endif; ?>
</section>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <form method="post" id="buySelectedForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="buy_now_selected">
      <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-4 py-3 text-left font-semibold">Select</th>
          <th class="px-4 py-3 text-left font-semibold">Product</th>
          <th class="px-4 py-3 text-left font-semibold">Variant</th>
          <th class="px-4 py-3 text-left font-semibold">Price</th>
          <th class="px-4 py-3 text-left font-semibold">Qty</th>
          <th class="px-4 py-3 text-left font-semibold">Total</th>
          <th class="px-4 py-3 text-left font-semibold">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
        <?php foreach ($previewItems as $r): ?>
          <tr class="hover:bg-slate-50">
            <td class="px-4 py-3 align-top">
              <input type="checkbox" name="selected_cart_ids[]" value="<?= (int)$r['id'] ?>" class="buy-selected-checkbox h-4 w-4 rounded border-slate-300 text-blue-600">
            </td>
            <td class="px-4 py-3">
              <div class="flex items-center gap-3">
                <img src="<?= e($r['image_url']) ?>" alt="<?= e($r['name']) ?>" class="h-12 w-12 rounded-md border border-slate-200 object-cover">
                <span class="font-medium"><?= e($r['name']) ?></span>
              </div>
            </td>
            <td class="px-4 py-3 text-xs"><?= e(($r['selected_size'] ?: '-') . ' / ' . ($r['selected_color'] ?: '-')) ?></td>
            <td class="px-4 py-3">₱<?= number_format((float)$r['unit_price'], 2) ?></td>
              <td class="px-4 py-3 font-medium"><?= (int)$r['quantity'] ?></td>
            <td class="px-4 py-3 font-semibold">₱<?= number_format((float)$r['line_total'], 2) ?></td>
            <td class="px-4 py-3">
              <div class="flex flex-col gap-2">
                <button class="text-xs font-semibold text-rose-600 hover:underline" type="submit" form="removeCartItemForm-<?= (int)$r['id'] ?>" onclick="return confirm('Remove this item?');">Remove</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$previewItems): ?>
          <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Your cart is empty. <a href="shop.php" class="text-blue-600 hover:underline">Shop now</a></td></tr>
        <?php endif; ?>
      </tbody>
      </table>
      <div class="flex items-center justify-between gap-3 border-t border-slate-200 bg-white px-4 py-3">
        <label class="flex items-center gap-2 text-sm text-slate-600">
          <input type="checkbox" id="selectAllCartItems" class="h-4 w-4 rounded border-slate-300 text-blue-600">
          Select all
        </label>
        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50" id="buySelectedBtn" disabled>Buy Selected Now</button>
      </div>

      <div class="border-t border-slate-200 bg-slate-50 px-4 py-3">
        <label class="mb-1 block text-xs font-semibold text-slate-600">Payment Method</label>
        <select name="payment_method" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-100">
          <option value="cash">Cash</option>
          <option value="gcash">GCash</option>
        </select>
        <p class="mt-1 text-xs text-slate-500">Cash will go straight to your order status like COD. GCash will open payment confirmation.</p>
      </div>
    </form>

    <?php foreach ($previewItems as $r): ?>
      <form method="post" id="removeCartItemForm-<?= (int)$r['id'] ?>" class="hidden">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="remove_item">
        <input type="hidden" name="cart_id" value="<?= (int)$r['id'] ?>">
      </form>
    <?php endforeach; ?>
  </div>
</section>

<script>
(function(){
  const selectAll = document.getElementById('selectAllCartItems');
  const checkboxes = Array.from(document.querySelectorAll('.buy-selected-checkbox'));
  const buyBtn = document.getElementById('buySelectedBtn');

  function syncButtonState() {
    buyBtn.disabled = !checkboxes.some(cb => cb.checked);
  }

  if (selectAll) {
    selectAll.addEventListener('change', function() {
      checkboxes.forEach(cb => { cb.checked = selectAll.checked; });
      syncButtonState();
    });
  }

  checkboxes.forEach(cb => cb.addEventListener('change', function(){
    if (selectAll) {
      selectAll.checked = checkboxes.length > 0 && checkboxes.every(x => x.checked);
    }
    syncButtonState();
  }));

  syncButtonState();
})();
</script>

<?php render_footer();