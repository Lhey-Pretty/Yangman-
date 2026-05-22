<?php
require_once __DIR__ . '/../../includes/db.php';

echo "Sample image_url values from database:\n\n";
$result = $conn->query('SELECT id, product_name, image_url FROM products LIMIT 10');
while ($row = $result->fetch_assoc()) {
    echo "ID: " . $row['id'] . " | Name: " . $row['product_name'] . " | URL: [" . $row['image_url'] . "]\n";
}

echo "\n\nFiles in public/uploads/:\n";
$files = scandir(__DIR__ . '/uploads');
foreach ($files as $f) {
    if ($f !== '.' && $f !== '..') {
        echo "  - " . $f . "\n";
    }
}
