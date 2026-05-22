<?php

function shop_resolve_image_url(string $rawPath): string {
    $img = trim($rawPath);
    if ($img === '') {
        return 'https://via.placeholder.com/600x600?text=No+Image';
    }
    if (preg_match('#^https?://#i', $img)) {
        return $img;
    }

    $img = preg_replace('#^\./+#', '', $img);
    $img = preg_replace('#^\.\./+#', '', $img);
    if (strpos($img, 'uploads/') !== 0 && strpos($img, '/uploads/') !== 0) {
        $img = 'uploads/' . ltrim($img, '/');
    }
    $img = ltrim($img, '/');

    $localPath = __DIR__ . '/../public/' . $img;
    if (!file_exists($localPath)) {
        $fallback = __DIR__ . '/../public/uploads/IMG_20260430_091656_758.jpg';
        if (file_exists($fallback)) {
            $img = 'uploads/IMG_20260430_091656_758.jpg';
        } else {
            return 'https://via.placeholder.com/600x600?text=No+Image';
        }
    }

    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('#^(.*?/public)(?:/.*)?$#', $script, $m)) {
        return rtrim($m[1], '/') . '/' . $img;
    }

    return '/public/' . $img;
}

function shop_get_product(mysqli $conn, int $productId): ?array {
    $stmt = $conn->prepare('SELECT id, sku, product_name, description, base_price, price, image_url, name FROM products WHERE id=? AND is_active=1 AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$product) {
        return null;
    }

    $variants = [];
    $vStmt = $conn->prepare('SELECT id AS variant_id, size, color, extra_price FROM product_variants WHERE product_id=? ORDER BY size, color');
    $vStmt->bind_param('i', $productId);
    $vStmt->execute();
    $vres = $vStmt->get_result();
    while ($v = $vres->fetch_assoc()) {
        $price = (float)($product['base_price'] ?? $product['price'] ?? 0) + (float)($v['extra_price'] ?? 0);
        $variants[] = [
            'variant_id' => (int)$v['variant_id'],
            'size' => $v['size'],
            'color' => $v['color'],
            'extra_price' => (float)$v['extra_price'],
            'price' => $price,
        ];
    }
    $vStmt->close();

    $product['variants'] = $variants;

    return $product;
}

function shop_get_variant(mysqli $conn, int $variantId): ?array {
    $stmt = $conn->prepare('SELECT v.id AS variant_id, v.product_id, v.size, v.color, v.extra_price, p.base_price, p.price AS product_price FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id=? LIMIT 1');
    $stmt->bind_param('i', $variantId);
    $stmt->execute();
    $variant = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$variant) {
        return null;
    }

    $variant['price'] = (float)($variant['base_price'] ?? $variant['product_price'] ?? 0) + (float)($variant['extra_price'] ?? 0);
    return $variant;
}

function shop_get_branches(mysqli $conn): mysqli_result {
    return $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
}

function shop_get_inventory_map(mysqli $conn): array {
    $inventoryRes = $conn->query('SELECT product_id, branch_id, COALESCE(SUM(qty_on_hand),0) qty FROM inventory GROUP BY product_id, branch_id');
    $inventoryMap = [];

    while ($inventoryRes && $inv = $inventoryRes->fetch_assoc()) {
        $inventoryMap[(int)$inv['product_id']][(int)$inv['branch_id']] = (int)$inv['qty'];
    }

    return $inventoryMap;
}

