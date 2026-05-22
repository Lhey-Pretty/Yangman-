<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin','admin']);

$user    = current_user();
$isSuperAdmin = has_role(['super_admin']);
$isAdmin = has_role(['admin']);
$isStaff = has_role(['staff']);
$isCashier = has_role(['cashier']);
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

function text_preview(string $value, int $limit = 60): string {
  if ($value === '') {
    return '';
  }
  if (function_exists('mb_strimwidth')) {
    return mb_strimwidth($value, 0, $limit, '…');
  }
  if (strlen($value) <= $limit) {
    return $value;
  }
  return substr($value, 0, max(0, $limit - 1)) . '...';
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

  // helper: create a product change request when an admin (non-super) submits
  $create_change_request = function(mysqli $conn, string $actionType, ?int $productId, $payload) use ($user) {
    $pjson = $payload === null ? null : json_encode($payload);
    $stmt = $conn->prepare('INSERT INTO product_change_requests (product_id, action, payload, requested_by, requested_by_role) VALUES (?,?,?,?,?)');
    if (!$stmt) return false;
    $role = $user['role'] ?? '';
    $stmt->bind_param('issis', $productId, $actionType, $pjson, $user['id'], $role);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
  };

  // ── VARIANT CRUD ─────────────────────────────────────
  if ($action === 'add_variant' && ($isSuperAdmin || $isAdmin)) {
    $parentId = (int)($_POST['product_id'] ?? 0);
    $vsize = trim($_POST['variant_size'] ?? '');
    $vcolor = trim($_POST['variant_color'] ?? '');
    $vprice = (float)($_POST['variant_extra_price'] ?? 0);
    if ($parentId <= 0 || $vsize === '') {
      $msg = 'Please provide product and size for variant.';
      $msgType = 'error';
    } else {
      if ($isSuperAdmin) {
        $ins = $conn->prepare('INSERT INTO product_variants (product_id, size, color, extra_price) VALUES (?, ?, ?, ?)');
        $ins->bind_param('issd', $parentId, $vsize, $vcolor, $vprice);
        if ($ins->execute()) {
          write_audit_log($conn, 'CREATE_VARIANT', 'product_variants', (int)$conn->insert_id, ['product_id' => $parentId, 'size' => $vsize, 'color' => $vcolor, 'extra_price' => $vprice]);
          $msg = 'Variant added.';
        } else {
          if ($conn->errno === 1062) {
            $msg = 'Variant already exists for that size/color.';
          } else {
            $msg = 'Failed to add variant: ' . $conn->error;
          }
          $msgType = 'error';
        }
        $ins->close();
      } else {
        $payload = ['product_id' => $parentId, 'size' => $vsize, 'color' => $vcolor, 'extra_price' => $vprice];
        if ($create_change_request($conn, 'create_variant', $parentId, $payload)) {
          $msg = 'Variant change request submitted for approval.';
        } else {
          $msg = 'Failed to submit change request.';
          $msgType = 'error';
        }
      }
    }
  }

  if ($action === 'delete_variant' && ($isSuperAdmin || $isAdmin)) {
    $variantId = (int)($_POST['variant_id'] ?? 0);
    $parentId = (int)($_POST['product_id'] ?? 0);
    if ($variantId > 0 && $parentId > 0) {
      if ($isSuperAdmin) {
        $d = $conn->prepare('DELETE FROM product_variants WHERE id=? AND product_id=? LIMIT 1');
        $d->bind_param('ii', $variantId, $parentId);
        if ($d->execute() && $d->affected_rows > 0) {
          write_audit_log($conn, 'DELETE_VARIANT', 'product_variants', $variantId, ['product_id' => $parentId]);
          $msg = 'Variant deleted.';
        } else {
          $msg = 'Variant not found or could not be deleted.';
          $msgType = 'error';
        }
        $d->close();
      } else {
        $payload = ['variant_id' => $variantId, 'product_id' => $parentId];
        if ($create_change_request($conn, 'delete_variant', $parentId, $payload)) {
          $msg = 'Variant delete request submitted for approval.';
        } else {
          $msg = 'Failed to submit change request.';
          $msgType = 'error';
        }
      }
    } else {
      $msg = 'Invalid variant.';
      $msgType = 'error';
    }
  }

  if ($action === 'edit_variant' && ($isSuperAdmin || $isAdmin)) {
    $variantId = (int)($_POST['variant_id'] ?? 0);
    $parentId = (int)($_POST['product_id'] ?? 0);
    $vsize = trim($_POST['variant_size'] ?? '');
    $vcolor = trim($_POST['variant_color'] ?? '');
    $vprice = (float)($_POST['variant_extra_price'] ?? 0);
    if ($variantId <= 0 || $parentId <= 0 || $vsize === '') {
      $msg = 'Please provide valid variant data.';
      $msgType = 'error';
    } else {
      if ($isSuperAdmin) {
        $u = $conn->prepare('UPDATE product_variants SET size=?, color=?, extra_price=? WHERE id=? AND product_id=? LIMIT 1');
        $u->bind_param('ssddi', $vsize, $vcolor, $vprice, $variantId, $parentId);
        if ($u->execute() && $u->affected_rows >= 0) {
          write_audit_log($conn, 'UPDATE_VARIANT', 'product_variants', $variantId, ['product_id' => $parentId, 'size' => $vsize, 'color' => $vcolor, 'extra_price' => $vprice]);
          $msg = 'Variant updated.';
        } else {
          $msg = 'Failed to update variant: ' . $conn->error;
          $msgType = 'error';
        }
        $u->close();
      } else {
        $payload = ['variant_id' => $variantId, 'product_id' => $parentId, 'size' => $vsize, 'color' => $vcolor, 'extra_price' => $vprice];
        if ($create_change_request($conn, 'update_variant', $parentId, $payload)) {
          $msg = 'Variant update request submitted for approval.';
        } else {
          $msg = 'Failed to submit change request.';
          $msgType = 'error';
        }
      }
    }
  }

    // ── SOFT DELETE (admin only) ─────────────────────────────
    if ($action === 'delete' && ($isSuperAdmin || $isAdmin)) {
        $delId = (int)($_POST['product_id'] ?? 0);
        if ($delId > 0) {
        if ($isSuperAdmin) {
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
        } else {
          $payload = ['product_id' => $delId];
          if ($create_change_request($conn, 'delete_product', $delId, $payload)) {
            $msg = 'Product delete request submitted for approval.';
          } else {
            $msg = 'Failed to submit change request.';
            $msgType = 'error';
          }
        }
        }
    }

    // ── EDIT / UPDATE (admin only) ───────────────────────────
    elseif ($action === 'edit' && ($isSuperAdmin || $isAdmin)) {
        $editId = (int)($_POST['product_id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $descr  = trim($_POST['description'] ?? '');
        $postedCategoryName = trim($_POST['category_name'] ?? '');
        $sku    = 'MTO-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $size   = '';
        $color  = '';
        $price  = (float)($_POST['price'] ?? 0);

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
                  if ($isSuperAdmin) {
                    if ($stmt->execute()) {
                        write_audit_log($conn, 'UPDATE_PRODUCT', 'products', $editId, [
                        'sku' => $sku, 'name' => $name,
                        'description' => $descr,
                        'image_url' => $imageUrl,
                          'category_id' => $effectiveCategoryId,
                        ]);
                      $msg = 'Product updated successfully.';

                      if (!empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                                      $fetch = $conn->prepare('SELECT p.id, p.sku, COALESCE(NULLIF(p.product_name,""), p.name, "") AS product_name, COALESCE(p.description, "") AS description, COALESCE(p.price, p.base_price, 0) AS price, p.image_url, COALESCE(c.category_name, "") AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ? LIMIT 1');
                        $fetch->bind_param('i', $editId);
                        $fetch->execute();
                        $updatedProduct = $fetch->get_result()->fetch_assoc() ?: null;
                        $fetch->close();
                        header('Content-Type: application/json');
                        echo json_encode(['success' => true, 'message' => $msg, 'product' => $updatedProduct]);
                        exit;
                      }
                    } else {
                        $msg     = 'Update failed: ' . $conn->error;
                        $msgType = 'error';

                        if (!empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                          header('Content-Type: application/json');
                          echo json_encode(['success' => false, 'message' => $msg]);
                          exit;
                        }
                    }
                    $stmt->close();
                  } else {
                    // admin -> create change request
                    $payload = [
                      'product_id' => $editId,
                      'sku' => $sku,
                      'name' => $name,
                      'description' => $descr,
                      'image_url' => $imageUrl,
                      'category_id' => $effectiveCategoryId,
                    ];
                    if ($create_change_request($conn, 'update_product', $editId, $payload)) {
                      $msg = 'Product update request submitted for approval.';

                      if (!empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => true, 'message' => $msg, 'product' => null]);
                        exit;
                      }
                    } else {
                      $msg = 'Failed to submit change request.';
                      $msgType = 'error';

                      if (!empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => false, 'message' => $msg]);
                        exit;
                      }
                    }
                  }
            }
        }
    }

    // ── ADD NEW PRODUCT ──────────────────────────────────────
    else {
      $sku      = 'MTO-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
      $name     = trim($_POST['name']         ?? '');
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

$stockTotals = [];
$legacyTotals = [];
$variantCounts = [];
$breakdownByProduct = [];

  $page    = max(1, (int)($_GET['page'] ?? 1));
  $perPage = 6;
  $offset  = ($page - 1) * $perPage;
  $searchQ = trim($_GET['q'] ?? '');

  $whereClause = 'p.deleted_at IS NULL';
  $searchParams = [];
  $searchTypes  = '';
  if ($searchQ !== '') {
    $like = '%' . $searchQ . '%';
    $whereClause .= ' AND (COALESCE(NULLIF(p.product_name,""), p.name, "") LIKE ? OR COALESCE(c.category_name, "") LIKE ? OR COALESCE(p.description, "") LIKE ?)';
    $searchParams = [$like, $like, $like];
    $searchTypes  = 'sss';
  }

  $countStmt = $conn->prepare('SELECT COUNT(*) c FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE ' . $whereClause);
  if ($searchParams) { $countStmt->bind_param($searchTypes, ...$searchParams); }
  $countStmt->execute();
  $totalProducts = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
  $countStmt->close();

  $totalPages = max(1, (int)ceil($totalProducts / $perPage));
  if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
  }

