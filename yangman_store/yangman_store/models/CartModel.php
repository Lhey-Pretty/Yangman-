<?php

function cart_get_setting(mysqli $conn, string $key, string $default = ''): string {
    $stmt = $conn->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    return $res ? (string)$res['setting_value'] : $default;
}

function cart_get_items(mysqli $conn, int $userId): mysqli_result {
    // Support older schemas where `variant_id` may not exist
    if (function_exists('column_exists') && !column_exists($conn, 'cart_items', 'variant_id')) {
        $stmt = $conn->prepare('SELECT c.id, c.product_id, c.quantity, c.selected_size, c.selected_color, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name, p.image_url FROM cart_items c JOIN products p ON p.id = c.product_id WHERE c.user_id=? ORDER BY c.created_at DESC');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        return $stmt->get_result();
    }

    $stmt = $conn->prepare('SELECT c.id, c.product_id, c.variant_id, c.quantity, c.selected_size, c.selected_color, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name, p.image_url, v.size AS variant_size, v.color AS variant_color FROM cart_items c JOIN products p ON p.id = c.product_id LEFT JOIN product_variants v ON v.id = c.variant_id WHERE c.user_id=? ORDER BY c.created_at DESC');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return $stmt->get_result();
}

function cart_update_quantity(mysqli $conn, int $userId, int $cartId, int $qty): void {
    $stmt = $conn->prepare('UPDATE cart_items SET quantity=? WHERE id=? AND user_id=?');
    $stmt->bind_param('iii', $qty, $cartId, $userId);
    $stmt->execute();
}

function cart_remove_item(mysqli $conn, int $userId, int $cartId): void {
    $stmt = $conn->prepare('DELETE FROM cart_items WHERE id=? AND user_id=?');
    $stmt->bind_param('ii', $cartId, $userId);
    $stmt->execute();
}

function cart_get_item_by_id(mysqli $conn, int $userId, int $cartId): ?array {
    if (function_exists('column_exists') && !column_exists($conn, 'cart_items', 'variant_id')) {
        $stmt = $conn->prepare('SELECT c.id, c.product_id, c.quantity, c.selected_size, c.selected_color, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name, p.image_url FROM cart_items c JOIN products p ON p.id = c.product_id WHERE c.user_id=? AND c.id=? LIMIT 1');
    } else {
        $stmt = $conn->prepare('SELECT c.id, c.product_id, c.variant_id, c.quantity, c.selected_size, c.selected_color, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name, p.image_url, v.size AS variant_size, v.color AS variant_color FROM cart_items c JOIN products p ON p.id = c.product_id LEFT JOIN product_variants v ON v.id = c.variant_id WHERE c.user_id=? AND c.id=? LIMIT 1');
    }

    $stmt->bind_param('ii', $userId, $cartId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function cart_get_items_by_ids(mysqli $conn, int $userId, array $cartIds): array {
    $cartIds = array_values(array_filter(array_map('intval', $cartIds), static fn($id) => $id > 0));
    if (!$cartIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($cartIds), '?'));
    if (function_exists('column_exists') && !column_exists($conn, 'cart_items', 'variant_id')) {
        $sql = 'SELECT c.id, c.product_id, c.quantity, c.selected_size, c.selected_color, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name, p.image_url FROM cart_items c JOIN products p ON p.id = c.product_id WHERE c.user_id=? AND c.id IN (' . $placeholders . ') ORDER BY c.created_at ASC';
    } else {
        $sql = 'SELECT c.id, c.product_id, c.variant_id, c.quantity, c.selected_size, c.selected_color, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name, p.image_url, v.size AS variant_size, v.color AS variant_color FROM cart_items c JOIN products p ON p.id = c.product_id LEFT JOIN product_variants v ON v.id = c.variant_id WHERE c.user_id=? AND c.id IN (' . $placeholders . ') ORDER BY c.created_at ASC';
    }

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }

    $types = 'i' . str_repeat('i', count($cartIds));
    $params = array_merge([$userId], $cartIds);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    $items = [];
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }
    $stmt->close();

    return $items;
}

function cart_get_items_for_checkout(mysqli $conn, int $userId): array {
    if (function_exists('column_exists') && !column_exists($conn, 'cart_items', 'variant_id')) {
        $stmt = $conn->prepare('SELECT c.id, c.product_id, c.selected_size, c.selected_color, c.quantity, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name FROM cart_items c JOIN products p ON p.id = c.product_id WHERE c.user_id=?');
    } else {
        $stmt = $conn->prepare('SELECT c.id, c.product_id, c.variant_id, c.selected_size, c.selected_color, c.quantity, c.unit_price, COALESCE(NULLIF(p.name, ""), p.product_name) AS name FROM cart_items c JOIN products p ON p.id = c.product_id WHERE c.user_id=?');
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }
    return $items;
}