<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../models/ShopModel.php';

function shop_page_context(mysqli $conn, array $user): array {
    $userId = (int)$user['id'];
    $msg = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // REQ #2: CSRF verification on all state-changing POST actions
        if (!verify_csrf()) {
            $page = max(1, (int)($_GET['page'] ?? 1));
            $catalogResult = shop_get_catalog_items($conn, $page, 12);
            return [
                'msg'      => 'Invalid request token. Please refresh the page and try again.',
                'branches' => shop_get_branches($conn),
                'catalogItems'      => $catalogResult['items'],
                'catalogPagination' => [
                    'total'      => $catalogResult['total'],
                    'page'       => $catalogResult['page'],
                    'perPage'    => $catalogResult['perPage'],
                    'totalPages' => $catalogResult['totalPages'],
                ],
            ];
        }

        $action = $_POST['action'] ?? '';
        $branchId = (int)($_POST['branch_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        
        // Check if this is bulk submission (support either 'sizes' or 'sizes[]' keys)
        $isBulk = (isset($_POST['sizes']) || isset($_POST['sizes[]'])) && (isset($_POST['quantities']) || isset($_POST['quantities[]'])) && (isset($_POST['variant_ids']) || isset($_POST['variant_ids[]']));

        if ($isBulk) {
            // Handle bulk order
            $sizesJson = $_POST['sizes[]'] ?? $_POST['sizes'] ?? '[]';
            $qtiesJson = $_POST['quantities[]'] ?? $_POST['quantities'] ?? '[]';
            $variantIdsJson = $_POST['variant_ids[]'] ?? $_POST['variant_ids'] ?? '[]';

            $sizes = is_array($sizesJson) ? $sizesJson : (json_decode($sizesJson, true) ?: []);
            $quantities = is_array($qtiesJson) ? $qtiesJson : (json_decode($qtiesJson, true) ?: []);
            $variantIds = is_array($variantIdsJson) ? $variantIdsJson : (json_decode($variantIdsJson, true) ?: []);

            if (empty($sizes) || count($sizes) !== count($quantities) || count($sizes) !== count($variantIds)) {
                $msg = 'Invalid bulk order data.';
            } else {
                $product = shop_get_product($conn, $productId);
                if (!$product) {
                    $msg = 'Invalid product selected.';
                } else {
                    // Validate all variants first
                    $validVariants = [];
                    $allValid = true;

                    foreach ($variantIds as $idx => $variantId) {
                        $variantId = (int)$variantId;
                        $qty = max(1, (int)($quantities[$idx] ?? 1));
                        $size = trim($sizes[$idx] ?? '');

                        $foundVariant = null;
                        if ($variantId > 0) {
                            foreach ($product['variants'] as $v) {
                                if ((int)$v['variant_id'] === $variantId) {
                                    $foundVariant = $v;
                                    break;
                                }
                            }
                            if (!$foundVariant) {
                                $msg = "Variant for size '{$size}' not found.";
                                $allValid = false;
                                break;
                            }
                        }

                        // If variantId is 0 (no matching variant), allow freeform size — will use product base price
                        $validVariants[] = [
                            'variant_id' => $variantId,
                            'product_id' => $productId,
                            'size' => $size,
                            'qty' => $qty,
                            'variant' => $foundVariant
                        ];
                    }

                    if ($allValid) {
                        if (strpos($action, 'bulk') !== false && strpos($action, 'add_to_cart') !== false) {
                            // Bulk add to cart
                            $addedCount = 0;
                            try {
                                foreach ($validVariants as $item) {
                                    $unitPrice = $item['variant']['price'] ?? (float)($product['price'] ?? $product['base_price'] ?? 0.0);
                                    if (shop_add_to_cart($conn, $userId, $item['product_id'], $item['variant_id'], $item['qty'], $item['size'], '', $unitPrice)) {
                                        $addedCount++;
                                        write_audit_log($conn, 'ADD_TO_CART_BULK', 'cart_items', null, [
                                            'user_id' => $userId,
                                            'product_id' => $item['product_id'],
                                            'variant_id' => $item['variant_id'],
                                            'quantity' => $item['qty'],
                                            'size' => $item['size'],
                                        ]);
                                    }
                                }
                                if ($addedCount > 0) {
                                    $msg = "Added {$addedCount} item(s) to cart successfully.";
                                } else {
                                    $msg = 'Failed to add items to cart.';
                                }
                            } catch (mysqli_sql_exception $e) {
                                log_error($conn, 'BULK_CART_INSERT_FAILED', $e->getMessage(), __FILE__, __LINE__, $userId, 'error');
                                $msg = 'Unable to add items to cart right now. Please try again.';
                            }
                        } elseif (strpos($action, 'bulk') !== false && strpos($action, 'buy_now') !== false) {
                            // Bulk buy now
                            $paymentMethod = $_POST['payment_method'] ?? '';
                            $paymentMethod = in_array($paymentMethod, ['cash', 'gcash'], true) ? $paymentMethod : null;

                            if ($branchId <= 0) {
                                $msg = 'Please select a branch first.';
                            } elseif (!$paymentMethod) {
                                $msg = 'Please select a payment method.';
                            } else {
                                try {
                                    $orderId = null;
                                    $itemCount = 0;

                                    foreach ($validVariants as $item) {
                                            $unitPrice = $item['variant']['price'] ?? (float)($product['price'] ?? $product['base_price'] ?? 0.0);
                                        
                                        if (!$orderId) {
                                            // Create order on first item
                                            $unitPrice = $item['variant']['price'] ?? (float)($product['price'] ?? $product['base_price'] ?? 0.0);
                                            $orderId = shop_buy_now($conn, $userId, $branchId, $item['product_id'], $item['variant_id'], $item['qty'], $paymentMethod, $unitPrice, $item['size']);
                                            $itemCount = 1;
                                        } else {
                                            // Add subsequent items to the same order � use prepared statement (no raw SQL)
                                            $addStmt = $conn->prepare('INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)');
                                            if (!$addStmt) { throw new Exception($conn->error); }
                                            $addVariantId = (int)$item['variant_id'] > 0 ? (int)$item['variant_id'] : null;
                                            $addSize      = (string)$item['size'];
                                            $addQty       = (int)$item['qty'];
                                            $addPrice     = (float)$unitPrice;
                                            $addLineTotal  = $addPrice * $addQty;
                                            $addProductId  = (int)$item['product_id'];
                                            $addStmt->bind_param('iiisidd', $orderId, $addProductId, $addVariantId, $addSize, $addQty, $addPrice, $addLineTotal);
                                            if (!$addStmt->execute()) { $err = $addStmt->error; $addStmt->close(); throw new Exception($err); }
                                            $addStmt->close();
                                            $itemCount++;
                                        }
                                    }

                                    if ($orderId) {
                                        $orderNoStmt = $conn->prepare('SELECT order_no FROM orders WHERE id=? AND client_user_id=? LIMIT 1');
                                        $orderNoStmt->bind_param('ii', $orderId, $userId);
                                        $orderNoStmt->execute();
                                        $orderNo = (string)($orderNoStmt->get_result()->fetch_assoc()['order_no'] ?? '');
                                        $orderNoStmt->close();

                                        write_audit_log($conn, 'CUSTOMER_BUY_NOW_BULK_ORDER', 'orders', $orderId, [
                                            'order_no' => $orderNo,
                                            'branch_id' => $branchId,
                                            'item_count' => $itemCount,
                                            'total_units' => array_sum($quantities),
                                            'payment_method' => $paymentMethod,
                                        ]);

                                        if ($paymentMethod === 'gcash') {
                                            header('Location: ../client/payment_confirmation.php?order_id=' . $orderId);
                                            exit;
                                        }

                                        $msg = "Order placed successfully: {$orderNo} ({$itemCount} size variants)";
                                    } else {
                                        $msg = 'Failed to create order.';
                                    }
                                } catch (Exception $e) {
                                    log_error($conn, 'BULK_BUY_NOW_FAILED', $e->getMessage(), __FILE__, __LINE__, $userId, 'error');
                                    $msg = 'Unable to place order right now. Please try again.';
                                }
                            }
                        }
                    }
                }
            }
        } else {
            // Original single-item logic (for backward compatibility)
            $variantId = (int)($_POST['variant_id'] ?? 0) ?: null;
            $unitPrice = (float)($_POST['unit_price'] ?? 0);
            $qty = max(1, (int)($_POST['quantity'] ?? 1));
            $selectedSize = trim($_POST['selected_size'] ?? '');
            $selectedColor = trim($_POST['selected_color'] ?? '');
            $paymentMethod = $_POST['payment_method'] ?? '';
            $paymentMethod = in_array($paymentMethod, ['cash', 'gcash'], true) ? $paymentMethod : null;

            $product = shop_get_product($conn, $productId);
            if (!$product) {
                $msg = 'Invalid product selected.';
            } else {
                // Validate variant if provided
                $validVariant = null;
                if ($variantId !== null) {
                    foreach ($product['variants'] as $v) {
                        if ((int)$v['variant_id'] === (int)$variantId) {
                            $validVariant = $v;
                            break;
                        }
                    }
                    if (!$validVariant) {
                        $msg = 'Selected variant not found for this product.';
                    }
                }
            }

            if (empty($msg) && $action === 'add_to_cart') {
                try {
                    if (shop_add_to_cart($conn, $userId, $productId, $variantId, $qty, $selectedSize, $selectedColor, $unitPrice ?: ($validVariant['price'] ?? 0.0))) {
                        $msg = 'Added to cart successfully.';
                        write_audit_log($conn, 'ADD_TO_CART', 'cart_items', null, [
                            'user_id' => $userId,
                            'product_id' => $productId,
                            'variant_id' => $variantId,
                            'quantity' => $qty,
                            'size' => $selectedSize,
                            'color' => $selectedColor,
                        ]);
                    } else {
                        $msg = 'Failed to add to cart: ' . $conn->error;
                    }
                } catch (mysqli_sql_exception $e) {
                    log_error($conn, 'CART_INSERT_FAILED', $e->getMessage(), __FILE__, __LINE__, $userId, 'error');
                    $msg = 'Unable to add item to cart right now. Please log in again and try once more.';
                }
            } elseif ($action === 'buy_now') {
                if ($branchId <= 0) {
                    $msg = 'Please select a branch first.';
                } elseif (!$paymentMethod) {
                    $msg = 'Please select a payment method.';
                } else {
                    try {
                        $orderId = shop_buy_now($conn, $userId, $branchId, $productId, $variantId, $qty, $paymentMethod, $unitPrice ?: ($validVariant['price'] ?? 0.0));
                        $orderNoStmt = $conn->prepare('SELECT order_no FROM orders WHERE id=? AND client_user_id=? LIMIT 1');
                        $orderNoStmt->bind_param('ii', $orderId, $userId);
                        $orderNoStmt->execute();
                        $orderNo = (string)($orderNoStmt->get_result()->fetch_assoc()['order_no'] ?? '');

                        write_audit_log($conn, 'CUSTOMER_BUY_NOW_ORDER', 'orders', $orderId, [
                            'order_no' => $orderNo,
                            'branch_id' => $branchId,
                            'product_id' => $productId,
                            'quantity' => $qty,
                            'color' => $selectedColor,
                            'total_amount' => (float)$product['price'] * $qty,
                            'payment_method' => $paymentMethod,
                        ]);

                        if ($paymentMethod === 'gcash') {
                            header('Location: ../client/payment_confirmation.php?order_id=' . $orderId);
                            exit;
                        }

                        $msg = 'Order placed successfully: ' . $orderNo;
                    } catch (mysqli_sql_exception $e) {
                        log_error($conn, 'BUY_NOW_ORDER_FAILED', $e->getMessage(), __FILE__, __LINE__, $userId, 'error');
                        $msg = 'Unable to place order right now. Please log in again and try once more.';
                    }
                }
            }
        }
    }

    $page = max(1, (int)($_GET['page'] ?? 1));
    $catalogResult = shop_get_catalog_items($conn, $page, 12);

    return [
        'msg' => $msg,
        'branches' => shop_get_branches($conn),
        'catalogItems' => $catalogResult['items'],
        'catalogPagination' => [
            'total' => $catalogResult['total'],
            'page' => $catalogResult['page'],
            'perPage' => $catalogResult['perPage'],
            'totalPages' => $catalogResult['totalPages'],
        ],
    ];
}