function shop_get_catalog_items(mysqli $conn, int $page = 1, int $perPage = 12): array {
    $inventoryMap = shop_get_inventory_map($conn);

    $totalResult = $conn->query('SELECT COUNT(*) c FROM products WHERE is_active=1 AND deleted_at IS NULL');
    $total = (int)($totalResult->fetch_assoc()['c'] ?? 0);

    $sql = "SELECT p.id AS product_id, p.sku, p.name AS display_name, p.product_name, p.description, p.image_url, p.base_price, p.price AS product_price, v.id AS variant_id, v.size, v.color, v.extra_price
            FROM products p
            LEFT JOIN product_variants v ON v.product_id = p.id
            WHERE p.is_active=1 AND p.deleted_at IS NULL
            ORDER BY p.id, v.size, v.color";

    $rows = $conn->query($sql);
    $catalog = [];

    while ($rows && $row = $rows->fetch_assoc()) {
        $productId = (int)$row['product_id'];
        if (!isset($catalog[$productId])) {
            $img = shop_resolve_image_url((string)($row['image_url'] ?? ''));

            $catalog[$productId] = [
                'key' => 'product_' . $productId,
                'product_id' => $productId,
                'name' => $row['display_name'],
                'description' => $row['description'] ?? '',
                'image_url' => $img,
                'min_price' => (float)($row['base_price'] ?? $row['product_price'] ?? 0),
                'variants' => [],
                'stock_total' => 0,
            ];
        }

        if ($row['variant_id'] !== null) {
            $variantPrice = (float)($row['base_price'] ?? $row['product_price'] ?? 0) + (float)($row['extra_price'] ?? 0);
            if ($variantPrice < $catalog[$productId]['min_price']) {
                $catalog[$productId]['min_price'] = $variantPrice;
            }

            $variantId = (int)$row['variant_id'];

            $catalog[$productId]['variants'][] = [
                'variant_id' => $variantId,
                'product_id' => $productId,
                'sku' => $row['sku'] ?? '',
                'size' => $row['size'],
                'color' => $row['color'] ?? '',
                'price' => $variantPrice,
                'extra_price' => (float)($row['extra_price'] ?? 0),
                'stock_total' => array_sum($inventoryMap[$variantId] ?? $inventoryMap[$productId] ?? []),
                'stock_by_branch' => $inventoryMap[$variantId] ?? $inventoryMap[$productId] ?? [],
            ];

            $catalog[$productId]['stock_total'] += array_sum($inventoryMap[$variantId] ?? $inventoryMap[$productId] ?? []);
        }
    }

    $allItems = array_values($catalog);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;
    $items = array_slice($allItems, $offset, $perPage);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'perPage' => $perPage,
        'totalPages' => $totalPages,
    ];
}

function shop_add_to_cart(mysqli $conn, int $userId, int $productId, ?int $variantId, int $qty, string $selectedSize, string $selectedColor, float $unitPrice): bool {
    if (function_exists('column_exists') && !column_exists($conn, 'cart_items', 'variant_id')) {
        $cartStmt = $conn->prepare('INSERT INTO cart_items (user_id, product_id, quantity, selected_size, selected_color, unit_price) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), unit_price = VALUES(unit_price)');
        $cartStmt->bind_param('iiissd', $userId, $productId, $qty, $selectedSize, $selectedColor, $unitPrice);
        return $cartStmt->execute();
    }

    $cartStmt = $conn->prepare('INSERT INTO cart_items (user_id, product_id, variant_id, quantity, selected_size, selected_color, unit_price) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), unit_price = VALUES(unit_price), updated_at = CURRENT_TIMESTAMP');
    if ($variantId !== null && $variantId > 0) {
        $cartStmt->bind_param('iiiissd', $userId, $productId, $variantId, $qty, $selectedSize, $selectedColor, $unitPrice);
    } else {
        $variantNull = null;
        $cartStmt->bind_param('iiiissd', $userId, $productId, $variantNull, $qty, $selectedSize, $selectedColor, $unitPrice);
    }
    return $cartStmt->execute();
}

function shop_buy_now(mysqli $conn, int $userId, int $branchId, int $productId, ?int $variantId, int $qty, string $paymentMethod, float $unitPrice, string $selectedSize = ''): int {
    $total = $unitPrice * $qty;
    $orderNo = 'WEB-' . date('YmdHis') . '-' . random_int(100, 999);
    $orderStmt = $conn->prepare('INSERT INTO orders (order_no, client_user_id, branch_id, sales_source, order_type, status, subtotal, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $source = 'online';
    $orderType = 'regular';
    $status = 'pending';
    $paymentStatus = 'unpaid';
    $subtotal = $total;
    $orderStmt->bind_param('siisssddss', $orderNo, $userId, $branchId, $source, $orderType, $status, $subtotal, $total, $paymentMethod, $paymentStatus);

    if (!$orderStmt->execute()) {
        throw new mysqli_sql_exception($orderStmt->error, $orderStmt->errno);
    }

    $orderId = (int)$conn->insert_id;
    $lineTotal = $total;
    if ($variantId !== null && $variantId > 0) {
        $itemStmt = $conn->prepare('INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)');
        $itemStmt->bind_param('iiisidd', $orderId, $productId, $variantId, $selectedSize, $qty, $unitPrice, $lineTotal);
    } else {
        $itemStmt = $conn->prepare('INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)');
        $variantNull = null;
        $itemStmt->bind_param('iiisidd', $orderId, $productId, $variantNull, $selectedSize, $qty, $unitPrice, $lineTotal);
    }
    $itemStmt->execute();

    return $orderId;
}