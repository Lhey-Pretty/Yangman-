<?php
require __DIR__ . '/../includes/db.php';

$backupFile = __DIR__ . '/backups/products_full_backup_20260514_034312.json';
if (!file_exists($backupFile)) {
    echo "Backup file not found: {$backupFile}\n";
    exit(1);
}

$data = json_decode(file_get_contents($backupFile), true);
if (!is_array($data)) {
    echo "Invalid backup JSON.\n";
    exit(1);
}

$wantedIds = [1, 41, 42];
$rows = [];
foreach ($data as $row) {
    $id = (int)($row['id'] ?? 0);
    if (in_array($id, $wantedIds, true)) {
        $rows[$id] = $row;
    }
}

foreach ($wantedIds as $id) {
    if (!isset($rows[$id])) {
        echo "Missing backup row for id {$id}.\n";
        exit(1);
    }
}

$date = date('Ymd_His');
$outDir = __DIR__ . '/backups';
if (!is_dir($outDir)) mkdir($outDir, 0755, true);

$restoreBackupFile = $outDir . "/restore_missing_products_backup_{$date}.json";
$restoreRollbackFile = $outDir . "/restore_missing_products_rollback_{$date}.sql";
file_put_contents($restoreBackupFile, json_encode($rows, JSON_PRETTY_PRINT));

$rollbackSql = "-- Rollback SQL for restored missing products\nSTART TRANSACTION;\n";
$restored = 0;

foreach ($wantedIds as $id) {
    $row = $rows[$id];
    $check = $conn->prepare('SELECT id FROM products WHERE id = ? LIMIT 1');
    $check->bind_param('i', $id);
    $check->execute();
    $exists = $check->get_result()->fetch_assoc();
    $check->close();

    if ($exists) {
        echo "id {$id} already exists, skipping.\n";
        continue;
    }

    $columns = [];
    $values = [];
    foreach ($row as $key => $value) {
        $columns[] = '`' . str_replace('`', '``', $key) . '`';
        if ($value === null) {
            $values[] = 'NULL';
        } else {
            $values[] = "'" . $conn->real_escape_string((string)$value) . "'";
        }
    }

    $sql = 'INSERT INTO products (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ')';
    if ($conn->query($sql)) {
        $restored++;
        $rollbackSql .= 'DELETE FROM products WHERE id = ' . (int)$id . ";\n";
    } else {
        echo "Failed to restore id {$id}: " . $conn->error . "\n";
    }
}

$rollbackSql .= "COMMIT;\n";
file_put_contents($restoreRollbackFile, $rollbackSql);

echo "Restored products: {$restored}\n";
echo "Backup JSON: {$restoreBackupFile}\n";
echo "Rollback SQL: {$restoreRollbackFile}\n";
?>