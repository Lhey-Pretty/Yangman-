<?php
require __DIR__ . '/../includes/db.php';

$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$tables = ['payments', 'customization_requests', 'order_items', 'orders'];
$backupPayload = [];

foreach ($tables as $table) {
    $res = $conn->query('SELECT * FROM ' . $table);
    $rows = [];
    while ($res && $row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $backupPayload[$table] = $rows;
}

$backupFile = $backupDir . "/delete_all_orders_backup_{$date}.json";
file_put_contents($backupFile, json_encode($backupPayload, JSON_PRETTY_PRINT));

$rollbackFile = $backupDir . "/delete_all_orders_rollback_{$date}.sql";
$rollbackSql = "START TRANSACTION;\n";

foreach (array_reverse($tables) as $table) {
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

$maxId = 0;
foreach ($backupPayload['orders'] as $row) {
    $maxId = max($maxId, (int)($row['id'] ?? 0));
}
$rollbackSql .= 'ALTER TABLE orders AUTO_INCREMENT = ' . ($maxId + 1) . ";\nCOMMIT;\n";
file_put_contents($rollbackFile, $rollbackSql);

$conn->begin_transaction();
try {
    $conn->query('DELETE FROM payments');
    $conn->query('DELETE FROM customization_requests');
    $conn->query('DELETE FROM order_items');
    $conn->query('DELETE FROM orders');
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    echo 'Delete failed: ' . $e->getMessage() . "\n";
    exit(1);
}

echo 'Deleted orders: ' . count($backupPayload['orders']) . "\n";
echo 'Deleted order_items: ' . count($backupPayload['order_items']) . "\n";
echo 'Deleted customization_requests: ' . count($backupPayload['customization_requests']) . "\n";
echo 'Deleted payments: ' . count($backupPayload['payments']) . "\n";
echo "Backup JSON: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";
?>