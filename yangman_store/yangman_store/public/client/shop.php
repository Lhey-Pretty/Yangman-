<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../controllers/ShopController.php';
require_login();
require_role(['client']);

$user = ensure_valid_user_session($conn);
if (!$user) {
  header('Location: ' . (defined('APP_BASE') ? APP_BASE : '/') . 'auth/login.php?timeout=1');
  exit;
}

$context = shop_page_context($conn, $user);
extract($context);

// Handle simplified create-order (empty order) from client shop
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';
  if ($action === 'create_order') {
    if (!verify_csrf()) {
      $msg = 'Invalid request token. Please refresh and try again.';
      $msgType = 'error';
    } else {
    $branchId = (int)($_POST['branch_id'] ?? 0);
    $orderType = $_POST['order_type'] ?? 'regular';
    $orderNo = 'ORD-' . date('YmdHis') . '-' . random_int(100, 999);
    $subtotal = 0.0;
    $totalAmount = 0.0;
    $payMethod = '';
    $payStatus = 'unpaid';

    $stmt = $conn->prepare('INSERT INTO orders (order_no, client_user_id, branch_id, sales_source, order_type, status, subtotal, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
    if ($stmt) {
      $salesSource = 'online';
      $status = 'pending';
      $stmt->bind_param('siisssddss', $orderNo, $user['id'], $branchId, $salesSource, $orderType, $status, $subtotal, $totalAmount, $payMethod, $payStatus);
      if ($stmt->execute()) {
        $orderId = $stmt->insert_id;
        $msg = 'Order created: ' . $orderNo . '. You can now add items to this order.';
        $msgType = 'success';
        if (function_exists('write_audit_log')) {
          write_audit_log($conn, 'CREATE_ORDER', 'orders', $orderId, ['order_no' => $orderNo, 'branch_id' => $branchId, 'sales_source' => 'online', 'order_type' => $orderType]);
        }
      } else {
        $msg = 'Error creating order: ' . $conn->error;
        $msgType = 'error';
      }
      $stmt->close();
    } else {
      $msg = 'Error preparing statement: ' . $conn->error;
      $msgType = 'error';
    }
    } // end verify_csrf else
  }
}

render_header('Shop');
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <h2 class="text-xl font-bold text-slate-900">Online Ordering</h2>
  <p class="mt-1 text-sm text-slate-500">Search products and click an item to view details, add to cart, or buy now.</p>
  <?php if ($msg): ?><div data-alert class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700"><?= e($msg) ?></div><?php endif; ?>

  <div class="mt-3">
    <a href="cart.php" class="inline-flex items-center rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">🛒 View Cart</a>
    <form id="createOrderForm" method="post" class="inline-block ml-2">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_order">
      <input type="hidden" name="branch_id" id="createOrderBranch" value="">
      <input type="hidden" name="order_type" value="regular">
      <button type="button" id="createOrderBtn" class="inline-flex items-center rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">➕ Create Order</button>
    </form>
  </div>

  <div class="mt-4 grid gap-3 sm:grid-cols-2">
    <div class="rounded-lg border border-slate-300 bg-slate-50 p-4">
      <label class="mb-2 block text-sm font-semibold text-slate-700">Select Branch</label>
      <select id="shopBranch" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="">-- Choose a branch --</option>
        <?php while($b = $branches->fetch_assoc()): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option><?php endwhile; ?>
      </select>
    </div>
    <div class="rounded-lg border border-slate-300 bg-slate-50 p-4">
      <label class="mb-2 block text-sm font-semibold text-slate-700">Search Product</label>
      <input id="shopSearch" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" placeholder="e.g. hoodie, polo, classic tee">
    </div>
  </div>
</section>

