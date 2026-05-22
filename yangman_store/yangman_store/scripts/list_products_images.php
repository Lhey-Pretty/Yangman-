<?php
require __DIR__ . '/../includes/db.php';
$res = $conn->query("SELECT id, image_url, sku, product_name, name FROM products ORDER BY id ASC");
while ($r = $res->fetch_assoc()) {
    echo sprintf("id=%d image=%s sku=%s name=%s\n", $r['id'], $r['image_url'] ?? '', $r['sku'] ?? '', $r['product_name'] ?? $r['name'] ?? '');
}
?>