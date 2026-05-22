<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$csvLines = [
"IMG_20260430_091726_137_3.jpg,YM-AKP-LAB-11,AKP Labasan Chapter Shirt,₱400.00,\"Isang black at green na sublimation shirt na may disenyo ng dragon at logo ng Alpha Kappa Rho para sa Labasan Chapter.\"",
"IMG_20260430_091726_095_3.jpg,YM-TAG-CL3-12,Tag-Ani Cluster 3 Jersey,₱450.00,\"White at green gradient na sports jersey na may \"\"Tag-Ani Cluster 3\"\" branding at \"\"You may see me struggle but you will never see me stop\"\" na quote sa likod.\"",
"IMG_20260430_091726_042_3.jpg,YM-TGP-TRI-13,Tau Gamma Phi Triskelion Shirt,₱400.00,\"Black at white na shirt na tampok ang Triskelion logo at Gloria Municipal Council branding na may geometric patterns.\"",
"IMG_20260430_091725_885_3.jpg,YM-AKP-4TH-14,AKP 4th Anniversary Shirt,₱400.00,\"Full sublimation shirt sa kulay red at black para sa 4th anniversary ng Alpha Kappa Rho Bongabong Council.\"",
"IMG_20260430_091725_760_3.jpg,YM-SK-MAL-15,Barangay Maligaya SK Polo,₱550.00,\"Dark green na polo para sa SK Chairman ng Barangay Maligaya na may ethnic patterns at SK logo.\"",
"IMG_20260430_091725_716_3.jpg,YM-SK-CHR-16,SK Chairman Purple Polo,₱550.00,\"Purple at white gradient na polo para sa SK Chairman na may modernong dot at line patterns.\"",
"IMG_20260430_091725_692_3.jpg,YM-SB-MEM-17,Sangguniang Bayan Member Polo,₱550.00,\"Professional na polo sa kulay navy, white, at gold para sa mga miyembro ng Sangguniang Bayan.\"",
"IMG_20260430_091725_675_3.jpg,YM-BASKET-18,Custom Basketball Jersey,₱450.00,\"Basketball jersey na may kulay ng bandila (red, white, blue) at custom name/number printing para sa \"\"Sang Ete\"\".\"",
"IMG_20260430_091725_578_3.jpg,YM-SITE-FT-19,SITE Flying Titans Jersey,₱480.00,\"Teal at white na volleyball jersey set na may \"\"Site Flying Titans\"\" na logo at mga wave patterns.\"",
"IMG_20260430_091725_327_3.jpg,YM-MSU-CCS-20,MinSU CCS Tech Polo,₱550.00,\"Yellow, black, at white na polo para sa College of Computer Studies (BSIT) na may circuit board design.\""
];

$affectedBackups = [];
$rollbackSql = "-- Rollback SQL for updated products\nSTART TRANSACTION;\n";
$updatedCount = 0;

$colsRes = $conn->query("SHOW COLUMNS FROM products");
$cols = [];
while ($c = $colsRes->fetch_assoc()) { $cols[] = $c['Field']; }

foreach ($csvLines as $line) {
    $parts = str_getcsv($line);
    if (count($parts) < 5) continue;
    list($filename, $sku, $pname, $priceStr, $details) = $parts;

    $image_url = 'uploads/' . $filename;

    $sel = $conn->prepare('SELECT * FROM products WHERE image_url = ? LIMIT 1');
    $sel->bind_param('s', $image_url);
    $sel->execute();
    $res = $sel->get_result();
    $prod = $res->fetch_assoc();
    $sel->close();

    if (!$prod) {
        $sel = $conn->prepare('SELECT * FROM products WHERE image_url LIKE ? LIMIT 1');
        $like = '%' . $conn->real_escape_string($filename);
        $sel->bind_param('s', $like);
        $sel->execute();
        $res = $sel->get_result();
        $prod = $res->fetch_assoc();
        $sel->close();
    }

    if (!$prod) {
        $altFilename = preg_replace('/_3(?=\.[^.]+$)/', '', $filename);
        if ($altFilename !== $filename) {
            $image_url2 = 'uploads/' . $altFilename;
            $sel = $conn->prepare('SELECT * FROM products WHERE image_url = ? LIMIT 1');
            $sel->bind_param('s', $image_url2);
            $sel->execute();
            $res = $sel->get_result();
            $prod = $res->fetch_assoc();
            $sel->close();
        }
    }

    if (!$prod) {
        echo "No product found for image: {$image_url}\n";
        continue;
    }

    $id = (int)$prod['id'];
    $affectedBackups[] = $prod;

    $updates = [];

    if (in_array('sku', $cols, true)) {
        $updates[] = "sku = '" . $conn->real_escape_string($sku) . "'";
    }
    if (in_array('product_name', $cols, true)) {
        $updates[] = "product_name = '" . $conn->real_escape_string($pname) . "'";
    }
    if (in_array('name', $cols, true)) {
        $updates[] = "name = '" . $conn->real_escape_string($pname) . "'";
    }
    $price = preg_replace('/[^0-9\.]/', '', $priceStr);
    if ($price === '') $price = '0';
    if (in_array('price', $cols, true)) {
        $updates[] = "price = '" . $conn->real_escape_string($price) . "'";
    }
    if (in_array('base_price', $cols, true)) {
        $updates[] = "base_price = '" . $conn->real_escape_string($price) . "'";
    }
    if (in_array('description', $cols, true)) {
        $updates[] = "description = '" . $conn->real_escape_string($details) . "'";
    }

    if (count($updates) === 0) continue;

    $sql = "UPDATE products SET " . implode(', ', $updates) . " WHERE id = " . $id . " LIMIT 1";
    if ($conn->query($sql)) {
        $updatedCount++;
        $rollbackSql .= "UPDATE products SET ";
        $rbParts = [];
        foreach ($updates as $u) {
            $eq = strpos($u, '=');
            $col = trim(substr($u, 0, $eq));
            $origVal = array_key_exists(trim($col, '`'), $prod) ? $prod[trim($col, '`')] : null;
            if ($origVal === null) {
                $rbParts[] = $col . " = NULL";
            } else {
                $rbParts[] = $col . " = '" . $conn->real_escape_string((string)$origVal) . "'";
            }
        }
        $rollbackSql .= implode(', ', $rbParts) . " WHERE id = {$id};\n";
    } else {
        echo "Failed to update product id {$id}: " . $conn->error . "\n";
    }
}

$backupFile = $backupDir . "/products_updated_backup_{$date}.json";
file_put_contents($backupFile, json_encode($affectedBackups, JSON_PRETTY_PRINT));

$rollbackFile = $backupDir . "/products_updated_rollback_{$date}.sql";
$rollbackSql .= "COMMIT;\n";
file_put_contents($rollbackFile, $rollbackSql);

echo "Updated products: {$updatedCount}\n";
echo "Backup of originals: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";
?>