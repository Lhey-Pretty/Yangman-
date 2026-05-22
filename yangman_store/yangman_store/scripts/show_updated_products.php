<?php
require __DIR__ . '/../includes/db.php';
$backupFile = __DIR__ . '/backups/products_updated_backup_20260514_035528.json';
if (!file_exists($backupFile)) { echo "Backup file not found: {$backupFile}\n"; exit(1); }
$orig = json_decode(file_get_contents($backupFile), true);
$ids = array_map(function($r){ return (int)$r['id']; }, $orig);
if (count($ids) === 0) { echo "No ids\n"; exit; }
$sql = 'SELECT id, sku, product_name, name, price, base_price, description, image_url FROM products WHERE id IN (' . implode(',', $ids) . ') ORDER BY id ASC';
$res = $conn->query($sql);
while ($r = $res->fetch_assoc()) {
    echo sprintf("id=%d sku=%s product_name=%s name=%s price=%s image=%s\n", $r['id'], $r['sku'] ?? '', $r['product_name'] ?? '', $r['name'] ?? '', $r['price'] ?? '', $r['image_url'] ?? '');
    if (!empty($r['description'])) echo "  description: " . $r['description'] . "\n";
}
?>