<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
$uploadsDir = __DIR__ . '/../public/uploads';
$allowedExt = ['jpg','jpeg','png','webp','gif'];
$files = array_values(array_filter(scandir($uploadsDir), function($f) use ($uploadsDir, $allowedExt) {
    if (in_array($f, ['.','..'])) return false;
    $p = $uploadsDir . '/' . $f;
    if (!is_file($p)) return false;
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    return in_array($ext, $allowedExt, true);
}));

$inserted = [];
foreach ($files as $file) {
    $imageUrl = 'uploads/' . $file;

    // Check if product with this image already exists (exact match or ends with filename)
    $chk = $conn->prepare('SELECT id FROM products WHERE image_url = ? LIMIT 1');
    $chk->bind_param('s', $imageUrl);
    $chk->execute();
    $exists = $chk->get_result()->fetch_assoc();
    $chk->close();
    if ($exists) continue;

    $sku = 'IMG-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $name = pathinfo($file, PATHINFO_FILENAME);
    $name = preg_replace('/[_-]+/', ' ', $name);
    $name = trim(ucwords($name));
    $price = 0.00;

    $hasProductName = function_exists('column_exists') ? column_exists($conn, 'products', 'product_name') : false;
    $hasLegacyName  = function_exists('column_exists') ? column_exists($conn, 'products', 'name') : false;
    $hasBasePrice   = function_exists('column_exists') ? column_exists($conn, 'products', 'base_price') : false;
    $hasCategoryId  = function_exists('column_exists') ? column_exists($conn, 'products', 'category_id') : false;

    // Choose insert statement variant to match schema (minimal changes to schema logic)
    if ($hasProductName && $hasLegacyName && $hasBasePrice && $hasCategoryId) {
        $ins = $conn->prepare('INSERT INTO products (sku, product_name, name, image_url, category_id, base_price, price, is_customizable) VALUES (?, ?, ?, ?, 0, ?, ?, 1)');
        $ins->bind_param('sssssdd', $sku, $name, $name, $imageUrl, $price, $price);
    } elseif ($hasProductName && $hasLegacyName && $hasBasePrice) {
        $ins = $conn->prepare('INSERT INTO products (sku, product_name, name, image_url, base_price, price, is_customizable) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $ins->bind_param('sssssdd', $sku, $name, $name, $imageUrl, $price, $price);
    } elseif ($hasProductName && $hasLegacyName && $hasCategoryId) {
        $ins = $conn->prepare('INSERT INTO products (sku, product_name, name, image_url, category_id, price, is_customizable) VALUES (?, ?, ?, ?, 0, ?, 1)');
        $ins->bind_param('ssssid', $sku, $name, $name, $imageUrl, $price);
    } elseif ($hasProductName && $hasLegacyName) {
        $ins = $conn->prepare('INSERT INTO products (sku, product_name, name, image_url, price, is_customizable) VALUES (?, ?, ?, ?, ?, 1)');
        $ins->bind_param('ssssd', $sku, $name, $name, $imageUrl, $price);
    } elseif ($hasProductName && $hasCategoryId) {
        $ins = $conn->prepare('INSERT INTO products (sku, product_name, image_url, category_id, price, is_customizable) VALUES (?, ?, ?, 0, ?, 1)');
        $ins->bind_param('sssd', $sku, $name, $imageUrl, $price);
    } elseif ($hasProductName) {
        $ins = $conn->prepare('INSERT INTO products (sku, product_name, image_url, price, is_customizable) VALUES (?, ?, ?, ?, 1)');
        $ins->bind_param('sssd', $sku, $name, $imageUrl, $price);
    } elseif ($hasCategoryId) {
        $ins = $conn->prepare('INSERT INTO products (sku, name, image_url, category_id, price, is_customizable) VALUES (?, ?, ?, 0, ?, 1)');
        $ins->bind_param('sssd', $sku, $name, $imageUrl, $price);
    } else {
        $ins = $conn->prepare('INSERT INTO products (sku, name, image_url, price, is_customizable) VALUES (?, ?, ?, ?, 1)');
        $ins->bind_param('sssd', $sku, $name, $imageUrl, $price);
    }

    if ($ins && $ins->execute()) {
        $newId = (int)$conn->insert_id;
        $inserted[] = ['id' => $newId, 'file' => $file, 'image_url' => $imageUrl, 'sku' => $sku, 'name' => $name];
        $ins->close();
    } else {
        if ($ins) $ins->close();
        echo "Failed to insert for file {$file}: " . $conn->error . "\n";
    }
}

$backupJson = $backupDir . "/inserted_products_{$date}.json";
$rollbackSql = $backupDir . "/inserted_products_rollback_{$date}.sql";
file_put_contents($backupJson, json_encode($inserted, JSON_PRETTY_PRINT));

$sql = "-- Rollback: delete inserted products by id\n";
foreach ($inserted as $it) {
    $sql .= 'DELETE FROM products WHERE id = ' . (int)$it['id'] . ";\n";
}
file_put_contents($rollbackSql, $sql);

echo "Found " . count($files) . " upload files. Inserted " . count($inserted) . " new products.\n";
echo "Inserted backup: {$backupJson}\n";
echo "Rollback SQL: {$rollbackSql}\n";
?>