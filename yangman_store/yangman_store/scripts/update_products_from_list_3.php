<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$csvLines = [
"IMG_20260430_091731_583_3.jpg,YM-MSU-LHS-1,MinSU LHS President Polo,₱550.00,\"A green and white organization polo featuring a \"\"President\"\" designation for Laboratory High School.\"",
"IMG_20260430_091731_412_3.jpg,YM-MSU-PUR-2,MinSU Purple Training Shirt,₱400.00,\"A lavender and purple sublimation shirt with \"\"Mindoro State University\"\" text in the center.\"",
"IMG_20260430_091731_385_3.jpg,YM-AKP-BON-3,AKP Skeptron Anniversary Polo,₱600.00,\"An Alpha Kappa Rho anniversary polo featuring bold yellow and black \"\"Skeptron\"\" graphics.\"",
"IMG_20260430_091731_033_3.jpg,YM-EMC-ATH-4,EMC Athletics Coach Tee,₱450.00,\"A royal blue t-shirt with yellow \"\"claw\"\" mark designs for EMC Athletics staff.\"",
"IMG_20260430_091730_955_3.jpg,YM-MSU-ATH-5,MinSU Athletics Tee,₱400.00,\"A white sports shirt with green accents and \"\"MinSU Athletics\"\" branding on the front.\"",
"IMG_20260430_091730_953_3.jpg,YM-MSU-REG-6,MinSU Regional Esports Jersey,₱500.00,\"A sky blue and black jersey with \"\"Republic of Gamers\"\" (ROG) branding for regional tournaments.\"",
"IMG_20260430_091730_831_3.jpg,YM-EMC-VAR-7,EMC Varsity Jersey,₱480.00,\"An Eastern Mindoro College varsity shirt featuring navy blue, gold, and white geometric patterns.\"",
"IMG_20260430_091730_722_3.jpg,YM-MSU-CHR-8,MinSU Choreographer Polo,₱550.00,\"A white and green polo for Mindoro State University with the \"\"Sulyog\"\" logo and traditional pattern accents.\"",
"IMG_20260430_091730_709_3.jpg,YM-DEM-GLO-9,Order of DeMolay Polo,₱600.00,\"A black and white polo with intricate tribal patterns and \"\"Order of DeMolay\"\" text on the back.\""
];

$affectedBackups = [];
$rollbackSql = "-- Rollback SQL for updated products\nSTART TRANSACTION;\n";
$updatedCount = 0;

// get columns present
$colsRes = $conn->query("SHOW COLUMNS FROM products");
$cols = [];
while ($c = $colsRes->fetch_assoc()) { $cols[] = $c['Field']; }

foreach ($csvLines as $line) {
    $parts = str_getcsv($line);
    if (count($parts) < 5) continue;
    list($filename, $sku, $pname, $priceStr, $details) = $parts;

    $image_url = 'uploads/' . $filename;

    // find product by exact image_url first
    $sel = $conn->prepare('SELECT * FROM products WHERE image_url = ? LIMIT 1');
    $sel->bind_param('s', $image_url);
    $sel->execute();
    $res = $sel->get_result();
    $prod = $res->fetch_assoc();
    $sel->close();

    // try matching by basename if not found
    if (!$prod) {
        $sel = $conn->prepare('SELECT * FROM products WHERE image_url LIKE ? LIMIT 1');
        $like = '%' . $conn->real_escape_string($filename);
        $sel->bind_param('s', $like);
        $sel->execute();
        $res = $sel->get_result();
        $prod = $res->fetch_assoc();
        $sel->close();
    }

    // try variant without trailing _3 before extension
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
    $affectedBackups[] = $prod; // store original row

    // prepare update columns dynamically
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