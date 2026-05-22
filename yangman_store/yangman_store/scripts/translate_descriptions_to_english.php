<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$translations = [
    63 => "Yellow, black, and white polo for the College of Computer Studies (BSIT) with a circuit board design.",
    64 => "Teal and white volleyball jersey set with the \"Site Flying Titans\" logo and wave patterns.",
    65 => "Basketball jersey with flag colors (red, white, blue) and custom name/number printing for \"Sang Ete\".",
    66 => "Professional polo in navy, white, and gold for members of the Sangguniang Bayan.",
    67 => "Purple and white gradient polo for the SK Chairman with modern dot and line patterns.",
    68 => "Dark green polo for the SK Chairman of Barangay Maligaya with ethnic patterns and SK logo.",
    69 => "Full sublimation shirt in red and black for the 4th anniversary of Alpha Kappa Rho Bongabong Council.",
    70 => "Black and white shirt featuring the Triskelion logo and Gloria Municipal Council branding with geometric patterns.",
    71 => "White and green gradient sports jersey with \"Tag-Ani Cluster 3\" branding and \"You may see me struggle but you will never see me stop\" quote on the back.",
    72 => "A black and green sublimation shirt with dragon design and Alpha Kappa Rho logo for the Labasan Chapter."
];

$backups = [];
$rollbackSql = "-- Rollback translations to Tagalog\nSTART TRANSACTION;\n";
$updatedCount = 0;

foreach ($translations as $id => $englishDesc) {
    $stmt = $conn->prepare('SELECT id, description FROM products WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$row) {
        echo "Product id {$id} not found\n";
        continue;
    }
    
    $backups[] = $row;
    $stmt = $conn->prepare('UPDATE products SET description = ? WHERE id = ? LIMIT 1');
    $stmt->bind_param('si', $englishDesc, $id);
    $ok = $stmt->execute();
    $stmt->close();
    
    if ($ok) {
        $updatedCount++;
        $rollbackSql .= "UPDATE products SET description = '" . $conn->real_escape_string($row['description']) . "' WHERE id = {$id};\n";
    } else {
        echo "Failed to update product {$id}: " . $conn->error . "\n";
    }
}

$backupFile = $backupDir . "/translate_descriptions_{$date}.json";
file_put_contents($backupFile, json_encode($backups, JSON_PRETTY_PRINT));

$rollbackFile = $backupDir . "/translate_descriptions_rollback_{$date}.sql";
$rollbackSql .= "COMMIT;\n";
file_put_contents($rollbackFile, $rollbackSql);

echo "Updated descriptions: {$updatedCount}\n";
echo "Backup: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";
?>