<section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <div class="mb-4 flex items-center justify-between">
    <h3 class="text-lg font-bold text-slate-900">Catalog</h3>
    <p id="resultCount" class="text-sm text-slate-500"><?= count($catalogItems) ?> items</p>
  </div>

  <div id="productGrid" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?php foreach($catalogItems as $item): ?>
    <article
      class="product-card overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg"
      data-name="<?= e(strtolower($item['name'])) ?>"
      data-description="<?= e((string)$item['description']) ?>"
      data-key="<?= e($item['key']) ?>"
      data-price="<?= (float)$item['min_price'] ?>"
      data-variants='<?= e(json_encode($item['variants'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'
    >
      <div class="h-52 overflow-hidden bg-slate-100">
        <img src="<?= e($item['image_url']) ?>" alt="<?= e($item['name']) ?>" class="h-full w-full object-cover">
      </div>
      <div class="p-4">
        <h4 class="line-clamp-2 text-base font-bold text-slate-900"><?= e($item['name']) ?></h4>
        <p class="mt-1 line-clamp-2 text-xs text-slate-500"><?= e($item['description'] ?: 'Product details available in modal.') ?></p>
        <p class="mt-2 text-lg font-bold text-emerald-600">From ₱<?= number_format((float)$item['min_price'], 2) ?></p>
        <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-indigo-600">Made-to-Order</span>
        <button type="button" class="select-product mt-3 w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-700" data-key="<?= e($item['key']) ?>">
          View Details
        </button>
      </div>
    </article>
    <?php endforeach; ?>
  </div>

  <?php if (count($catalogItems) === 0): ?>
  <div class="py-8 text-center text-slate-600">
    <p>No products available yet.</p>
  </div>
  <?php endif; ?>
</section>

