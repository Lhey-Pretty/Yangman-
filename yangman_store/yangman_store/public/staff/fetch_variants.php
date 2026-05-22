<?php
// ============================================================
// fetch_variants.php
// Endpoint to fetch product variants (sizes) for dynamic loading
// ============================================================
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';

require_login();
require_role(['super_admin', 'admin', 'staff', 'cashier']);

header('Content-Type: text/html; charset=utf-8');

$productId = (int)($_GET['product_id'] ?? 0);

if ($productId <= 0) {
  echo '';
  exit;
}

// Fetch variants for the product
$stmt = $conn->prepare('
  SELECT pv.id, pv.size, pv.color, pv.extra_price 
  FROM product_variants pv
  WHERE pv.product_id = ?
  ORDER BY pv.size ASC, pv.color ASC
');
$stmt->bind_param('i', $productId);
$stmt->execute();
$result = $stmt->get_result();

$output = '';
while ($row = $result->fetch_assoc()) {
  $variantId = (int)$row['id'];
  $size = htmlspecialchars($row['size'] ?? '', ENT_QUOTES);
  $color = htmlspecialchars($row['color'] ?? '', ENT_QUOTES);
  $extra = (float)($row['extra_price'] ?? 0);
  $label = $size . ($color ? ' (' . $color . ')' : '');
  if ($extra > 0) {
    $label .= ' +₱' . number_format($extra, 2);
  }
  $output .= '<option value="' . $variantId . '">' . $label . '</option>';
}

$stmt->close();

// Only echo actual product variant options. Admin should manage sizes via admin UI.
echo $output;
