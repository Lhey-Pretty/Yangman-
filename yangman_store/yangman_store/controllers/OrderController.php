<?php

require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../models/OrderModel.php';

function order_page_context(mysqli $conn, array $user): array {
    $userId = (int)$user['id'];
    $msg = '';
    $msgType = 'success';

    $highlightOrderId = (int)($_GET['order_id'] ?? 0);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_gcash_proof') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $order = order_validate_client_gcash_order($conn, $orderId, $userId);

        if (!$order) {
            $msg = 'Order not found or not a GCash order.';
            $msgType = 'error';
        } elseif (empty($_FILES['gcash_proof']['tmp_name'])) {
            $msg = 'No file uploaded.';
            $msgType = 'error';
        } else {
            $uploadError = null;
            $proofPath = store_uploaded_image(
                $_FILES['gcash_proof'],
                __DIR__ . '/../public/uploads/gcash_proofs/',
                'uploads/gcash_proofs',
                'gcash_' . $userId . '_' . $orderId,
                ['jpg', 'jpeg', 'png', 'webp', 'gif'],
                5 * 1024 * 1024,
                $uploadError
            );

            if (!$proofPath) {
                $msg = $uploadError ?: 'Unable to save proof.';
                $msgType = 'error';
            } else {
                order_update_gcash_proof($conn, $orderId, $userId, $proofPath, date('Y-m-d H:i:s'));
                write_audit_log($conn, 'GCASH_PROOF_UPLOADED', 'orders', $orderId, ['file' => basename($proofPath)]);
                $msg = '✅ Proof of payment uploaded for order ' . $order['order_no'] . '. Awaiting staff verification.';
            }
        }
    }

    $page = max(1, (int)($_GET['page'] ?? 1));
    $search = trim($_GET['q'] ?? '');
    $ordersResult = order_get_client_orders($conn, $userId, $page, 10, $search);

    // Collect all order IDs on this page then fetch their items in one query (no N+1)
    $ordersList = [];
    while ($row = $ordersResult['result']->fetch_assoc()) {
        $ordersList[] = $row;
    }
    $orderIds   = array_column($ordersList, 'id');
    $orderItems = order_get_items_bulk($conn, $orderIds);

    return [
        'msg'          => $msg,
        'msgType'      => $msgType,
        'search'       => $search,
        'gcashQrImage' => order_get_setting($conn, 'gcash_qr_image', '../assets/images/gcash_qr.jpg'),
        'gcashAcctName'=> order_get_setting($conn, 'gcash_account_name', 'Store GCash'),
        'gcashNumber'  => order_get_setting($conn, 'gcash_number', ''),
        'highlightOrder' => order_get_highlight_order($conn, $highlightOrderId, $userId),
        'orders'       => $ordersList,   // now a plain array, not a result set
        'orderItems'   => $orderItems,   // keyed by order_id
        'orderPagination' => [
            'total'      => $ordersResult['total'],
            'page'       => $ordersResult['page'],
            'perPage'    => $ordersResult['perPage'],
            'totalPages' => $ordersResult['totalPages'],
        ],
    ];
}