// ── Fetch product list ───────────────────────────────────────
$rowStmt = $conn->prepare(
  'SELECT p.id, p.sku,
  COALESCE(NULLIF(p.product_name,""), p.name, "") AS product_name,
  COALESCE(p.description, "") AS description,
  COALESCE(p.price, p.base_price, 0) AS price,
  p.is_active,
  p.image_url,
  COALESCE(c.category_name, "") AS category_name
   FROM products p
   LEFT JOIN categories c ON c.id = p.category_id
   WHERE ' . $whereClause . '
  ORDER BY p.id DESC
  LIMIT ? OFFSET ?'
);
$rowParams = array_merge($searchParams, [$perPage, $offset]);
$rowTypes  = $searchTypes . 'ii';
$rowStmt->bind_param($rowTypes, ...$rowParams);
$rowStmt->execute();
$rows = $rowStmt->get_result();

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
        <input type="hidden" name="sku" value="">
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
<!-- ══════════════════ SEARCH BAR (server-side) ══════════════════ -->
<form method="get" class="mt-4 flex flex-wrap items-center gap-3">
  <?php if ($mode === 'view'): ?><input type="hidden" name="mode" value="view"><?php endif; ?>
  <input type="search" name="q"
    class="w-full sm:w-80 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
    placeholder="Search by name, category, or description…"
    value="<?= e($searchQ) ?>"
    autocomplete="off">
  <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" type="submit">Search</button>
  <?php if ($searchQ !== ''): ?>
    <a href="?<?= $mode === 'view' ? 'mode=view' : '' ?>" class="text-sm text-slate-500 hover:underline">Clear</a>
  <?php endif; ?>
  <span class="text-sm text-slate-500"><?= number_format($totalProducts) ?> product(s)</span>
