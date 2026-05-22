<?php
require __DIR__ . '/../includes/db.php';

$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

function resolve_category_id(mysqli $conn, string $categoryName): int {
    $stmt = $conn->prepare('SELECT id FROM categories WHERE LOWER(category_name) = LOWER(?) LIMIT 1');
    $stmt->bind_param('s', $categoryName);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int)$row['id'] : 0;
}

$jerseyId = resolve_category_id($conn, 'Jersey');
$poloShirtId = resolve_category_id($conn, 'Polo Shirt');
$tshirtId = resolve_category_id($conn, 'T-Shirt');

if ($jerseyId <= 0 || $poloShirtId <= 0 || $tshirtId <= 0) {
    echo "Required categories missing. Jersey={$jerseyId}, Polo Shirt={$poloShirtId}, T-Shirt={$tshirtId}\n";
    exit(1);
}

$res = $conn->query('SELECT id, sku, COALESCE(NULLIF(product_name, ""), NULLIF(name, ""), "") AS product_name, COALESCE(description, "") AS description, COALESCE(category_id, 0) AS category_id FROM products WHERE deleted_at IS NULL ORDER BY id');

$backups = [];
$updatedCount = 0;
$unclassified = [];
$rollbackSql = "-- Rollback SQL for product categories\nSTART TRANSACTION;\n";

while ($row = $res->fetch_assoc()) {
    $id = (int)$row['id'];
    $name = strtolower((string)$row['product_name']);
    $desc = strtolower((string)$row['description']);
    $haystack = $name . ' ' . $desc;

    $newCategoryId = 0;
    if (strpos($haystack, 'jersey') !== false || strpos($haystack, 'basketball jersey') !== false || strpos($haystack, 'volleyball jersey') !== false) {
        $newCategoryId = $jerseyId;
    } elseif (strpos($haystack, 'polo') !== false) {
        $newCategoryId = $poloShirtId;
    } elseif (strpos($haystack, 'tee') !== false || strpos($haystack, 'shirt') !== false) {
        $newCategoryId = $tshirtId;
    }

    if ($newCategoryId <= 0) {
        $unclassified[] = $row;
        continue;
    }

    if ((int)$row['category_id'] === $newCategoryId) {
        continue;
    }

    $backups[] = $row;
    $stmt = $conn->prepare('UPDATE products SET category_id = ? WHERE id = ? LIMIT 1');
    $stmt->bind_param('ii', $newCategoryId, $id);
    if ($stmt->execute()) {
        $updatedCount++;
        $rollbackSql .= "UPDATE products SET category_id = " . (int)$row['category_id'] . " WHERE id = {$id};\n";
    } else {
        echo "Failed to update id {$id}: " . $conn->error . "\n";
    }
    $stmt->close();
}

$backupFile = $backupDir . "/product_categories_backup_{$date}.json";
file_put_contents($backupFile, json_encode($backups, JSON_PRETTY_PRINT));

$rollbackFile = $backupDir . "/product_categories_rollback_{$date}.sql";
$rollbackSql .= "COMMIT;\n";
file_put_contents($rollbackFile, $rollbackSql);

echo "Updated categories: {$updatedCount}\n";
echo "Backup: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";

if (count($unclassified) > 0) {
    echo "Unclassified products: " . count($unclassified) . "\n";
    foreach ($unclassified as $row) {
        echo sprintf("id=%d sku=%s name=%s\n", $row['id'], $row['sku'], $row['product_name']);
    }
}
?>