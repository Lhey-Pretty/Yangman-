<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
$sel = $conn->query("SELECT * FROM products WHERE deleted_at IS NOT NULL ORDER BY id ASC");
$rows = [];
while ($r = $sel->fetch_assoc()) $rows[] = $r;
$backupJsonFile = $backupDir . "/products_deleted_backup_{$date}.json";
$rollbackSqlFile = $backupDir . "/products_deleted_rollback_{$date}.sql";
file_put_contents($backupJsonFile, json_encode($rows, JSON_PRETTY_PRINT));

$rollbackSql = "-- Rollback: restore original deleted_at and is_active values for backed-up products\n";
foreach ($rows as $r) {
    $id = (int)$r['id'];
    $deleted_at = $r['deleted_at'] === null ? 'NULL' : "'" . $conn->real_escape_string($r['deleted_at']) . "'";
    $is_active = isset($r['is_active']) ? (int)$r['is_active'] : 0;
    $rollbackSql .= "UPDATE products SET deleted_at = {$deleted_at}, is_active = {$is_active} WHERE id = {$id};\n";
}
file_put_contents($rollbackSqlFile, $rollbackSql);

echo "Backed up " . count($rows) . " soft-deleted product rows to: {$backupJsonFile}\n";
echo "Rollback SQL written to: {$rollbackSqlFile}\n";

// Perform restore
$before = (int)($conn->query("SELECT COUNT(*) AS c FROM products WHERE deleted_at IS NULL")->fetch_assoc()['c'] ?? 0);
$upd = $conn->query("UPDATE products SET deleted_at = NULL, is_active = 1 WHERE deleted_at IS NOT NULL");
$affected = $conn->affected_rows;
$after = (int)($conn->query("SELECT COUNT(*) AS c FROM products WHERE deleted_at IS NULL")->fetch_assoc()['c'] ?? 0);

if ($upd === false) {
    echo "Restore failed: " . $conn->error . "\n";
    exit(1);
}

echo "Restored products: {$affected}\n";
echo "Active before: {$before}, active after: {$after}\n";
?>