</form>

<!-- ══════════════════ PRODUCT TABLE ══════════════════ -->
<section class="mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-100 text-slate-700">
        <tr>
          <th class="px-4 py-3 text-left font-semibold">Image</th>
          <th class="px-4 py-3 text-left font-semibold">SKU</th>
          <th class="px-4 py-3 text-left font-semibold">Product</th>
          <th class="px-4 py-3 text-left font-semibold">Price</th>
          <th class="px-4 py-3 text-left font-semibold">Category</th>
          <th class="px-4 py-3 text-left font-semibold">Description</th>
          <?php if ($isAdmin || $isSuperAdmin): ?>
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
          <tr class="hover:bg-slate-50" data-product-id="<?= (int)$r['id'] ?>" data-product-name="<?= e($prodName) ?>" data-product-price="<?= e((string)($r['price'] ?? '')) ?>" data-product-category="<?= e($r['category_name'] ?? '') ?>" data-product-description="<?= e($r['description'] ?? '') ?>" data-product-image="<?= e((string)($r['image_url'] ?? '')) ?>">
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
          <td class="px-4 py-3 text-xs text-slate-500"><?= e($r['sku'] ?? '') ?></td>
          <td class="px-4 py-3 font-semibold text-slate-900"><?= e($prodName) ?></td>
          <td class="px-4 py-3 text-slate-700 font-medium"><?= e(number_format((float)($r['price'] ?? 0), 2)) ?></td>
          <td class="px-4 py-3">
            <?php if (!empty($r['category_name'])): ?>
              <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700"><?= e($r['category_name']) ?></span>
            <?php else: ?>
              <span class="text-slate-300">—</span>
            <?php endif; ?>
          </td>
          <td class="px-4 py-3 text-sm text-slate-500 max-w-xs">
            <?= !empty($r['description']) ? '<span title="'.e($r['description']).'">'.e(text_preview((string)$r['description'], 60)).'</span>' : '<span class="text-slate-300">—</span>' ?>
          </td>
          <?php if ($isAdmin || $isSuperAdmin): ?>
          <td class="px-4 py-3">
            <div class="flex items-center gap-3">
              <a href="#" class="openEditProductBtn font-semibold text-slate-900 hover:underline">Edit</a>
              <form method="post" onsubmit="return confirm('Are you sure you want to delete this?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="product_id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="font-semibold text-rose-600 hover:underline">Delete</button>
              </form>
            </div>
          </td>
          <?php endif; ?>
        </tr>
      <?php endwhile; ?>
      <?php if (!$hasRows): ?>
        <tr>
          <td colspan="<?= ($isAdmin || $isSuperAdmin) ? 7 : 6 ?>"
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

