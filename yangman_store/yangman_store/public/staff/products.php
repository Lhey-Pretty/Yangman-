<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin','admin','staff']);

$user    = current_user();
$isSuperAdmin = has_role(['super_admin']);
$isAdmin = has_role(['admin']);
$isStaff = has_role(['staff']);
$mode    = $_GET['mode'] ?? 'all';

$hasProductName = function_exists('column_exists') ? column_exists($conn, 'products', 'product_name') : true;
$hasLegacyName  = function_exists('column_exists') ? column_exists($conn, 'products', 'name')         : true;
$hasBasePrice   = function_exists('column_exists') ? column_exists($conn, 'products', 'base_price')   : true;
$hasCategoryId  = function_exists('column_exists') ? column_exists($conn, 'products', 'category_id')  : true;

$msg     = '';
$msgType = 'success';

function product_image_url(string $path): string {
  $path = trim($path);
  if ($path === '') {
    return '';
  }
  if (preg_match('#^https?://#i', $path)) {
    return $path;
  }
  $path = preg_replace('#^\./+#', '', $path);
  $path = preg_replace('#^\.\./+#', '', $path);
  return app_url($path);
}

function resolve_category_id_by_name(mysqli $conn, string $categoryName): int {
  $name = trim($categoryName);
  if ($name === '') {
    return 0;
  }

  $sel = $conn->prepare('SELECT id FROM categories WHERE LOWER(category_name) = LOWER(?) LIMIT 1');
  $sel->bind_param('s', $name);
  $sel->execute();
  $existing = $sel->get_result()->fetch_assoc();
  $sel->close();

  if ($existing) {
    return (int)$existing['id'];
  }

  $ins = $conn->prepare('INSERT INTO categories (category_name) VALUES (?)');
  if (!$ins) {
    return 0;
  }
  $ins->bind_param('s', $name);
  $ok = $ins->execute();
  $newId = $ok ? (int)$conn->insert_id : 0;
  $ins->close();
  return $newId;
}

