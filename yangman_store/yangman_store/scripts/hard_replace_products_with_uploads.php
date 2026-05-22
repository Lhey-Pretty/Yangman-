<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

// --- Get product table columns
$colsRes = $conn->query("SHOW COLUMNS FROM products");
$cols = [];
$colsMeta = [];
while ($c = $colsRes->fetch_assoc()) {
    $cols[] = $c['Field'];
    $colsMeta[$c['Field']] = [
        'Type' => $c['Type'],
        'Null' => $c['Null'],
        'Default' => $c['Default'],
        'Extra' => $c['Extra']
    ];
}

// --- Backup full products
$all = [];
$res = $conn->query('SELECT * FROM products');
while ($r = $res->fetch_assoc()) $all[] = $r;
$backupFile = $backupDir . "/products_full_backup_{$date}.json";
file_put_contents($backupFile, json_encode($all, JSON_PRETTY_PRINT));

// --- Build rollback SQL: reinsert rows with explicit columns (including id)
$rollbackFile = $backupDir . "/products_full_rollback_{$date}.sql";
$sql = "SET FOREIGN_KEY_CHECKS=0;\nSTART TRANSACTION;\n";
if (count($all) > 0) {
    foreach ($all as $row) {
        $colsList = [];
        $valsList = [];
        foreach ($row as $k => $v) {
            $colsList[] = "`" . $conn->real_escape_string($k) . "`";
            if ($v === null) {
                $valsList[] = 'NULL';
            } else {
                $valsList[] = "'" . $conn->real_escape_string((string)$v) . "'";
            }
        }
        $sql .= "INSERT INTO products (" . implode(',', $colsList) . ") VALUES (" . implode(',', $valsList) . ");\n";
    }
}
// restore auto_increment
$maxId = 0;
foreach ($all as $r) { if (isset($r['id'])) $maxId = max($maxId, (int)$r['id']); }
$next = $maxId + 1;
$sql .= "ALTER TABLE products AUTO_INCREMENT = {$next};\nCOMMIT;\nSET FOREIGN_KEY_CHECKS=1;\n";
file_put_contents($rollbackFile, $sql);

echo "Backed up " . count($all) . " products to: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";

// --- Hard delete all products (temporarily disable FK checks)
$conn->query('SET FOREIGN_KEY_CHECKS=0');
$del = $conn->query('DELETE FROM products');
if ($del === false) {
    echo "Failed to delete products: " . $conn->error . "\n";
    // re-enable FK checks before exit
    $conn->query('SET FOREIGN_KEY_CHECKS=1');
    exit(1);
}
$deleted = $conn->affected_rows;
echo "Deleted products: {$deleted}\n";

// --- Insert products from public/uploads
$uploadsDir = __DIR__ . '/../public/uploads';
$allowed = ['jpg','jpeg','png','webp','gif'];
$files = glob($uploadsDir . '/*');
$inserted = [];
foreach ($files as $f) {
    if (!is_file($f)) continue;
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) continue;
    $file = basename($f);
    $image_url = 'uploads/' . $file;
    $sku = 'IMG-' . strtoupper(bin2hex(random_bytes(3)));
    $name = pathinfo($file, PATHINFO_FILENAME);
    $name = preg_replace('/[_-]+/', ' ', $name);
    $name = trim(ucwords($name));

    // prepare columns present
    $insertCols = [];
    $insertVals = [];

    $maybe = function($k, $val) use (&$insertCols, &$insertVals, $conn, $cols) {
        if (in_array($k, $cols, true)) {
            $insertCols[] = "`$k`";
            if ($val === null) $insertVals[] = 'NULL'; else $insertVals[] = "'" . $conn->real_escape_string((string)$val) . "'";
        }
    };

    $maybe('sku', $sku);
    $maybe('product_name', $name);
    $maybe('name', $name);
    $maybe('image_url', $image_url);
    $maybe('price', '0.00');
    $maybe('base_price', '0.00');
    $maybe('is_customizable', '0');
    $maybe('is_active', '1');
    $maybe('deleted_at', null);
    $maybe('created_at', date('Y-m-d H:i:s'));
    $maybe('updated_at', date('Y-m-d H:i:s'));

    if (count($insertCols) === 0) continue;
        // ensure required NOT NULL columns are present
        $presentCols = array_map(function($c){ return trim($c, '`'); }, $insertCols);
        foreach ($colsMeta as $colName => $meta) {
            if ($colName === 'id') continue;
            if (in_array($colName, $presentCols, true)) continue;
            // if column is NOT NULL and has no default, provide a fallback
            if ($meta['Null'] === 'NO' && ($meta['Default'] === null || $meta['Default'] === '')) {
                // choose fallback based on type
                $type = strtolower($meta['Type']);
                if (strpos($type, 'int') !== false || strpos($type, 'decimal') !== false || strpos($type, 'float') !== false) {
                    $fallback = '0';
                } else {
                    $fallback = '';
                }
                $insertCols[] = "`$colName`";
                $insertVals[] = "'" . $conn->real_escape_string((string)$fallback) . "'";
            }
        }

        $insSql = 'INSERT INTO products (' . implode(',', $insertCols) . ') VALUES (' . implode(',', $insertVals) . ')';
    if ($conn->query($insSql)) {
        $inserted[] = ['id' => $conn->insert_id, 'file' => $file, 'image_url' => $image_url];
    } else {
        echo "Failed to insert for {$file}: " . $conn->error . "\n";
    }
}

$backupInserted = $backupDir . "/products_from_uploads_{$date}.json";
file_put_contents($backupInserted, json_encode($inserted, JSON_PRETTY_PRINT));

// re-enable FK checks now that inserts are done
$conn->query('SET FOREIGN_KEY_CHECKS=1');

echo "Inserted " . count($inserted) . " products from uploads. Backup: {$backupInserted}\n";

// final counts
$active = (int)($conn->query("SELECT COUNT(*) AS c FROM products WHERE deleted_at IS NULL")->fetch_assoc()['c'] ?? 0);
$total = (int)($conn->query("SELECT COUNT(*) AS c FROM products")->fetch_assoc()['c'] ?? 0);

echo "Active products: {$active}, Total rows: {$total}\n";

?>