<!-- ══════════════════ EDIT MODAL ══════════════════ -->
<div id="editModal"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 px-4"
     onclick="if(event.target===this)closeEditProductModal()">
  <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl" onclick="event.stopPropagation()">
    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
      <h3 class="text-lg font-bold text-slate-900">Edit Product</h3>
      <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-600 close-edit-product-modal">&times;</button>
    </div>

    <form method="post" enctype="multipart/form-data" class="p-6" id="editProductForm">
      <input type="hidden" name="action"         value="edit">
      <input type="hidden" name="product_id"     id="editProductId" value="">
      <input type="hidden" name="existing_image" id="editExistingImage" value="">

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600">Product Name <span class="text-rose-500">*</span></label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
                 name="name" id="editProductName" required>
        </div>
        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600">Category <span class="text-rose-500">*</span></label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
                 name="category_name" id="editProductCategory" required placeholder="Type category (e.g. Shirt)">
        </div>
        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600">Price</label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
                 name="price" id="editProductPrice" type="number" step="0.01" min="0" placeholder="0.00">
        </div>
        <div class="col-span-2">
          <label class="mb-1 block text-xs font-semibold text-slate-600">Description</label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-slate-400"
                 name="description" id="editProductDescription" placeholder="Short description">
        </div>
        <div class="col-span-2">
          <label class="mb-1 block text-xs font-semibold text-slate-600">
            New Image <span class="text-slate-400 font-normal">(optional)</span>
          </label>
          <input class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                 type="file" name="image_file" accept=".jpg,.jpeg,.png,.webp">
          <div id="editProductImagePreview" class="mt-2 hidden items-center gap-2">
            <img id="editProductImageThumb" src="" class="h-10 w-10 rounded-md border border-slate-200 object-cover">
            <span class="text-xs text-slate-400">Current image — leave blank to keep</span>
          </div>
        </div>
      </div>

      <div class="mt-5 flex justify-end gap-3 border-t border-slate-100 pt-4">
        <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition close-edit-product-modal">
          Cancel
        </button>
        <button type="submit"
                class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700 transition">
          Save Changes
        </button>
      </div>
    </form>
  </div>
</div>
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

