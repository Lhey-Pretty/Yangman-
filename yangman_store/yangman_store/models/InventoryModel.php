<?php

function inventory_load_variants(mysqli $conn, int $productId): array {
    $variants = [];
    $stmt = $conn->prepare('SELECT id AS variant_id, size, color FROM product_variants WHERE product_id = ? ORDER BY size, color');
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $variants[] = $row;
    }
    $stmt->close();
    return $variants;
}

function inventory_get_branches(mysqli $conn, ?int $fixedBranchId = null): mysqli_result {
    return $fixedBranchId > 0
        ? $conn->query('SELECT id, name FROM branches WHERE id=' . (int)$fixedBranchId . ' AND deleted_at IS NULL ORDER BY name')
        : $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
}

function inventory_get_products(mysqli $conn): mysqli_result {
    return $conn->query('SELECT id, COALESCE(NULLIF(name,""), product_name) AS display_name, size FROM products WHERE is_active=1 AND deleted_at IS NULL ORDER BY display_name');
}

function inventory_get_suppliers(mysqli $conn): mysqli_result {
    return $conn->query('SELECT id, supplier_name FROM suppliers ORDER BY supplier_name');
}

function inventory_process_post(mysqli $conn, array $user, array $post, bool $isAdmin, bool $isStaff, ?int $fixedBranchId): array {
    $msg = '';
    $msgType = 'success';

    $branch = $fixedBranchId > 0 ? $fixedBranchId : (int)($post['branch_id'] ?? 0);
    $product = (int)($post['product_id'] ?? 0);
    $variantId = (int)($post['variant_id'] ?? 0);
    $supplierId = (int)($post['supplier_id'] ?? 0);
    if ($supplierId <= 0) {
        $supplierId = null;
    }
    $unit = trim($post['unit'] ?? 'pcs');
    $costPrice = (float)($post['cost_price'] ?? 0);
    $postMode = $post['mode'] ?? 'set';
    $qtyInput = (int)($post['qty_on_hand'] ?? 0);
    $reorder = (int)($post['reorder_level'] ?? 10);

    if ($branch <= 0 || $product <= 0) {
        return ['msg' => 'Please select a branch and a product.', 'msgType' => 'error'];
    }
    if ($isStaff && $postMode !== 'adjust') {
        return ['msg' => 'Staff can only adjust stock, not set exact values.', 'msgType' => 'error'];
    }

    $stmt = $conn->prepare(
        'SELECT id, qty_on_hand FROM inventory WHERE branch_id=? AND product_id=? ' .
        ($variantId > 0 ? 'AND variant_id=?' : 'AND (variant_id IS NULL OR variant_id=0)') .
        ' LIMIT 1'
    );
    if ($variantId > 0) {
        $stmt->bind_param('iii', $branch, $product, $variantId);
    } else {
        $stmt->bind_param('ii', $branch, $product);
    }
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($isStaff) {
        $currentQty = $existing ? (int)$existing['qty_on_hand'] : 0;
        $newQty = $currentQty + $qtyInput;
        if ($newQty < 0) {
            return ['msg' => 'Adjustment would bring stock below zero (current: ' . $currentQty . ').', 'msgType' => 'error'];
        }

        $stmt = $conn->prepare(
            'INSERT INTO inventory (branch_id, product_id, variant_id, supplier_id, qty_on_hand, unit, cost_price, reorder_level)
             VALUES (?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
               supplier_id   = VALUES(supplier_id),
               qty_on_hand   = VALUES(qty_on_hand),
               unit          = VALUES(unit),
               cost_price    = VALUES(cost_price),
               reorder_level = reorder_level'
        );
        if ($variantId > 0) {
            $stmt->bind_param('iiiisdi', $branch, $product, $variantId, $supplierId, $newQty, $unit, $costPrice, $reorder);
        } else {
            $variantIdNull = null;
            $stmt->bind_param('iiiisdi', $branch, $product, $variantIdNull, $supplierId, $newQty, $unit, $costPrice, $reorder);
        }
        $stmt->execute();

        write_audit_log($conn, 'ADJUST_INVENTORY', 'inventory', null, [
            'branch_id' => $branch,
            'product_id' => $product,
            'variant_id' => $variantId,
            'adjustment' => $qtyInput,
            'result_qty' => $newQty,
            'actor_role' => 'staff',
        ]);

        return ['msg' => 'Stock adjusted by ' . ($qtyInput >= 0 ? '+' : '') . $qtyInput . '. New qty: ' . $newQty . '.', 'msgType' => 'success'];
    }

    $stmt = $conn->prepare(
        'INSERT INTO inventory (branch_id, product_id, variant_id, supplier_id, qty_on_hand, unit, cost_price, reorder_level)
         VALUES (?,?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
           supplier_id   = VALUES(supplier_id),
           qty_on_hand   = VALUES(qty_on_hand),
           unit          = VALUES(unit),
           cost_price    = VALUES(cost_price),
           reorder_level = VALUES(reorder_level)'
    );
    if ($variantId > 0) {
        $stmt->bind_param('iiiisdi', $branch, $product, $variantId, $supplierId, $qtyInput, $unit, $costPrice, $reorder);
    } else {
        $variantIdNull = null;
        $stmt->bind_param('iiiisdi', $branch, $product, $variantIdNull, $supplierId, $qtyInput, $unit, $costPrice, $reorder);
    }
    $stmt->execute();

    write_audit_log($conn, 'UPSERT_INVENTORY', 'inventory', null, [
        'branch_id' => $branch,
        'product_id' => $product,
        'variant_id' => $variantId,
        'qty_on_hand' => $qtyInput,
        'actor_role' => 'admin',
    ]);

    return ['msg' => 'Inventory saved. Qty set to ' . $qtyInput . '.', 'msgType' => 'success'];
}

function inventory_get_edit_product(mysqli $conn, int $editId): ?array {
    if ($editId <= 0) {
        return null;
    }
    $stmt = $conn->prepare('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function inventory_get_stock_totals(mysqli $conn): array {
    $out = [];
    $res = $conn->query('SELECT product_id, SUM(qty_on_hand) AS total_stock FROM inventory GROUP BY product_id');
    while ($res && $row = $res->fetch_assoc()) {
        $out[(int)$row['product_id']] = (int)$row['total_stock'];
    }
    return $out;
}

function inventory_get_legacy_totals(mysqli $conn): array {
    $out = [];
    $res = $conn->query('SELECT product_id, SUM(qty_on_hand) AS total_stock FROM inventory WHERE variant_id IS NULL GROUP BY product_id');
    while ($res && $row = $res->fetch_assoc()) {
        $out[(int)$row['product_id']] = (int)$row['total_stock'];
    }
    return $out;
}

function inventory_get_variant_counts(mysqli $conn): array {
    $out = [];
    $res = $conn->query('SELECT product_id, COUNT(*) AS variant_count FROM product_variants GROUP BY product_id');
    while ($res && $row = $res->fetch_assoc()) {
        $out[(int)$row['product_id']] = (int)$row['variant_count'];
    }
    return $out;
}

function inventory_get_breakdown_by_product(mysqli $conn): array {
    $out = [];
    $res = $conn->query(
        'SELECT pv.product_id, pv.id AS variant_id, pv.size, COALESCE(NULLIF(pv.color, ""), "") AS color, COALESCE(SUM(i.qty_on_hand), 0) AS total_stock
         FROM product_variants pv
         LEFT JOIN inventory i ON i.variant_id = pv.id
         GROUP BY pv.id
         ORDER BY pv.product_id, pv.id'
    );
    while ($res && $row = $res->fetch_assoc()) {
        $out[(int)$row['product_id']][] = $row;
    }
    return $out;
}

function inventory_get_rows(mysqli $conn, ?int $fixedBranchId, int $filterBranch, string $filterProduct, int $filterLow): mysqli_result {
    $whereParts = ['p.deleted_at IS NULL', 'p.is_active = 1'];
    $params = [];
    $types  = '';

    if ($fixedBranchId > 0) {
        $whereParts[] = 'i.branch_id = ?';
        $params[] = $fixedBranchId;
        $types   .= 'i';
    }
    if ($filterBranch > 0) {
        $whereParts[] = 'i.branch_id = ?';
        $params[] = $filterBranch;
        $types   .= 'i';
    }
    if ($filterProduct !== '') {
        $whereParts[] = 'p.name LIKE ?';
        $params[] = '%' . $filterProduct . '%';
        $types   .= 's';
    }
    if ($filterLow) {
        $whereParts[] = 'i.qty_on_hand <= i.reorder_level';
    }

    $whereSQL = 'WHERE ' . implode(' AND ', $whereParts);

    $sql = "SELECT i.*, b.name branch_name,
                COALESCE(NULLIF(p.name,''), p.product_name) product_name,
                p.size, p.sku, p.image_url,
                CASE
                    WHEN COALESCE(i.cost_price, 0) > 0 THEN i.cost_price
                    ELSE ROUND(COALESCE(NULLIF(p.base_price, 0), p.price) * 0.60, 2)
                END AS display_cost,
                CASE WHEN COALESCE(i.cost_price, 0) > 0 THEN 0 ELSE 1 END AS is_estimated_cost,
                s.supplier_name
            FROM inventory i
            JOIN branches b  ON b.id = i.branch_id
            JOIN products p  ON p.id = i.product_id
            LEFT JOIN suppliers s ON s.id = i.supplier_id
            {$whereSQL}
            ORDER BY i.qty_on_hand ASC, i.id DESC";

    if ($params) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        return $stmt->get_result();
    }
    return $conn->query($sql);
}

function inventory_get_stats(mysqli $conn, ?int $fixedBranchId): array {
    $sql = 'SELECT COUNT(*) total, SUM(CASE WHEN qty_on_hand <= reorder_level THEN 1 ELSE 0 END) low_stock, SUM(CASE WHEN qty_on_hand = 0 THEN 1 ELSE 0 END) out_of_stock, SUM(qty_on_hand) total_units FROM inventory';
    if ($fixedBranchId > 0) {
        $sql .= ' WHERE branch_id=' . (int)$fixedBranchId;
    }
    return $conn->query($sql)->fetch_assoc() ?: [];
}

function production_get_rows(mysqli $conn, ?int $fixedBranchId, int $filterBranch, string $filterProduct): mysqli_result {
    $where = [];
    if ($fixedBranchId > 0) {
        $where[] = 'o.branch_id=' . (int)$fixedBranchId;
    }
    if ($filterBranch > 0) {
        $where[] = 'o.branch_id=' . (int)$filterBranch;
    }
    if ($filterProduct !== '') {
        $where[] = 'p.product_name LIKE "%' . $conn->real_escape_string($filterProduct) . '%"';
    }
    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) . ' AND ' : 'WHERE ';
    // show pending/approved/processing/ready_for_pickup
    $statusList = "o.status IN ('pending','approved','processing','ready_for_pickup')";

    $sql = 'SELECT o.id AS order_id, o.order_no, o.branch_id, o.status, o.created_at, oi.id AS order_item_id, oi.quantity, oi.unit_price, oi.selected_size, '
         . 'p.id AS product_id, COALESCE(NULLIF(p.name, ""), p.product_name, "Deleted Product") AS product_name, p.image_url, '
         . 'v.id AS variant_id, v.size, v.color, b.name AS branch_name '
         . 'FROM orders o '
         . 'JOIN order_items oi ON oi.order_id = o.id '
         . 'LEFT JOIN products p ON p.id = oi.product_id '
         . 'LEFT JOIN product_variants v ON v.id = oi.variant_id '
         . 'JOIN branches b ON b.id = o.branch_id '
         . $whereSQL . $statusList . ' '
         . 'ORDER BY o.created_at ASC, o.id DESC';

    return $conn->query($sql);
}

function production_get_stats(mysqli $conn, ?int $fixedBranchId): array {
    $where = " WHERE o.status IN ('pending','approved','processing','ready_for_pickup')";
    if ($fixedBranchId > 0) {
        $where .= ' AND o.branch_id=' . (int)$fixedBranchId;
    }
    $sql = "SELECT 
        COUNT(*) AS total,
        SUM(CASE WHEN o.status='processing' THEN 1 ELSE 0 END) AS in_production,
        SUM(CASE WHEN o.status='ready_for_pickup' THEN 1 ELSE 0 END) AS ready_for_pickup
      FROM orders o" . $where;
    return $conn->query($sql)->fetch_assoc() ?: ['total' => 0, 'in_production' => 0, 'ready_for_pickup' => 0];
}