<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../models/InventoryModel.php';

function inventory_page_context(mysqli $conn, array $user): array {
    $isAdmin = has_role(['admin', 'super_admin']);
    $isStaff = has_role(['staff']);
    $mode = $_GET['mode'] ?? 'all';
    $fixedBranchId = $isAdmin ? null : (int)($user['branch_id'] ?? 0);

    if (!empty($_GET['action']) && $_GET['action'] === 'load_variants') {
        header('Content-Type: application/json');
        $productId = (int)($_GET['product_id'] ?? 0);
        if ($productId <= 0) {
            echo json_encode(['success' => false, 'variants' => []]);
            exit;
        }
        echo json_encode(['success' => true, 'variants' => inventory_load_variants($conn, $productId)]);
        exit;
    }

    $msg = '';
    $msgType = 'success';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $result = inventory_process_post($conn, $user, $_POST, $isAdmin, $isStaff, $fixedBranchId);
        $msg = $result['msg'];
        $msgType = $result['msgType'];
    }

    $filterBranch = (int)($_GET['filter_branch'] ?? 0);
    $filterProduct = trim($_GET['filter_product'] ?? '');
    $filterLow = (int)($_GET['filter_low'] ?? 0);

    $editId = $isAdmin && !empty($_GET['edit_id']) ? (int)$_GET['edit_id'] : 0;

    // If called from production_queue page, return production-oriented rows/stats
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $isProductionView = strtolower($script) === 'production_queue.php';

    return [
        'user' => $user,
        'isAdmin' => $isAdmin,
        'isStaff' => $isStaff,
        'mode' => $mode,
        'fixedBranchId' => $fixedBranchId,
        'filterBranch' => $filterBranch,
        'filterProduct' => $filterProduct,
        'filterLow' => $filterLow,
        'msg' => $msg,
        'msgType' => $msgType,
        'branches' => inventory_get_branches($conn, $fixedBranchId),
        'products' => inventory_get_products($conn),
        'suppliers' => inventory_get_suppliers($conn),
        'rows' => $isProductionView ? production_get_rows($conn, $fixedBranchId, $filterBranch, $filterProduct) : inventory_get_rows($conn, $fixedBranchId, $filterBranch, $filterProduct, $filterLow),
        'statsRow' => $isProductionView ? production_get_stats($conn, $fixedBranchId) : inventory_get_stats($conn, $fixedBranchId),
        'editProduct' => inventory_get_edit_product($conn, $editId),
        'stockTotals' => inventory_get_stock_totals($conn),
        'legacyTotals' => inventory_get_legacy_totals($conn),
        'variantCounts' => inventory_get_variant_counts($conn),
        'breakdownByProduct' => inventory_get_breakdown_by_product($conn),
    ];
}