function openEditProductModal(btn) {
  const row = btn.closest('tr');
  if (!row) return;

  const modal = document.getElementById('editModal');
  const productId = document.getElementById('editProductId');
  const existingImage = document.getElementById('editExistingImage');
  const nameInput = document.getElementById('editProductName');
  const categoryInput = document.getElementById('editProductCategory');
  const descriptionInput = document.getElementById('editProductDescription');
  const previewWrap = document.getElementById('editProductImagePreview');
  const previewThumb = document.getElementById('editProductImageThumb');

  if (productId) productId.value = row.getAttribute('data-product-id') || '';
  if (existingImage) existingImage.value = row.getAttribute('data-product-image') || '';
  if (nameInput) nameInput.value = row.getAttribute('data-product-name') || '';
  if (categoryInput) categoryInput.value = row.getAttribute('data-product-category') || '';
  if (descriptionInput) descriptionInput.value = row.getAttribute('data-product-description') || '';
  const priceInput = document.getElementById('editProductPrice');
  if (priceInput) priceInput.value = row.getAttribute('data-product-price') || '';

  const imagePath = row.getAttribute('data-product-image') || '';
  if (imagePath && previewWrap && previewThumb) {
    previewThumb.src = imagePath.startsWith('http') ? imagePath : '<?= e(app_url('')) ?>/' + imagePath.replace(/^\/+/, '');
    previewWrap.classList.remove('hidden');
    previewWrap.classList.add('flex');
  } else if (previewWrap) {
    previewWrap.classList.add('hidden');
    previewWrap.classList.remove('flex');
  }

  modal.classList.remove('hidden');
  modal.classList.add('flex');
}

function closeEditProductModal() {
  const modal = document.getElementById('editModal');
  if (!modal) return;
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}

function formatPrice(value) {
  const n = Number(value);
  if (Number.isNaN(n)) return '';
  return '₱' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const editProductForm = document.getElementById('editProductForm');
if (editProductForm) {
  editProductForm.addEventListener('submit', async function(e) {
    e.preventDefault();
    const formData = new FormData(editProductForm);
    formData.append('ajax', '1');

    try {
      const res = await fetch('products.php', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin'
      });
      const data = await res.json();
      if (!data.success) {
        alert(data.message || 'Save failed');
        return;
      }

      const product = data.product;
      if (product) {
        const row = document.querySelector('tr[data-product-id="' + product.id + '"]');
        if (row) {
          row.setAttribute('data-product-name', product.product_name || '');
              row.setAttribute('data-product-price', product.price || '');
              row.setAttribute('data-product-category', product.category_name || '');
              row.setAttribute('data-product-description', product.description || '');
              row.setAttribute('data-product-image', product.image_url || '');

              const cells = row.querySelectorAll('td');
              if (cells.length >= 6) {
                const imageCell = cells[0];
                const skuCell = cells[1];
                const nameCell = cells[2];
                const priceCell = cells[3];
                const categoryCell = cells[4];
                const descriptionCell = cells[5];

                skuCell.textContent = product.sku || '';
                nameCell.textContent = product.product_name || '';
                priceCell.textContent = product.price !== undefined && product.price !== null ? formatPrice(product.price) : '';
                categoryCell.innerHTML = product.category_name ? '<span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700">' + product.category_name + '</span>' : '<span class="text-slate-300">—</span>';
                descriptionCell.innerHTML = product.description ? '<span title="' + product.description.replace(/"/g, '&quot;') + '">' + product.description + '</span>' : '<span class="text-slate-300">—</span>';

                if (product.image_url) {
                  const url = product.image_url.startsWith('http') ? product.image_url : '<?= e(app_url('')) ?>/' + product.image_url.replace(/^\/+/, '');
                  imageCell.innerHTML = '<a href="' + url + '" target="_blank"><img src="' + url + '" alt="' + (product.product_name || '') + '" class="h-12 w-12 rounded-lg border border-slate-200 object-cover shadow-sm hover:scale-105 transition-transform"></a>';
                }
              }
        }
      }

      closeEditProductModal();
      alert(data.message || 'Product updated successfully.');
    } catch (err) {
      alert('Unable to save changes.');
    }
  });
}

document.querySelectorAll('.openEditProductBtn').forEach(btn => {
  btn.addEventListener('click', function(e) {
    e.preventDefault();
    openEditProductModal(btn);
  });
});

document.querySelectorAll('.close-edit-product-modal').forEach(btn => {
  btn.addEventListener('click', closeEditProductModal);
});

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    closeAddProductModal();
    closeEditProductModal();
  }
});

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
        const colspan = <?= ($isAdmin || $isSuperAdmin) ? 7 : 6 ?>;
        emptyRow.innerHTML = '<td colspan="' + colspan + '" class="px-4 py-10 text-center text-slate-400">No products match your search.</td>';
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