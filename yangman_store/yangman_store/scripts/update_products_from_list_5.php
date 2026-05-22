<?php
require __DIR__ . '/../includes/db.php';
$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$csvLines = [
"IMG_20260430_091657_713.jpg,YM-JUN-RED-31,Jungkarot Red Tribal,₱450.00,\"A red jersey featuring intricate black tribal prints and a flaming basketball logo for \"\"Jungkarot 2\"\".\"",
"IMG_20260430_091657_630.jpg,YM-ADL-BLU-32,Adelfa Blue Pinstripe,₱480.00,\"A royal blue jersey and shirt set with white pinstripes and a grey star-patterned chest band for \"\"Adelfa\"\".\"",
"IMG_20260430_091657_413.jpg,YM-GLD-DUC-33,Golden Duck Jersey,₱450.00,\"An orange jersey with yellow vertical stripes, featuring \"\"Golden Duck 28\"\" and \"\"Tolentino 20\"\" on the back.\"",
"IMG_20260430_091657_222.jpg,YM-UNO-BAL-34,Uno Ballers Purple,₱450.00,\"A clean purple basketball jersey set with white trim, featuring numbers \"\"8\"\" and \"\"24\"\".\"",
"IMG_20260430_091657_220.jpg,YM-OXY-SAN-35,Oxygen Sandulan Jersey,₱450.00,\"A vibrant yellow jersey with black tribal patterns and bold \"\"Sandulan 01\"\" typography on the back.\"",
"IMG_20260430_091657_207.jpg,YM-TRI-SAN-36,Triskelion San Antonio,₱480.00,\"A white and black jersey for the San Antonio Chapter featuring \"\"Serra 27\"\" and Tau Gamma Phi emblems.\"",
"IMG_20260430_091657_171.jpg,YM-PG-BAR-37,PG Team Barako Jersey,₱450.00,\"A black jersey featuring a fierce red rooster graphic with \"\"PG Team Barako\"\" and \"\"MUSE\"\" on the back.\"",
"IMG_20260430_091656_758.jpg,YM-BB1-NVY-38,BB1 Navy & Gold Set,₱480.00,\"A navy blue t-shirt and gold basketball jersey set featuring \"\"BB1\"\" branding and geometric side patterns.\""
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