<?php if ($catalogPagination['totalPages'] > 1): ?>
<section class="mt-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
  <div class="flex items-center justify-between text-sm text-slate-600">
    <span><?= number_format($catalogPagination['total']) ?> items · page <?= $catalogPagination['page'] ?> of <?= $catalogPagination['totalPages'] ?></span>
    <div class="flex flex-wrap gap-1">
      <?php for ($p = max(1, $catalogPagination['page'] - 3); $p <= min($catalogPagination['totalPages'], $catalogPagination['page'] + 3); $p++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
           class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $catalogPagination['page'] ? 'bg-slate-900 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-100' ?>">
          <?= $p ?>
        </a>
      <?php endfor; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<div id="productModalBackdrop" class="fixed inset-0 z-40 hidden bg-slate-900/60"></div>
<section id="productModal" class="fixed left-1/2 top-1/2 z-50 hidden w-full max-w-xl -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
  <div class="flex items-center justify-between">
    <h3 class="text-lg font-bold text-slate-900">Product Details</h3>
    <button id="closeModalBtn" type="button" class="rounded p-1 text-slate-500 hover:bg-slate-100">✕</button>
  </div>

  <form id="productActionForm" method="post" class="mt-4 grid gap-3 sm:grid-cols-2">
    <?= csrf_field() ?>
    <input type="hidden" id="modalAction" name="action" value="">
    <input type="hidden" id="modalProductId" name="product_id" value="">
    <input type="hidden" id="modalVariantId" name="variant_id" value="">
    <input type="hidden" id="modalUnitPrice" name="unit_price" value="">
    <input type="hidden" id="modalSelectedSize" name="selected_size" value="">
    <input type="hidden" id="modalSelectedColor" name="selected_color" value="">

    <div class="sm:col-span-2 rounded-lg border border-slate-200 bg-slate-50 p-3">
      <p class="text-xs text-slate-500">Product</p>
      <p id="modalProductName" class="text-sm font-semibold text-slate-900">-</p>
      <p id="modalProductDesc" class="mt-1 text-xs text-slate-500"></p>
      <p class="mt-2 inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-600">Made-to-Order — produced upon your order</p>
    </div>

    <div class="sm:col-span-2">
      <label class="mb-2 block text-xs font-semibold text-slate-700">Order Items (Bulk)</label>
      <p class="mb-2 text-xs text-slate-500">💡 All sizes available — enter any custom size you need</p>
      <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
        <table class="w-full text-xs">
          <thead class="border-b border-slate-300">
            <tr class="text-slate-600">
              <th class="px-2 py-1 text-left font-semibold">Size</th>
              <th class="px-2 py-1 text-center font-semibold">Quantity</th>
              <th class="px-2 py-1 text-center font-semibold">Action</th>
            </tr>
          </thead>
          <tbody id="bulkOrderTableBody">
            <tr id="bulkOrderEmpty" class="text-slate-500">
              <td colspan="3" class="px-2 py-3 text-center">No items added yet. Add your first row below.</td>
            </tr>
          </tbody>
        </table>
        <div class="mt-3 flex gap-2">
          <button id="addBulkRowBtn" type="button" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700">+ Add Size</button>
        </div>
      </div>
    </div>

    <div>
      <label class="mb-1 block text-xs font-semibold text-slate-700">Payment (for Buy Now)</label>
      <select id="modalPaymentMethod" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" name="payment_method">
        <option value="">-- select --</option>
        <option value="cash">Cash</option>
        <option value="gcash">GCash</option>
      </select>
    </div>

    <div class="sm:col-span-2">
      <label class="mb-1 block text-xs font-semibold text-slate-700">Branch (for Buy Now)</label>
      <select id="modalBranch" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" name="branch_id">
        <option value="">-- Choose a branch --</option>
      </select>
    </div>

    <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
      <p class="text-xs text-slate-500">Unit Price</p>
      <p id="checkoutUnitPrice" class="text-sm font-semibold text-slate-900">₱0.00</p>
    </div>

    <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
      <p class="text-xs text-slate-500">Estimated Total</p>
      <p id="checkoutTotal" class="text-sm font-semibold text-emerald-600">₱0.00</p>
    </div>

    <div class="sm:col-span-2 grid gap-2 sm:grid-cols-2">
      <button id="addToCartBtn" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="button">Add to Cart</button>
      <button id="buyNowBtn" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700" type="button">Buy Now</button>
    </div>
  </form>
</section>

<script>
(function(){
  const searchInput = document.getElementById('shopSearch');
  const cards = Array.from(document.querySelectorAll('.product-card'));
  const resultCount = document.getElementById('resultCount');
  const branchSelect = document.getElementById('shopBranch');

  const modal = document.getElementById('productModal');
  const modalBackdrop = document.getElementById('productModalBackdrop');
  const closeModalBtn = document.getElementById('closeModalBtn');
  const actionForm = document.getElementById('productActionForm');
  const modalAction = document.getElementById('modalAction');
  const modalProductId = document.getElementById('modalProductId');
  const modalBranch = document.getElementById('modalBranch');
  const addToCartBtn = document.getElementById('addToCartBtn');
  const buyNowBtn = document.getElementById('buyNowBtn');
  const modalPaymentMethod = document.getElementById('modalPaymentMethod');
  const unitPriceEl = document.getElementById('checkoutUnitPrice');
  const totalEl = document.getElementById('checkoutTotal');
  const modalProductName = document.getElementById('modalProductName');
  const modalProductDesc = document.getElementById('modalProductDesc');
  const bulkTableBody = document.getElementById('bulkOrderTableBody');
  const addBulkRowBtn = document.getElementById('addBulkRowBtn');

  let selectedVariants = [];
  let selectedCard = null;
  let bulkRows = [];

  function openModal() {
    modal.classList.remove('hidden');
    modalBackdrop.classList.remove('hidden');
  }

  function closeModal() {
    modal.classList.add('hidden');
    modalBackdrop.classList.add('hidden');
  }

  function money(value) {
    return '₱' + Number(value || 0).toFixed(2);
  }

  function updateCount() {
    const visible = cards.filter(card => !card.classList.contains('hidden')).length;
    resultCount.textContent = visible + ' item' + (visible === 1 ? '' : 's');
  }

  function runSearch() {
    const keyword = (searchInput.value || '').toLowerCase().trim();
    cards.forEach(card => {
      const name = card.dataset.name || '';
      card.classList.toggle('hidden', keyword !== '' && !name.includes(keyword));
    });
    updateCount();
  }

  function uniqueValues(arr, key) {
    return Array.from(new Set(arr.map(item => item[key]))).filter(Boolean);
  }

  // Table-based Add Row flow with inline inputs
  const presetSizes = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
  addBulkRowBtn.addEventListener('click', function(e) {
    e.preventDefault();
    if (!selectedCard) {
      alert('Please select a product first.');
      return;
    }

    // Remove empty state if exists
    const emptyRow = document.getElementById('bulkOrderEmpty');
    if (emptyRow) {
      emptyRow.remove();
    }

    // Create a new row for inline input
    const newRow = document.createElement('tr');
    newRow.className = 'border-b border-slate-200 bulk-input-row';
    newRow.innerHTML = `
      <td class="px-2 py-2">
        <select class="bulk-size-input w-full rounded border border-slate-300 px-2 py-1 text-xs focus:outline-none focus:ring-1 focus:ring-slate-400">
          ${presetSizes.map(size => `<option value="${size}">${size}</option>`).join('')}
        </select>
      </td>
      <td class="px-2 py-2 text-center">
        <input type="number" class="bulk-qty-input w-12 rounded border border-slate-300 px-1 py-1 text-center text-xs focus:outline-none focus:ring-1 focus:ring-slate-400" value="1" min="1">
      </td>
      <td class="px-2 py-2 text-center">
        <button type="button" class="bulk-add-inline-btn rounded px-2 py-0.5 text-xs font-semibold text-emerald-600 hover:bg-emerald-50">Add</button>
      </td>
    `;

    bulkTableBody.appendChild(newRow);
    const sizeInput = newRow.querySelector('.bulk-size-input');
    sizeInput.focus();

    // Handle adding this row to the list
    const addInlineBtn = newRow.querySelector('.bulk-add-inline-btn');
    addInlineBtn.addEventListener('click', function(e2) {
      e2.preventDefault();
      const size = sizeInput.value.trim();
      if (!size) {
        alert('Please enter a size.');
        return;
      }

      const qty = Math.max(1, parseInt(newRow.querySelector('.bulk-qty-input').value || 1));

      // Try to find a matching variant
      let variant = null;
      if (selectedVariants.length > 0) {
        variant = selectedVariants.find(v => (v.size || '').toLowerCase() === size.toLowerCase());
      }

      // If variant found, use its price; otherwise use product base price
      let price = 0;
      let variantId = 0;
      if (variant) {
        price = variant.price;
        variantId = variant.variant_id;
      } else if (selectedVariants.length > 0) {
        price = selectedVariants[0].price;
      } else {
        price = parseFloat(selectedCard.dataset.price || 0);
      }

      bulkRows.push({
        size: size,
        variant_id: variantId,
        product_id: modalProductId.value,
        price: price,
        qty: qty
      });

      // Remove the input row and re-render the table
      newRow.remove();
      renderBulkTable();
    });

    // Also allow Enter key to add
    sizeInput.addEventListener('keypress', function(e3) {
      if (e3.key === 'Enter') {
        addInlineBtn.click();
      }
    });
  });

  function renderBulkTable() {
    const emptyRow = document.getElementById('bulkOrderEmpty');
    if (bulkRows.length === 0) {
      bulkTableBody.innerHTML = '<tr id="bulkOrderEmpty" class="text-slate-500"><td colspan="3" class="px-2 py-3 text-center">No items added yet. Add your first row below.</td></tr>';
      updateTotals();
      return;
    }

    bulkTableBody.innerHTML = bulkRows.map((row, idx) => `
      <tr class="border-b border-slate-200 hover:bg-slate-100">
        <td class="px-2 py-2">
          <span class="font-semibold text-slate-900">${row.size}</span>
        </td>
        <td class="px-2 py-2 text-center">
          <input type="number" min="1" value="${row.qty}" class="bulk-qty-input w-12 rounded border border-slate-300 px-1 py-0.5 text-center text-sm" data-idx="${idx}">
        </td>
        <td class="px-2 py-2 text-center">
          <button type="button" class="bulk-remove-btn rounded px-2 py-0.5 text-xs font-semibold text-red-600 hover:bg-red-50" data-idx="${idx}">Remove</button>
        </td>
      </tr>
    `).join('');

    // Attach event listeners to qty inputs
    document.querySelectorAll('.bulk-qty-input').forEach(el => {
      el.addEventListener('input', (e) => {
        const idx = parseInt(el.dataset.idx, 10);
        bulkRows[idx].qty = Math.max(1, parseInt(el.value || '1', 10));
        updateTotals();
      });
    });

    // Attach event listeners to remove buttons
    document.querySelectorAll('.bulk-remove-btn').forEach(el => {
      el.addEventListener('click', (e) => {
        e.preventDefault();
        const idx = parseInt(el.dataset.idx, 10);
        bulkRows.splice(idx, 1);
        renderBulkTable();
      });
    });

    updateTotals();
  }

  function updateTotals() {
    const total = bulkRows.reduce((sum, row) => sum + (row.price * row.qty), 0);
    const totalQty = bulkRows.reduce((sum, row) => sum + row.qty, 0);
    unitPriceEl.textContent = bulkRows.length > 0 ? 'Multiple' : '₱0.00';
    totalEl.textContent = money(total);
    
    addToCartBtn.disabled = bulkRows.length === 0;
    // Allow Buy Now as soon as there are bulk rows. Missing branch/payment will be prompted or auto-filled on click.
    buyNowBtn.disabled = bulkRows.length === 0;
    addToCartBtn.classList.toggle('opacity-50', addToCartBtn.disabled);
    buyNowBtn.classList.toggle('opacity-50', buyNowBtn.disabled);
  }

  function selectProduct(card) {
    cards.forEach(c => c.classList.remove('ring-2', 'ring-emerald-400'));
    card.classList.add('ring-2', 'ring-emerald-400');
    selectedCard = card;

    modalProductName.textContent = card.querySelector('h4')?.textContent || 'Selected product';
    modalProductDesc.textContent = card.dataset.description || '';
    selectedVariants = JSON.parse(card.dataset.variants || '[]');
    // Set hidden product id from card dataset key (format: product_<id>)
    try {
      const key = (card.dataset.key || '');
      if (key && key.startsWith('product_')) {
        modalProductId.value = parseInt(key.split('_')[1], 10) || '';
      } else if (card.dataset.productId) {
        modalProductId.value = parseInt(card.dataset.productId, 10) || '';
      } else {
        modalProductId.value = '';
      }
    } catch (e) {
      modalProductId.value = '';
    }

    bulkRows = [];
    modalPaymentMethod.value = '';
    renderBulkTable();

    modalBranch.innerHTML = '<option value="">-- Choose a branch --</option>';
    Array.from(branchSelect.options).forEach(opt => {
      if (!opt.value) return;
      const clone = document.createElement('option');
      clone.value = opt.value;
      clone.textContent = opt.textContent;
      if (opt.value === branchSelect.value) clone.selected = true;
      modalBranch.appendChild(clone);
    });

    openModal();
  }

  // noop: Add Row handled by addBulkRowBtn

  cards.forEach(card => {
    const btn = card.querySelector('.select-product');
    if (btn) btn.addEventListener('click', () => selectProduct(card));
  });

  searchInput.addEventListener('input', runSearch);
  closeModalBtn.addEventListener('click', closeModal);
  modalBackdrop.addEventListener('click', closeModal);
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

  function prepareBulkFormData() {
    // Create hidden input fields for bulk data
    let sizesInput = actionForm.querySelector('input[name="sizes[]"]');
    let qtyInput = actionForm.querySelector('input[name="quantities[]"]');
    let variantIdsInput = actionForm.querySelector('input[name="variant_ids[]"]');

    if (!sizesInput) {
      sizesInput = document.createElement('input');
      sizesInput.type = 'hidden';
      sizesInput.name = 'sizes[]';
      actionForm.appendChild(sizesInput);
    }
    if (!qtyInput) {
      qtyInput = document.createElement('input');
      qtyInput.type = 'hidden';
      qtyInput.name = 'quantities[]';
      actionForm.appendChild(qtyInput);
    }
    if (!variantIdsInput) {
      variantIdsInput = document.createElement('input');
      variantIdsInput.type = 'hidden';
      variantIdsInput.name = 'variant_ids[]';
      actionForm.appendChild(variantIdsInput);
    }

    sizesInput.value = JSON.stringify(bulkRows.map(r => r.size));
    qtyInput.value = JSON.stringify(bulkRows.map(r => r.qty));
    variantIdsInput.value = JSON.stringify(bulkRows.map(r => r.variant_id));
    modalProductId.value = bulkRows[0]?.product_id || '';
  }

  addToCartBtn.addEventListener('click', function(e) {
    e.preventDefault();
    if (bulkRows.length === 0) {
      alert('Please add at least one size/quantity pair.');
      return;
    }

    // Send add-to-cart via AJAX so page doesn't reload and user can immediately Buy Now
    prepareBulkFormData();
    const sizesInput = actionForm.querySelector('input[name="sizes[]"]');
    const qtyInput = actionForm.querySelector('input[name="quantities[]"]');
    const variantIdsInput = actionForm.querySelector('input[name="variant_ids[]"]');
    const productIdVal = modalProductId.value || '';

    const form = new FormData();
    form.append('csrf_token', '<?= csrf_token() ?>');
    form.append('sizes', sizesInput ? sizesInput.value : JSON.stringify(bulkRows.map(r=>r.size)));
    form.append('quantities', qtyInput ? qtyInput.value : JSON.stringify(bulkRows.map(r=>r.qty)));
    form.append('variant_ids', variantIdsInput ? variantIdsInput.value : JSON.stringify(bulkRows.map(r=>r.variant_id)));
    form.append('product_id', productIdVal);

    fetch('../api/cart_add_bulk.php', { method: 'POST', body: form, credentials: 'same-origin' })
      .then(r => r.text())
      .then(text => {
        let data;
        try { data = JSON.parse(text); } catch(e) { alert('Server error:\n' + text.substring(0, 300)); return; }
        if (data && data.ok && data.added > 0) {
          alert('Added to cart: ' + data.added + ' item(s). You may Buy Now.');
        } else {
          const errMsg = (data && data.error ? data.error : 'unknown') + (data && data.db_error ? '\nDB: ' + data.db_error : '');
          alert('Failed to add to cart: ' + errMsg);
        }
      })
      .catch(err => {
        console.error(err);
        alert('Network error while adding to cart.');
      });
  });

  buyNowBtn.addEventListener('click', function(e) {
    e.preventDefault();
    if (bulkRows.length === 0) {
      alert('Please add at least one size/quantity pair.');
      return;
    }
    // Auto-fill branch from main shop selector if modal branch empty
    if (!modalBranch.value) {
      const defaultBranch = branchSelect.value || '';
      if (defaultBranch) {
        const opt = modalBranch.querySelector('option[value="' + defaultBranch + '"]');
        if (opt) opt.selected = true;
        modalBranch.value = defaultBranch;
      }
    }

    // Default payment to GCash if not selected
    if (!modalPaymentMethod.value) {
      modalPaymentMethod.value = 'gcash';
      alert('Defaulting payment method to GCash. You can change it before placing order.');
    }

    if (!modalBranch.value) {
      alert('Please select a branch first.');
      return;
    }
    prepareBulkFormData();
    modalAction.value = 'buy_now_bulk';
    actionForm.submit();
  });

  branchSelect.addEventListener('change', function() {
    if (!modal.classList.contains('hidden')) {
      const cur = modalBranch.querySelector('option[value="' + branchSelect.value + '"]');
      if (cur) cur.selected = true;
      updateTotals();
    }
  });

  updateCount();

  // Create Order button wiring
  const createOrderBtn = document.getElementById('createOrderBtn');
  const createOrderForm = document.getElementById('createOrderForm');
  const createOrderBranch = document.getElementById('createOrderBranch');
  createOrderBtn.addEventListener('click', function(e){
    e.preventDefault();
    const b = document.getElementById('shopBranch').value || '';
    if (!b) {
      if (!confirm('No branch selected. Create order without branch?')) return;
    }
    createOrderBranch.value = b;
    createOrderForm.submit();
  });
})();
</script>
<?php render_footer(); ?>