// ============================================================
//  POST HANDLER
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';

    // ── SOFT DELETE (admin only) ─────────────────────────────
    if ($action === 'delete' && $isAdmin) {
        $delId = (int)($_POST['product_id'] ?? 0);
        if ($delId > 0) {
            $stmt = $conn->prepare('UPDATE products SET deleted_at = NOW(), is_active = 0 WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmt->bind_param('i', $delId);
            if ($stmt->execute() && $stmt->affected_rows > 0) {
                write_audit_log($conn, 'DELETE_PRODUCT', 'products', $delId, ['deleted_by' => $user['email'] ?? '']);
                $msg = 'Product deleted successfully.';
            } else {
                $msg     = 'Product not found or already deleted.';
                $msgType = 'error';
            }
            $stmt->close();
        }
    }

    // ── EDIT / UPDATE (admin only) ───────────────────────────
    elseif ($action === 'edit' && $isAdmin) {
        $editId = (int)($_POST['product_id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $descr  = trim($_POST['description'] ?? '');
        $postedCategoryName = trim($_POST['category_name'] ?? '');
        $sku    = 'MTO-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $size   = '';
        $color  = '';
        $price  = 0.00;

        if ($editId <= 0 || $name === '' || $postedCategoryName === '') {
            $msg     = 'Please complete all required fields.';
            $msgType = 'error';
        } else {
          $effectiveCategoryId = $hasCategoryId ? resolve_category_id_by_name($conn, $postedCategoryName) : 0;
            $imageUrl = trim($_POST['existing_image'] ?? '');
            if (!empty($_FILES['image_file']['name']) && is_uploaded_file($_FILES['image_file']['tmp_name'])) {
                $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $msg     = 'Invalid image type. Allowed: jpg, jpeg, png, webp.';
                    $msgType = 'error';
                } else {
                    $fileName = 'prod_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.' . $ext;
                    $target   = __DIR__ . '/../uploads/' . $fileName;
                    if (move_uploaded_file($_FILES['image_file']['tmp_name'], $target)) {
                        $imageUrl = 'uploads/' . $fileName;
                    } else {
                        $msg     = 'Failed to upload new image.';
                        $msgType = 'error';
                    }
                }
            }

            if ($msg === '') {
              if ($hasProductName && $hasLegacyName && $hasBasePrice && $hasCategoryId) {
                $stmt = $conn->prepare('UPDATE products SET sku=?, product_name=?, name=?, size=?, color=?, description=?, image_url=?, category_id=?, base_price=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                $stmt->bind_param('sssssssiddi', $sku, $name, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price, $price, $editId);
              } elseif ($hasProductName && $hasLegacyName && $hasBasePrice) {
                    $stmt = $conn->prepare('UPDATE products SET sku=?, product_name=?, name=?, size=?, color=?, description=?, image_url=?, base_price=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                    $stmt->bind_param('sssssssddi', $sku, $name, $name, $size, $color, $descr, $imageUrl, $price, $price, $editId);
              } elseif ($hasProductName && $hasLegacyName && $hasCategoryId) {
                $stmt = $conn->prepare('UPDATE products SET sku=?, product_name=?, name=?, size=?, color=?, description=?, image_url=?, category_id=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                $stmt->bind_param('sssssssidi', $sku, $name, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price, $editId);
              } elseif ($hasProductName && $hasLegacyName) {
                    $stmt = $conn->prepare('UPDATE products SET sku=?, product_name=?, name=?, size=?, color=?, description=?, image_url=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                    $stmt->bind_param('sssssssdi', $sku, $name, $name, $size, $color, $descr, $imageUrl, $price, $editId);
              } elseif ($hasProductName && $hasCategoryId) {
                $stmt = $conn->prepare('UPDATE products SET sku=?, product_name=?, size=?, color=?, description=?, image_url=?, category_id=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                $stmt->bind_param('ssssssidi', $sku, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price, $editId);
              } elseif ($hasProductName) {
                    $stmt = $conn->prepare('UPDATE products SET sku=?, product_name=?, size=?, color=?, description=?, image_url=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                    $stmt->bind_param('ssssssdi', $sku, $name, $size, $color, $descr, $imageUrl, $price, $editId);
              } elseif ($hasCategoryId) {
                $stmt = $conn->prepare('UPDATE products SET sku=?, name=?, size=?, color=?, description=?, image_url=?, category_id=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                $stmt->bind_param('ssssssidi', $sku, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price, $editId);
                } else {
                    $stmt = $conn->prepare('UPDATE products SET sku=?, name=?, size=?, color=?, description=?, image_url=?, price=? WHERE id=? AND deleted_at IS NULL LIMIT 1');
                    $stmt->bind_param('ssssssdi', $sku, $name, $size, $color, $descr, $imageUrl, $price, $editId);
                }
                if ($stmt->execute()) {
                    write_audit_log($conn, 'UPDATE_PRODUCT', 'products', $editId, [
                        'sku' => $sku, 'name' => $name,
                        'description' => $descr,
                        'image_url' => $imageUrl,
                      'category_id' => $effectiveCategoryId,
                    ]);
                    $msg = 'Product updated successfully.';
                } else {
                    $msg     = 'Update failed: ' . $conn->error;
                    $msgType = 'error';
                }
                $stmt->close();
            }
        }
    }

    // ── ADD NEW PRODUCT ──────────────────────────────────────
    else {
      $sku      = 'MTO-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
      $name     = trim($_POST['name'] ?? '');
      $size     = '';
      $color    = '';
      $descr    = trim($_POST['description']  ?? '');
      $imageUrl = '';
      $price    = 0.00;
      $postedCategoryName = trim($_POST['category_name'] ?? '');

      if ($name === '' || $postedCategoryName === '') {
            $msg     = 'Please complete all required fields.';
            $msgType = 'error';
        } elseif (empty($_FILES['image_file']['name']) || !is_uploaded_file($_FILES['image_file']['tmp_name'])) {
            $msg     = 'Product image file is required.';
            $msgType = 'error';
        } else {
        $effectiveCategoryId = $hasCategoryId ? resolve_category_id_by_name($conn, $postedCategoryName) : 0;
            $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $msg     = 'Invalid image type. Allowed: jpg, jpeg, png, webp.';
                $msgType = 'error';
            } else {
                $fileName = 'prod_' . date('YmdHis') . '_' . random_int(1000, 9999) . '.' . $ext;
                $target   = __DIR__ . '/../uploads/' . $fileName;
                if (!move_uploaded_file($_FILES['image_file']['tmp_name'], $target)) {
                    $msg     = 'Failed to upload product image.';
                    $msgType = 'error';
                } else {
                    $imageUrl = 'uploads/' . $fileName;
            if ($hasProductName && $hasLegacyName && $hasBasePrice && $hasCategoryId) {
              $stmt = $conn->prepare('INSERT INTO products (sku, product_name, name, size, color, description, image_url, category_id, base_price, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('sssssssidd', $sku, $name, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price, $price);
            } elseif ($hasProductName && $hasLegacyName && $hasBasePrice) {
              $stmt = $conn->prepare('INSERT INTO products (sku, product_name, name, size, color, description, image_url, base_price, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('sssssssdd', $sku, $name, $name, $size, $color, $descr, $imageUrl, $price, $price);
            } elseif ($hasProductName && $hasLegacyName && $hasCategoryId) {
              $stmt = $conn->prepare('INSERT INTO products (sku, product_name, name, size, color, description, image_url, category_id, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('sssssssid', $sku, $name, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price);
            } elseif ($hasProductName && $hasLegacyName) {
              $stmt = $conn->prepare('INSERT INTO products (sku, product_name, name, size, color, description, image_url, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('sssssssd', $sku, $name, $name, $size, $color, $descr, $imageUrl, $price);
            } elseif ($hasProductName && $hasCategoryId) {
              $stmt = $conn->prepare('INSERT INTO products (sku, product_name, size, color, description, image_url, category_id, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('sssssssid', $sku, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price);
            } elseif ($hasProductName) {
              $stmt = $conn->prepare('INSERT INTO products (sku, product_name, size, color, description, image_url, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('ssssssd', $sku, $name, $size, $color, $descr, $imageUrl, $price);
            } elseif ($hasCategoryId) {
              $stmt = $conn->prepare('INSERT INTO products (sku, name, size, color, description, image_url, category_id, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('sssssssid', $sku, $name, $size, $color, $descr, $imageUrl, $effectiveCategoryId, $price);
            } else {
              $stmt = $conn->prepare('INSERT INTO products (sku, name, size, color, description, image_url, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
              $stmt->bind_param('ssssssd', $sku, $name, $size, $color, $descr, $imageUrl, $price);
            }
            if ($stmt->execute()) {
              $newId = (int)$conn->insert_id;
              $msg   = 'Product added successfully.';
              write_audit_log($conn, 'CREATE_PRODUCT', 'products', $newId, [
                'sku' => $sku, 'name' => $name,
                'image_url' => $imageUrl,
                'category_id' => $effectiveCategoryId,
                'created_by_role' => $user['role'] ?? 'unknown',
              ]);
            } else {
              $msg     = 'Error: ' . $conn->error;
              $msgType = 'error';
            }
            $stmt->close();
                }
            }
        }
    }
}

// ── Fetch product for edit modal ────────────────────────────
$editProduct = null;
if ($isAdmin && !empty($_GET['edit_id'])) {
    $eid  = (int)$_GET['edit_id'];
  $stmt = $conn->prepare('SELECT p.*, COALESCE(c.category_name, "") AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $eid);
    $stmt->execute();
    $editProduct = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$stockTotals = [];
$legacyTotals = [];
$variantCounts = [];
$breakdownByProduct = [];

  $page    = max(1, (int)($_GET['page'] ?? 1));
  $perPage = 6;
  $offset  = ($page - 1) * $perPage;
  $totalProducts = (int)($conn->query('SELECT COUNT(*) c FROM products WHERE deleted_at IS NULL')->fetch_assoc()['c'] ?? 0);
  $totalPages = max(1, (int)ceil($totalProducts / $perPage));

  if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
  }

// ── Fetch product list ───────────────────────────────────────
$rows = $conn->query(
    'SELECT p.id,
    COALESCE(NULLIF(p.product_name,""), p.name, "") AS product_name,
    COALESCE(p.description, "") AS description,
    p.is_active,
    p.image_url,
    COALESCE(c.category_name, "") AS category_name
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.deleted_at IS NULL
    ORDER BY p.id DESC
    LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset
);

render_header('Products');
?>

<?php if ($msg): ?>
<div class="mb-4 rounded-lg border px-4 py-3 text-sm font-medium
  <?= $msgType === 'error'
      ? 'border-rose-200 bg-rose-50 text-rose-700'
      : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?>">
  <?= e($msg) ?>
</div>
<?php endif; ?>

<?php if ($mode !== 'view'): ?>
<div class="mb-4 flex items-center justify-end">
  <button type="button" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" onclick="openAddProductModal()">
    Add Product
  </button>
</div>

<div id="addProductModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 px-4" onclick="if (event.target === this) closeAddProductModal()">
  <div class="w-full max-w-2xl rounded-none bg-white shadow-2xl" onclick="event.stopPropagation()">
    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
      <h3 class="text-lg font-bold text-slate-900">Add Product</h3>
      <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-600" onclick="closeAddProductModal()">&times;</button>
    </div>
    <div class="p-6">
      <p class="mb-4 text-sm text-slate-500">
        <?= $isAdmin
            ? 'Add made-to-order products with image, name, category, and description only.'
            : 'Add made-to-order products with image, name, category, and description only.' ?>
      </p>
      <form method="post" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" onsubmit="return prepareAddProductForm(this)">
        <input type="hidden" name="action" value="add">
        <input type="file" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="image_file" accept=".jpg,.jpeg,.png,.webp" required>
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="name" placeholder="Product name" required value="<?= e($_POST['name'] ?? '') ?>">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="category_name" placeholder="Category" required value="<?= e($_POST['category_name'] ?? '') ?>">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm" name="price" type="number" step="0.01" min="0" placeholder="Price (₱)" value="<?= e($_POST['price'] ?? '') ?>">
        <input class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-2 lg:col-span-3" name="description" placeholder="Short description" value="<?= e($_POST['description'] ?? '') ?>">
        <input type="hidden" name="size" value="">
        <input type="hidden" name="color" value="">
        <div class="col-span-3 mt-2 flex items-center justify-between">
          <span class="text-sm text-slate-500">Made-to-order products only</span>
          <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700" type="submit">Add Product</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($mode !== 'add'): ?>
<!-- ══════════════════ SEARCH BAR ══════════════════ -->
<div class="mt-4 flex flex-wrap items-center gap-2">
  <div class="relative flex-1 min-w-[200px]">
    <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
    <input id="productSearchInput" type="text"
      class="w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 py-2.5 text-sm focus:border-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-slate-200"
      placeholder="Search by name, category, or description…"
      autocomplete="off">
  </div>
  <span id="productSearchCount" class="whitespace-nowrap text-sm text-slate-500"><?= number_format($totalProducts) ?> products</span>
</div>

<!-- ══════════════════ PRODUCT TABLE ══════════════════ -->
<section class="mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-4 py-3 text-left font-semibold">Image</th>
          <th class="px-4 py-3 text-left font-semibold">Service</th>
          <th class="px-4 py-3 text-left font-semibold">Service Category</th>
          <th class="px-4 py-3 text-left font-semibold">Description</th>
          <?php if ($isAdmin): ?>
            <th class="px-4 py-3 text-left font-semibold">Actions</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
      <?php
        $hasRows = false;
        while ($r = $rows->fetch_assoc()):
          $hasRows  = true;
          $prodName = $r['product_name'] ?? '';
      ?>
        <tr class="hover:bg-slate-50"
          data-product-name="<?= e($prodName) ?>"
          data-product-category="<?= e($r['category_name'] ?? '') ?>"
          data-product-description="<?= e($r['description'] ?? '') ?>">
          <td class="px-4 py-3">
            <?php if (!empty($r['image_url'])): ?>
              <a href="<?= e(product_image_url((string)$r['image_url'])) ?>" target="_blank">
                <img src="<?= e(product_image_url((string)$r['image_url'])) ?>" alt="<?= e($prodName) ?>"
                     class="h-12 w-12 rounded-lg border border-slate-200 object-cover shadow-sm hover:scale-105 transition-transform"
                     onerror="this.src='https://placehold.co/48x48/f1f5f9/94a3b8?text=?'">
              </a>
            <?php else: ?>
              <div class="h-12 w-12 rounded-lg border border-slate-200 bg-slate-100 flex items-center justify-center text-slate-300 text-xs">No img</div>
            <?php endif; ?>
          </td>
          <td class="px-4 py-3 font-semibold text-slate-900"><?= e($prodName) ?></td>
          <td class="px-4 py-3">
            <?php if (!empty($r['category_name'])): ?>
              <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700"><?= e($r['category_name']) ?></span>
            <?php else: ?>
              <span class="text-slate-300">—</span>
            <?php endif; ?>
          </td>
          <td class="px-4 py-3 text-sm text-slate-500 max-w-xs">
            <?= !empty($r['description']) ? '<span title="'.e($r['description']).'">'.e(mb_strimwidth($r['description'], 0, 60, '…')).'</span>' : '<span class="text-slate-300">—</span>' ?>
          </td>
          <?php if ($isAdmin): ?>
          <td class="px-4 py-3">
            <div class="flex items-center gap-2">
              <a href="?edit_id=<?= (int)$r['id'] ?>"
                 class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                Edit
              </a>
              <form method="post"
                    onsubmit="return confirm('Are you sure you want to delete this?')">
                <input type="hidden" name="action"     value="delete">
                <input type="hidden" name="product_id" value="<?= (int)$r['id'] ?>">
                <button type="submit"
                        class="inline-flex items-center rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 transition">
                  Delete
                </button>
              </form>
            </div>
          </td>
          <?php endif; ?>
        </tr>
      <?php endwhile; ?>
      <?php if (!$hasRows): ?>
        <tr>
          <td colspan="<?= $isAdmin ? 4 : 3 ?>"
              class="px-4 py-10 text-center text-slate-400">
            No products found. Add your first product above.
          </td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php if ($totalPages > 1): ?>
<div class="mt-4 flex items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-sm">
  <span><?= number_format($totalProducts) ?> products · page <?= $page ?> of <?= $totalPages ?></span>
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
<?php endif; ?>

<?php if ($isAdmin && $editProduct): ?>
<!-- ══════════════════ EDIT MODAL ══════════════════ -->
<div id="editModal"
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 px-4"
     onclick="if(event.target===this)window.location.href='products.php'">
  <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl" onclick="event.stopPropagation()">
    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
      <h3 class="text-lg font-bold text-slate-900">
        Edit Product <span class="text-slate-400">#<?= (int)$editProduct['id'] ?></span>
      </h3>
      <a href="products.php" class="text-2xl leading-none text-slate-400 hover:text-slate-600">&times;</a>
    </div>

    <form method="post" enctype="multipart/form-data" class="p-6">
      <input type="hidden" name="action"         value="edit">
      <input type="hidden" name="product_id"     value="<?= (int)$editProduct['id'] ?>">
      <input type="hidden" name="existing_image" value="<?= e($editProduct['image_url'] ?? '') ?>">

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600">Product Name <span class="text-rose-500">*</span></label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
                 name="name" required
                 value="<?= e($editProduct['product_name'] ?? $editProduct['name'] ?? '') ?>">
        </div>
        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600">Category <span class="text-rose-500">*</span></label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
                 name="category_name" required placeholder="Type category (e.g. Shirt)"
                 value="<?= e($editProduct['category_name'] ?? '') ?>">
        </div>
        <div class="col-span-2">
          <label class="mb-1 block text-xs font-semibold text-slate-600">Description</label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
                 name="description" value="<?= e($editProduct['description'] ?? '') ?>" placeholder="Short description">
        </div>
        <div class="col-span-2">
          <label class="mb-1 block text-xs font-semibold text-slate-600">
            New Image <span class="text-slate-400 font-normal">(optional)</span>
          </label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                 type="file" name="image_file" accept=".jpg,.jpeg,.png,.webp">
          <?php if (!empty($editProduct['image_url'])): ?>
            <div class="mt-2 flex items-center gap-2">
              <img src="<?= e(product_image_url((string)$editProduct['image_url'])) ?>"
                   class="h-10 w-10 rounded-md border border-slate-200 object-cover">
              <span class="text-xs text-slate-400">Current image — leave blank to keep</span>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="mt-5 flex justify-end gap-3 border-t border-slate-100 pt-4">
        <a href="products.php"
           class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition">
          Cancel
        </a>
        <button type="submit"
                class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700 transition">
          💾 Save Changes
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<script>
function openAddProductModal() {
  document.getElementById('addProductModal').classList.remove('hidden');
  document.getElementById('addProductModal').classList.add('flex');
}

function closeAddProductModal() {
  document.getElementById('addProductModal').classList.add('hidden');
  document.getElementById('addProductModal').classList.remove('flex');
}

// Close modal on Escape key
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    closeAddProductModal();
  }
});

<?php if ($mode === 'add'): ?>
window.addEventListener('load', openAddProductModal);
<?php endif; ?>

function prepareAddProductForm(form) {
  const name = form.querySelector('[name=name]');
  if (name && name.value.trim() === '') name.value = 'Untitled Product';
  return true;
}

// ── Product search ───────────────────────────────────────
(function () {
  const searchInput = document.getElementById('productSearchInput');
  const countEl = document.getElementById('productSearchCount');
  if (!searchInput) return;

  const tbody = document.querySelector('table tbody');
  if (!tbody) return;

  function getRows() {
    return Array.from(tbody.querySelectorAll('tr[data-product-name]'));
  }

  function updateCount(visible, total) {
    if (countEl) countEl.textContent = visible + ' of ' + total + ' product' + (total === 1 ? '' : 's');
  }

  function runSearch() {
    const q = searchInput.value.trim().toLowerCase();
    const rows = getRows();
    let visible = 0;

    rows.forEach(function (row) {
      const name = (row.getAttribute('data-product-name') || '').toLowerCase();
      const cat  = (row.getAttribute('data-product-category') || '').toLowerCase();
      const desc = (row.getAttribute('data-product-description') || '').toLowerCase();
      const match = q === '' || name.includes(q) || cat.includes(q) || desc.includes(q);
      row.style.display = match ? '' : 'none';
      if (match) visible++;
    });

    // Show/hide empty state
    let emptyRow = tbody.querySelector('tr.search-empty-state');
    if (visible === 0 && rows.length > 0) {
      if (!emptyRow) {
        emptyRow = document.createElement('tr');
        emptyRow.className = 'search-empty-state';
        emptyRow.innerHTML = '<td colspan="<?= $isAdmin ? 4 : 3 ?>" class="px-4 py-10 text-center text-slate-400">No products match your search.</td>';
        tbody.appendChild(emptyRow);
      }
      emptyRow.style.display = '';
    } else if (emptyRow) {
      emptyRow.style.display = 'none';
    }

    updateCount(visible, rows.length);
  }

  searchInput.addEventListener('input', runSearch);
  updateCount(getRows().length, getRows().length);
})();
</script>

<?php render_footer(); ?>