<?php
require __DIR__ . '/../includes/db.php';

$productId = 1;
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$product = null;
$stmt = $conn->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $productId);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    echo "Product not found.\n";
    exit(1);
}

$productVariants = [];
$res = $conn->query('SELECT * FROM product_variants WHERE product_id = ' . (int)$productId);
while ($res && $row = $res->fetch_assoc()) {
    $productVariants[] = $row;
}

$cartItems = [];
$res = $conn->query('SELECT * FROM cart_items WHERE product_id = ' . (int)$productId);
while ($res && $row = $res->fetch_assoc()) {
    $cartItems[] = $row;
}

$inventoryRows = [];
$res = $conn->query('SELECT * FROM inventory WHERE product_id = ' . (int)$productId);
while ($res && $row = $res->fetch_assoc()) {
    $inventoryRows[] = $row;
}

$productChangeRequests = [];
$res = $conn->query('SELECT * FROM product_change_requests WHERE product_id = ' . (int)$productId);
while ($res && $row = $res->fetch_assoc()) {
    $productChangeRequests[] = $row;
}

$backupPayload = [
    'product' => $product,
    'product_variants' => $productVariants,
    'cart_items' => $cartItems,
    'inventory' => $inventoryRows,
    'product_change_requests' => $productChangeRequests,
];

$backupFile = $backupDir . "/hard_delete_classic_tee_backup_{$date}.json";
file_put_contents($backupFile, json_encode($backupPayload, JSON_PRETTY_PRINT));

$rollbackFile = $backupDir . "/hard_delete_classic_tee_rollback_{$date}.sql";
$rollbackSql = "START TRANSACTION;\n";
foreach (['product_change_requests', 'inventory', 'cart_items', 'product_variants'] as $table) {
    foreach ($backupPayload[$table] as $row) {
        $cols = [];
        $vals = [];
        foreach ($row as $key => $value) {
            $cols[] = '`' . str_replace('`', '``', $key) . '`';
            if ($value === null) {
                $vals[] = 'NULL';
            } else {
                $vals[] = "'" . $conn->real_escape_string((string)$value) . "'";
            }
        }
        $rollbackSql .= 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
    }
}
{
    $cols = [];
    $vals = [];
    foreach ($backupPayload['product'] as $key => $value) {
        $cols[] = '`' . str_replace('`', '``', $key) . '`';
        if ($value === null) {
            $vals[] = 'NULL';
        } else {
            $vals[] = "'" . $conn->real_escape_string((string)$value) . "'";
        }
    }
    $rollbackSql .= 'INSERT INTO products (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
}
$rollbackSql .= "COMMIT;\n";
file_put_contents($rollbackFile, $rollbackSql);

$conn->begin_transaction();
try {
    if (count($backupPayload['product_change_requests']) > 0) {
        $conn->query('DELETE FROM product_change_requests WHERE product_id = ' . (int)$productId);
    }
    if (count($backupPayload['inventory']) > 0) {
        $conn->query('DELETE FROM inventory WHERE product_id = ' . (int)$productId);
    }
    if (count($backupPayload['cart_items']) > 0) {
        $conn->query('DELETE FROM cart_items WHERE product_id = ' . (int)$productId);
    }
    if (count($backupPayload['product_variants']) > 0) {
        $conn->query('DELETE FROM product_variants WHERE product_id = ' . (int)$productId);
    }
    $conn->query('DELETE FROM products WHERE id = ' . (int)$productId . ' LIMIT 1');
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    echo 'Delete failed: ' . $e->getMessage() . "\n";
    exit(1);
}

echo 'Deleted product: 1' . "\n";
echo 'Deleted product_variants: ' . count($backupPayload['product_variants']) . "\n";
echo 'Deleted cart_items: ' . count($backupPayload['cart_items']) . "\n";
echo 'Deleted inventory: ' . count($backupPayload['inventory']) . "\n";
echo 'Deleted product_change_requests: ' . count($backupPayload['product_change_requests']) . "\n";
echo "Backup JSON: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";
?>