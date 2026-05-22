<?php

function report_get_branches(mysqli $conn, int $filterBranchId = 0): array {
    if ($filterBranchId > 0) {
        $result = $conn->prepare('SELECT id, name FROM branches WHERE id = ? AND deleted_at IS NULL ORDER BY name');
        $result->bind_param('i', $filterBranchId);
        $result->execute();
        $result = $result->get_result();
    } else {
        $result = $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
    }
    $branches = [];
    while ($result && $row = $result->fetch_assoc()) {
        $branches[] = $row;
    }
    return $branches;
}

function report_normalize_filters(array $input): array {
    $reportType = $input['type'] ?? 'sales';
    $preset = $input['preset'] ?? 'custom';
    $dateFrom = $input['date_from'] ?? date('Y-m-01');
    $dateTo = $input['date_to'] ?? date('Y-m-d');
    $branchId = (int)($input['branch_id'] ?? 0);

    $validPresets = ['today', 'week', 'month', 'year', 'custom'];
    if (!in_array($preset, $validPresets, true)) {
        $preset = 'custom';
    }

    if ($preset !== 'custom') {
        if ($preset === 'today') {
            $dateFrom = date('Y-m-d');
            $dateTo = date('Y-m-d');
        } elseif ($preset === 'week') {
            $dateFrom = date('Y-m-d', strtotime('monday this week'));
            $dateTo = date('Y-m-d', strtotime('sunday this week'));
        } elseif ($preset === 'month') {
            $dateFrom = date('Y-m-01');
            $dateTo = date('Y-m-t');
        } elseif ($preset === 'year') {
            $dateFrom = date('Y-01-01');
            $dateTo = date('Y-12-31');
        }
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $dateFrom = date('Y-m-01');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $dateTo = date('Y-m-d');
    }
    if ($dateFrom > $dateTo) {
        $tmp = $dateFrom;
        $dateFrom = $dateTo;
        $dateTo = $tmp;
    }

    return [
        'reportType' => $reportType,
        'preset' => $preset,
        'dateFrom' => $dateFrom,
        'dateTo' => $dateTo,
        'branchId' => $branchId,
    ];
}

function report_fetch_rows(mysqli $conn, string $reportType, string $dateFrom, string $dateTo, int $branchId, int $page = 1, int $perPage = 6): array {
    // Validate reportType against whitelist (#15 fix)
    $validTypes = ['sales', 'audit', 'inventory'];
    if (!in_array($reportType, $validTypes, true)) {
        $reportType = 'sales';
    }

    $offset = max(0, ($page - 1) * $perPage);
    $rows   = [];
    $total  = 0;

    if ($reportType === 'sales') {
        $branchSql = $branchId > 0 ? ' AND o.branch_id = ?' : '';

        // Count
        $cSql  = "SELECT COUNT(*) c FROM (
            SELECT DATE(o.created_at) AS sale_date, o.branch_id
            FROM orders o
            WHERE o.deleted_at IS NULL
              AND (o.status='completed' OR o.payment_status='paid')
              AND DATE(o.created_at) BETWEEN ? AND ?
              {$branchSql}
            GROUP BY DATE(o.created_at), o.branch_id
        ) sub";
        $cStmt = $conn->prepare($cSql);
        if ($branchId > 0) { $cStmt->bind_param('ssi', $dateFrom, $dateTo, $branchId); }
        else                { $cStmt->bind_param('ss',  $dateFrom, $dateTo); }
        $cStmt->execute();
        $total = (int)($cStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $cStmt->close();

        // Data
        $sql  = "SELECT DATE(o.created_at) AS sale_date, o.branch_id, b.name AS branch_name,
                        COUNT(o.id) AS total_orders,
                        SUM(o.total_amount) AS total_sales,
                        SUM(o.discount) AS total_discount,
                        AVG(o.total_amount) AS avg_order_value
                 FROM orders o LEFT JOIN branches b ON o.branch_id = b.id
                 WHERE o.deleted_at IS NULL
                   AND (o.status='completed' OR o.payment_status='paid')
                   AND DATE(o.created_at) BETWEEN ? AND ?
                   {$branchSql}
                 GROUP BY DATE(o.created_at), o.branch_id, b.name
                 ORDER BY sale_date DESC
                 LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        if ($branchId > 0) { $stmt->bind_param('ssiii', $dateFrom, $dateTo, $branchId, $perPage, $offset); }
        else                { $stmt->bind_param('ssii',  $dateFrom, $dateTo, $perPage, $offset); }
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) { $rows[] = $row; }
        $stmt->close();

    } elseif ($reportType === 'audit') {
        $branchSql = $branchId > 0 ? ' AND a.branch_id = ?' : '';

        $cSql  = "SELECT COUNT(*) c FROM audit_logs a WHERE DATE(a.created_at) BETWEEN ? AND ? {$branchSql}";
        $cStmt = $conn->prepare($cSql);
        if ($branchId > 0) { $cStmt->bind_param('ssi', $dateFrom, $dateTo, $branchId); }
        else                { $cStmt->bind_param('ss',  $dateFrom, $dateTo); }
        $cStmt->execute();
        $total = (int)($cStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $cStmt->close();

        $sql  = "SELECT a.created_at, a.action, a.entity,
                        u.full_name AS user_name, b.name AS branch_name
                 FROM audit_logs a
                 LEFT JOIN users u    ON a.user_id    = u.id
                 LEFT JOIN branches b ON a.branch_id  = b.id
                 WHERE DATE(a.created_at) BETWEEN ? AND ?
                   {$branchSql}
                 ORDER BY a.created_at DESC
                 LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        if ($branchId > 0) { $stmt->bind_param('ssiii', $dateFrom, $dateTo, $branchId, $perPage, $offset); }
        else                { $stmt->bind_param('ssii',  $dateFrom, $dateTo, $perPage, $offset); }
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) { $rows[] = $row; }
        $stmt->close();

    } elseif ($reportType === 'inventory') {
        $branchSql = $branchId > 0 ? ' AND i.branch_id = ?' : '';

        $cSql  = "SELECT COUNT(*) c FROM inventory i
                  JOIN products p ON i.product_id = p.id
                  WHERE p.deleted_at IS NULL {$branchSql}";
        $cStmt = $conn->prepare($cSql);
        if ($branchId > 0) { $cStmt->bind_param('i', $branchId); }
        $cStmt->execute();
        $total = (int)($cStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $cStmt->close();

        $sql  = "SELECT p.sku, p.product_name, i.branch_id, b.name AS branch_name,
                        i.qty_on_hand, i.reorder_level,
                        (i.reorder_level - i.qty_on_hand) AS shortage_qty, p.price
                 FROM inventory i
                 JOIN products p  ON i.product_id = p.id
                 JOIN branches b  ON i.branch_id  = b.id
                 WHERE p.deleted_at IS NULL {$branchSql}
                 ORDER BY i.branch_id, i.qty_on_hand ASC
                 LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        if ($branchId > 0) { $stmt->bind_param('iii', $branchId, $perPage, $offset); }
        else                { $stmt->bind_param('ii',  $perPage, $offset); }
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) { $rows[] = $row; }
        $stmt->close();
    }

    return ['rows' => $rows, 'total' => $total];
}

function report_title_for(string $reportType): string {
    return match ($reportType) {
        'audit' => 'Audit Log Report',
        'inventory' => 'Inventory Report',
        default => 'Sales Report',
    };
}