<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../models/ShopModel.php';

function cart_page_context(mysqli $conn, array $user): array {
    $userId = (int)$user['id'];
    $msg = '';
    $msgType = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // REQ #2: CSRF verification on all state-changing POST actions
        if (!verify_csrf()) {
            return [
                'msg'     => 'Invalid request token. Please refresh the page and try again.',
                'msgType' => 'error',
                'gcashQrImage'  => cart_get_setting($conn, 'gcash_qr_image', '../assets/images/gcash_qr.jpg'),
                'gcashAcctName' => cart_get_setting($conn, 'gcash_account_name', 'Store GCash'),
                'gcashNumber'   => cart_get_setting($conn, 'gcash_number', ''),
                'branches' => $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name'),
                'rows'     => cart_get_items($conn, $userId),
                'userId'   => $userId,
            ];
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'update_qty') {
            $msg = 'Quantity editing is disabled. Remove the item and add it again if you need a different quantity.';
            $msgType = 'error';
        }

        if ($action === 'remove_item') {
            cart_remove_item($conn, $userId, (int)($_POST['cart_id'] ?? 0));
            $msg = 'Item removed from cart.';
        }

        if ($action === 'checkout_cart') {
            $branchId = (int)($_POST['branch_id'] ?? 0);
            $paymentMethod = $_POST['payment_method'] ?? '';
            $paymentMethod = in_array($paymentMethod, ['cash', 'gcash'], true) ? $paymentMethod : null;

            if ($branchId <= 0) {
                $msg = 'Please select branch.';
                $msgType = 'error';
            } elseif (!$paymentMethod) {
                $msg = 'Please select payment method.';
                $msgType = 'error';
            } else {
                $cartItems = cart_get_items_for_checkout($conn, $userId);
                if (!$cartItems) {
                    $msg = 'Your cart is empty.';
                    $msgType = 'error';
                } else {
                    $total = 0.0;
                    foreach ($cartItems as $item) {
                        $total += ((float)$item['unit_price'] * (int)$item['quantity']);
                    }

                    // Create order WITHOUT requiring proof upload
                    $orderNo = 'WEB-CART-' . date('YmdHis') . '-' . random_int(100, 999);
                    $source = 'online';
                    $orderType = 'regular';
                    $status = 'pending';
                    $paymentStatus = 'unpaid'; // Always unpaid initially
                    $orderStmt = $conn->prepare('INSERT INTO orders (order_no, client_user_id, branch_id, sales_source, order_type, status, subtotal, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
                    $orderStmt->bind_param('siisssddss', $orderNo, $userId, $branchId, $source, $orderType, $status, $total, $total, $paymentMethod, $paymentStatus);
                    
                    if ($orderStmt->execute()) {
                        $orderId = (int)$conn->insert_id;
                        $itemStmt = $conn->prepare('INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)');
                        foreach ($cartItems as $item) {
                            $lineTotal = (float)$item['unit_price'] * (int)$item['quantity'];
                            $variantId = isset($item['variant_id']) && (int)$item['variant_id'] > 0 ? (int)$item['variant_id'] : null;
                            $selSize = isset($item['selected_size']) ? $item['selected_size'] : null;
                            if ($variantId !== null) {
                                $itemStmt->bind_param('iiisidd', $orderId, $item['product_id'], $variantId, $selSize, $item['quantity'], $item['unit_price'], $lineTotal);
                            } else {
                                $variantNull = null;
                                $itemStmt->bind_param('iiisidd', $orderId, $item['product_id'], $variantNull, $selSize, $item['quantity'], $item['unit_price'], $lineTotal);
                            }
                            $itemStmt->execute();
                        }

                        $clearStmt = $conn->prepare('DELETE FROM cart_items WHERE user_id=?');
                        $clearStmt->bind_param('i', $userId);
                        $clearStmt->execute();

                        write_audit_log($conn, 'CHECKOUT_CART_ORDER', 'orders', $orderId, [
                            'order_no' => $orderNo,
                            'branch_id' => $branchId,
                            'payment_method' => $paymentMethod,
                            'total_amount' => $total,
                        ]);

                        // Redirect to payment confirmation for GCash so customer sees QR and can upload proof
                        if ($paymentMethod === 'gcash') {
                            header('Location: payment_confirmation.php?order_id=' . $orderId);
                        } else {
                            header('Location: my_orders.php?order_id=' . $orderId);
                        }
                        exit;
                    } else {
                        $msg = 'Failed checkout: ' . $conn->error;
                        $msgType = 'error';
                    }
                }
            }
        }

        if ($action === 'buy_now_item') {
            $cartId = (int)($_POST['cart_id'] ?? 0);
            $item = $cartId > 0 ? cart_get_item_by_id($conn, $userId, $cartId) : null;
            $paymentMethod = $_POST['payment_method'] ?? 'cash';
            $paymentMethod = in_array($paymentMethod, ['cash', 'gcash'], true) ? $paymentMethod : 'cash';

            if (!$item) {
                $msg = 'Cart item not found.';
                $msgType = 'error';
            } else {
                $branchId = (int)($user['branch_id'] ?? 0);
                if ($branchId <= 0) {
                    $branchRow = $conn->query('SELECT id FROM branches WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1');
                    $branchId = (int)(($branchRow && ($b = $branchRow->fetch_assoc())) ? ($b['id'] ?? 0) : 0);
                }

                if ($branchId <= 0) {
                    $msg = 'No branch available for checkout.';
                    $msgType = 'error';
                } else {
                    try {
                        $variantId = isset($item['variant_id']) && (int)$item['variant_id'] > 0 ? (int)$item['variant_id'] : null;
                        $unitPrice = (float)($item['unit_price'] ?? 0);
                        $qty = max(1, (int)($item['quantity'] ?? 1));
                        $orderId = shop_buy_now($conn, $userId, $branchId, (int)$item['product_id'], $variantId, $qty, $paymentMethod, $unitPrice);
                        $chk = $conn->prepare('SELECT order_no FROM orders WHERE id=? AND client_user_id=? LIMIT 1');
                        $chk->bind_param('ii', $orderId, $userId);
                        $chk->execute();
                        $orderNo = (string)($chk->get_result()->fetch_assoc()['order_no'] ?? '');
                        $chk->close();

                        write_audit_log($conn, 'CART_BUY_NOW_ITEM', 'orders', $orderId, [
                            'order_no' => $orderNo,
                            'branch_id' => $branchId,
                            'cart_id' => $cartId,
                            'product_id' => (int)$item['product_id'],
                            'quantity' => $qty,
                            'payment_method' => $paymentMethod,
                        ]);

                        if ($paymentMethod === 'gcash') {
                            header('Location: payment_confirmation.php?order_id=' . $orderId);
                        } else {
                            header('Location: my_orders.php?order_id=' . $orderId);
                        }
                        exit;
                    } catch (mysqli_sql_exception $e) {
                        log_error($conn, 'CART_BUY_NOW_ITEM_FAILED', $e->getMessage(), __FILE__, __LINE__, $userId, 'error');
                        $msg = 'Unable to buy this item right now. Please try again.';
                        $msgType = 'error';
                    }
                }
            }
        }

        if ($action === 'buy_now_selected') {
            $selectedIds = $_POST['selected_cart_ids'] ?? [];
            if (!is_array($selectedIds)) {
                $selectedIds = [$selectedIds];
            }
            $paymentMethod = $_POST['payment_method'] ?? 'cash';
            $paymentMethod = in_array($paymentMethod, ['cash', 'gcash'], true) ? $paymentMethod : 'cash';

            $items = cart_get_items_by_ids($conn, $userId, $selectedIds);

            if (!$items) {
                $msg = 'Please select at least one cart item.';
                $msgType = 'error';
            } else {
                $branchId = (int)($user['branch_id'] ?? 0);
                if ($branchId <= 0) {
                    $branchRow = $conn->query('SELECT id FROM branches WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1');
                    $branchId = (int)(($branchRow && ($b = $branchRow->fetch_assoc())) ? ($b['id'] ?? 0) : 0);
                }

                if ($branchId <= 0) {
                    $msg = 'No branch available for checkout.';
                    $msgType = 'error';
                } else {
                    try {
                        $total = 0.0;
                        foreach ($items as $item) {
                            $total += ((float)$item['unit_price'] * (int)$item['quantity']);
                        }

                        $orderNo = 'WEB-CART-' . date('YmdHis') . '-' . random_int(100, 999);
                        $source = 'online';
                        $orderType = 'regular';
                        $status = 'pending';
                        $paymentStatus = 'unpaid';

                        $orderStmt = $conn->prepare('INSERT INTO orders (order_no, client_user_id, branch_id, sales_source, order_type, status, subtotal, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
                        $orderStmt->bind_param('siisssddss', $orderNo, $userId, $branchId, $source, $orderType, $status, $total, $total, $paymentMethod, $paymentStatus);

                        if (!$orderStmt->execute()) {
                            throw new mysqli_sql_exception($orderStmt->error, $orderStmt->errno);
                        }

                        $orderId = (int)$conn->insert_id;
                        $itemStmt = $conn->prepare('INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)');

                        foreach ($items as $item) {
                            $lineTotal = (float)$item['unit_price'] * (int)$item['quantity'];
                            $variantId = isset($item['variant_id']) && (int)$item['variant_id'] > 0 ? (int)$item['variant_id'] : null;
                            $selSize = isset($item['selected_size']) ? $item['selected_size'] : null;
                            if ($variantId !== null) {
                                $itemStmt->bind_param('iiisidd', $orderId, $item['product_id'], $variantId, $selSize, $item['quantity'], $item['unit_price'], $lineTotal);
                            } else {
                                $variantNull = null;
                                $itemStmt->bind_param('iiisidd', $orderId, $item['product_id'], $variantNull, $selSize, $item['quantity'], $item['unit_price'], $lineTotal);
                            }
                            $itemStmt->execute();
                        }

                        write_audit_log($conn, 'BUY_NOW_SELECTED_ORDER', 'orders', $orderId, [
                            'order_no' => $orderNo,
                            'branch_id' => $branchId,
                            'selected_cart_ids' => array_values(array_map('intval', $selectedIds)),
                            'total_amount' => $total,
                            'payment_method' => $paymentMethod,
                        ]);

                        if ($paymentMethod === 'gcash') {
                            header('Location: payment_confirmation.php?order_id=' . $orderId);
                        } else {
                            header('Location: my_orders.php?order_id=' . $orderId);
                        }
                        exit;
                    } catch (mysqli_sql_exception $e) {
                        log_error($conn, 'BUY_NOW_SELECTED_FAILED', $e->getMessage(), __FILE__, __LINE__, $userId, 'error');
                        $msg = 'Unable to buy selected items right now. Please try again.';
                        $msgType = 'error';
                    }
                }
            }
        }

        if ($action === 'upload_gcash_proof') {
            $orderId = (int)($_POST['order_id'] ?? 0);
            $chk = $conn->prepare('SELECT id, order_no, payment_method, gcash_proof_path FROM orders WHERE id=? AND client_user_id=? AND payment_method="gcash"');
            $chk->bind_param('ii', $orderId, $userId);
            $chk->execute();
            $order = $chk->get_result()->fetch_assoc();

            if (!$order) {
                $msg = 'Order not found or not a GCash order.';
                $msgType = 'error';
            } elseif (empty($_FILES['gcash_proof']['tmp_name'])) {
                $msg = 'No file uploaded.';
                $msgType = 'error';
            } else {
                $uploadError = null;
                $proofPath = store_uploaded_image($_FILES['gcash_proof'], __DIR__ . '/../public/uploads/gcash_proofs/', 'uploads/gcash_proofs', 'gcash_' . $userId . '_' . $orderId, ['jpg', 'jpeg', 'png', 'webp', 'gif'], 5 * 1024 * 1024, $uploadError);
                if (!$proofPath) {
                    $msg = $uploadError ?: 'Unable to save proof.';
                    $msgType = 'error';
                } else {
                    $now = date('Y-m-d H:i:s');
                    $upd = $conn->prepare('UPDATE orders SET gcash_proof_path=?, gcash_proof_uploaded_at=?, payment_status="partial" WHERE id=? AND client_user_id=?');
                    $upd->bind_param('ssii', $proofPath, $now, $orderId, $userId);
                    $upd->execute();
                    write_audit_log($conn, 'GCASH_PROOF_UPLOADED', 'orders', $orderId, ['file' => basename($proofPath)]);
                    $msg = '✅ Proof of payment uploaded for order ' . $order['order_no'] . '. Awaiting staff verification.';
                }
            }
        }
    }

    return [
        'msg' => $msg,
        'msgType' => $msgType,
        'gcashQrImage' => cart_get_setting($conn, 'gcash_qr_image', '../assets/images/gcash_qr.jpg'),
        'gcashAcctName' => cart_get_setting($conn, 'gcash_account_name', 'Store GCash'),
        'gcashNumber' => cart_get_setting($conn, 'gcash_number', ''),
        'branches' => $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name'),
        'rows' => cart_get_items($conn, $userId),
        'userId' => $userId,
    ];
}