<?php
require __DIR__ . '/../includes/db.php';

$productIds = [41, 42];
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$rows = [];
foreach ($productIds as $productId) {
    $stmt = $conn->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        echo "Product id {$productId} not found.\n";
        continue;
    }

    $rows[] = $row;
}

if (count($rows) === 0) {
    echo "No products found to delete.\n";
    exit(0);
}

$backupFile = $backupDir . "/hard_delete_screenshot_products_backup_{$date}.json";
file_put_contents($backupFile, json_encode($rows, JSON_PRETTY_PRINT));

$rollbackFile = $backupDir . "/hard_delete_screenshot_products_rollback_{$date}.sql";
$rollbackSql = "START TRANSACTION;\n";
foreach ($rows as $row) {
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
    $rollbackSql .= 'INSERT INTO products (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
}
$maxId = 0;
foreach ($rows as $row) {
    $maxId = max($maxId, (int)($row['id'] ?? 0));
}
$rollbackSql .= 'ALTER TABLE products AUTO_INCREMENT = ' . ($maxId + 1) . ";\nCOMMIT;\n";
file_put_contents($rollbackFile, $rollbackSql);

$conn->begin_transaction();
try {
    foreach ($rows as $row) {
        $productId = (int)$row['id'];
        $imageUrl = trim((string)($row['image_url'] ?? ''));
        if ($imageUrl !== '') {
            $relative = ltrim($imageUrl, '/');
            if (strpos($relative, '../') === 0) {
                $relative = preg_replace('#^(\.\./)+#', '', $relative);
            }
            $localPath = __DIR__ . '/../public/' . $relative;
            if (is_file($localPath)) {
                unlink($localPath);
            }
        }
        $stmt = $conn->prepare('DELETE FROM products WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $productId);
        $stmt->execute();
        $stmt->close();
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    echo 'Delete failed: ' . $e->getMessage() . "\n";
    exit(1);
}

echo 'Deleted products: ' . count($rows) . "\n";
echo "Backup JSON: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";
?>