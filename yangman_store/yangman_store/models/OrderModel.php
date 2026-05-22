<?php

function order_get_setting(mysqli $conn, string $key, string $default = ''): string {
    $stmt = $conn->prepare('SELECT setting_value FROM system_settings WHERE setting_key=? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    return $res ? (string)$res['setting_value'] : $default;
}

function order_get_highlight_order(mysqli $conn, int $orderId, int $userId): ?array {
    if ($orderId <= 0) {
        return null;
    }

    $stmt = $conn->prepare('SELECT o.id, o.order_no, o.total_amount, o.payment_method, o.payment_status, o.status, b.name AS branch_name FROM orders o LEFT JOIN branches b ON b.id=o.branch_id WHERE o.id=? AND o.client_user_id=? LIMIT 1');
    $stmt->bind_param('ii', $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $order ?: null;
}

/**
 * Fetch all order items for a given order id.
 * Returns array of rows: product_name, selected_size, color, quantity, unit_price, line_total
 */
function order_get_items(mysqli $conn, int $orderId): array {
    $stmt = $conn->prepare(
        "SELECT
            COALESCE(NULLIF(p.name,''), p.product_name, 'Unknown') AS product_name,
            COALESCE(NULLIF(oi.selected_size,''), NULLIF(v.size,''), '') AS size,
            oi.quantity,
            oi.unit_price,
            oi.line_total
         FROM order_items oi
         LEFT JOIN products p        ON p.id = oi.product_id
         LEFT JOIN product_variants v ON v.id = oi.variant_id
         WHERE oi.order_id = ?
         ORDER BY oi.id ASC"
    );
    if (!$stmt) return [];
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $rows = [];
    $res  = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * Fetch order items for multiple order IDs in one query (avoids N+1).
 * Returns array keyed by order_id.
 */
function order_get_items_bulk(mysqli $conn, array $orderIds): array {
    $orderIds = array_values(array_filter(array_map('intval', $orderIds)));
    if (empty($orderIds)) return [];

    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $types = str_repeat('i', count($orderIds));

    $stmt = $conn->prepare(
        "SELECT
            oi.order_id,
            COALESCE(NULLIF(p.name,''), p.product_name, 'Unknown') AS product_name,
            COALESCE(NULLIF(oi.selected_size,''), NULLIF(v.size,''), '')  AS size,
            oi.quantity,
            oi.unit_price,
            oi.line_total,
            p.image_url
         FROM order_items oi
         LEFT JOIN products p        ON p.id = oi.product_id
         LEFT JOIN product_variants v ON v.id = oi.variant_id
         WHERE oi.order_id IN ({$placeholders})
         ORDER BY oi.order_id ASC, oi.id ASC"
    );
    if (!$stmt) return [];
    $stmt->bind_param($types, ...$orderIds);
    $stmt->execute();

    $map = [];
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $map[(int)$row['order_id']][] = $row;
    }
    $stmt->close();
    return $map;
}

function order_get_client_orders(mysqli $conn, int $userId, int $page = 1, int $perPage = 10, string $search = ''): array {
    $where  = ['o.client_user_id = ?'];
    $params = [$userId];
    $types  = 'i';

    if ($search !== '') {
        $like     = '%' . $search . '%';
        $where[]  = '(o.order_no LIKE ? OR o.status LIKE ? OR o.payment_status LIKE ?)';
        $params   = array_merge($params, [$like, $like, $like]);
        $types   .= 'sss';
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = $conn->prepare("SELECT COUNT(*) c FROM orders o WHERE {$whereSql}");
    $countStmt->bind_param($types, ...$params);
    $countStmt->execute();
    $total = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
    $countStmt->close();

    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;

    $rowParams = array_merge($params, [$perPage, $offset]);
    $rowTypes  = $types . 'ii';
    $stmt = $conn->prepare(
        "SELECT o.*, b.name branch_name, c.work_status, c.target_date, c.image_url, c.design_description, c.shirt_type, c.shirt_size, c.shirt_color
         FROM orders o
         JOIN branches b ON b.id = o.branch_id
         LEFT JOIN customization_requests c ON c.order_id = o.id
         WHERE {$whereSql}
         ORDER BY o.id DESC LIMIT ? OFFSET ?"
    );
    $stmt->bind_param($rowTypes, ...$rowParams);
    $stmt->execute();

    return [
        'result'     => $stmt->get_result(),
        'total'      => $total,
        'page'       => $page,
        'perPage'    => $perPage,
        'totalPages' => $totalPages,
    ];
}

function order_validate_client_gcash_order(mysqli $conn, int $orderId, int $userId): ?array {
    $stmt = $conn->prepare('SELECT id, order_no, payment_method, gcash_proof_path FROM orders WHERE id=? AND client_user_id=? AND payment_method="gcash"');
    $stmt->bind_param('ii', $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $order ?: null;
}

function order_update_gcash_proof(mysqli $conn, int $orderId, int $userId, string $proofPath, string $timestamp): void {
    $upd = $conn->prepare('UPDATE orders SET gcash_proof_path=?, gcash_proof_uploaded_at=?, payment_status="partial" WHERE id=? AND client_user_id=?');
    $upd->bind_param('ssii', $proofPath, $timestamp, $orderId, $userId);
    $upd->execute();
}