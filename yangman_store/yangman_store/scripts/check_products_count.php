<?php
require __DIR__ . '/../includes/db.php';
$res = $conn->query("SELECT COUNT(*) AS c FROM products WHERE deleted_at IS NULL");
$c = $res ? (int)($res->fetch_assoc()['c'] ?? 0) : 0;
echo "products_count:" . $c . "\n";
$res2 = $conn->query("SELECT COUNT(*) AS c_total FROM products");
$c2 = $res2 ? (int)($res2->fetch_assoc()['c_total'] ?? 0) : 0;
echo "products_total_rows:" . $c2 . "\n";
$sample = $conn->query("SELECT id, sku, COALESCE(NULLIF(product_name,''), name, '') AS product_name, COALESCE(price, base_price, 0) AS price FROM products WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 5");
while ($r = $sample->fetch_assoc()) {
    echo sprintf("id=%d sku=%s name=%s price=%s\n", $r['id'], $r['sku'], $r['product_name'], $r['price']);
}
?>