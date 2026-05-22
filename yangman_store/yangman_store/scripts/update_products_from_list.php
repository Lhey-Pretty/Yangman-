<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$csvLines = [
"IMG_20260430_091730_722_2.jpg,YM-MSU-LHS-01,MinSU LHS President Polo,₱550.00,Full sublimation polo shirt para sa Laboratory High School. May math-inspired grid design at green/white color blocking.",
"IMG_20260430_091730_955_2.jpg,YM-MSU-ATH-02,MinSU Athletics Tee,₱400.00,White round-neck training shirt. Tampok ang MinSU Athletics logo at dynamic green-gold lightning side panels.",
"IMG_20260430_091730_831_2.jpg,YM-MSU-SUL-03,MinSU Suliyog Polo,₱550.00,\"Cultural edition polo shirt. May authentic Hanunuo Mangyan script design at \"\"Suliyog\"\" festival branding.\"",
"IMG_20260430_091731_412_2.jpg,YM-MSU-LAV-04,MinSU Lavender Jersey,₱450.00,School spirit jersey sa kulay lavender. Minimalist ang disenyo na may abstract geometric accents sa magkabilang gilid.",
"IMG_20260430_091730_953_2.jpg,YM-MSU-REG-05,MinSU Regional Gaming Jersey,₱480.00,Sky blue regional jersey. Esports-ready design na may Republic of Gamers (ROG) at sponsorship logos.",
"IMG_20260430_091730_709_2.jpg,YM-EMC-VAR-06,EMC Varsity Navy Jersey,₱500.00,Eastern Mindoro College varsity shirt. Navy blue base na may gold/yellow gradient patterns sa balikat at gilid.",
"IMG_20260430_091731_033_2.jpg,YM-EMC-ATH-07,EMC Athletics Blue Jersey,₱450.00,\"Royal blue athletics jersey. Tampok ang \"\"wing\"\" style yellow graphics para sa mas athletic at mabilis na dating.\"",
"IMG_20260430_091731_385_2.jpg,YM-AKP-SKEP-08,AKR Skeptron Edition Polo,₱600.00,\"Alpha Kappa Rho fraternity polo. High-definition yellow at black contrast design na may \"\"Skeptron\"\" branding.\"",
"IMG_20260430_091731_583_2.jpg,YM-DMLY-ORD-09,Order of DeMolay Tribal Polo,₱550.00,Premium black at white polo. May intricate tribal tattoo patterns at ang opisyal na Order of DeMolay insignia."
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

    // try variant without trailing _2 before extension (e.g. IMG_...722_2.jpg -> IMG_...722.jpg)
    if (!$prod) {
        $altFilename = preg_replace('/_2(?=\.[^.]+$)/', '', $filename);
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
    $params = [];

    if (in_array('sku', $cols, true)) {
        $updates[] = "sku = '" . $conn->real_escape_string($sku) . "'";
    }
    // handle product_name/name
    if (in_array('product_name', $cols, true)) {
        $updates[] = "product_name = '" . $conn->real_escape_string($pname) . "'";
    }
    if (in_array('name', $cols, true)) {
        $updates[] = "name = '" . $conn->real_escape_string($pname) . "'";
    }
    // price: normalize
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
        // add rollback entry
        $rollbackSql .= "UPDATE products SET ";
        $rbParts = [];
        foreach ($updates as $u) {
            // extract col name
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