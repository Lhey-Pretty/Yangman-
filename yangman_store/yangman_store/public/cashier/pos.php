<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/layout.php';
require_login();
require_role(['super_admin', 'cashier']);

$user = current_user();
$fixedBranchId = (int)($user['branch_id'] ?? 0);
// Validate branch access: super_admin can access any branch via URL, cashier can only access their own
$requestedBranchId = (int)($_GET['branch_id'] ?? $_POST['branch_id'] ?? $fixedBranchId);
require_branch($requestedBranchId);
$currentBranchId = $fixedBranchId;

if (!isset($_SESSION['pos_cart']) || !is_array($_SESSION['pos_cart'])) {
    $_SESSION['pos_cart'] = [];
}
$cart = &$_SESSION['pos_cart'];

$msg = '';
$msgType = 'success';
$paidAmountError = '';
$paidAmountValue = '';
$selectedCategoryId = (int)($_GET['category_id'] ?? 0);
$search = trim($_GET['q'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    // Clear the variant modal session flag after it's been used
    unset($_SESSION['openVariantModal']);

    if ($currentBranchId <= 0) {
        $msg = 'Cashier account has no assigned branch. Please contact an admin.';
        $msgType = 'error';
    } else {
        if ($action === 'create_order') {
            $client = (int)$_POST['client_user_id'];
            $orderType = $_POST['order_type'] ?? 'regular';
            $orderNo = 'ORD-' . date('YmdHis') . '-' . random_int(100, 999);
            $subtotal = 0;
            $totalAmount = 0;
            $payMethod = 'cash';
            $payStatus = 'unpaid';

            $stmt = $conn->prepare('INSERT INTO orders (order_no, client_user_id, branch_id, sales_source, order_type, status, subtotal, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $salesSource = 'pos';
            $status = 'pending';
            $stmt->bind_param('siisssdss', $orderNo, $client, $currentBranchId, $salesSource, $orderType, $status, $subtotal, $totalAmount, $payMethod, $payStatus);
            if ($stmt->execute()) {
                $orderId = $stmt->insert_id;
                $stmt->close();
                $msg = 'Order created: ' . $orderNo . '. You can now add items to this order.';
                $msgType = 'success';
                write_audit_log($conn, 'CREATE_ORDER', 'orders', $orderId, [
                    'order_no' => $orderNo,
                    'branch_id' => $currentBranchId,
                    'sales_source' => 'pos',
                    'order_type' => $orderType,
                ]);
            } else {
                $msg = 'Error: ' . $conn->error;
                $msgType = 'error';
            }
          } elseif ($action === 'add_items_to_order') {
            $orderId = (int)($_POST['order_id'] ?? 0);
            $productId = (int)($_POST['product_id'] ?? 0);
            $sizesJson = $_POST['sizes[]'] ?? '[]';
            $qtyJson = $_POST['quantities[]'] ?? '[]';
            $variantJson = $_POST['variant_ids[]'] ?? '[]';

            $sizes = json_decode($sizesJson, true) ?: [];
            $quantities = json_decode($qtyJson, true) ?: [];
            $variantIds = json_decode($variantJson, true) ?: [];

            if ($orderId <= 0 || $productId <= 0 || empty($quantities) || count($quantities) !== count($variantIds)) {
              $msg = 'Invalid add-items payload.';
              $msgType = 'error';
            } else {
              // Validate order exists and belongs to this branch
              $oStmt = $conn->prepare('SELECT id, order_no, branch_id, status FROM orders WHERE id=? LIMIT 1');
              $oStmt->bind_param('i', $orderId);
              $oStmt->execute();
              $oRow = $oStmt->get_result()->fetch_assoc();
              $oStmt->close();

              if (!$oRow) {
                $msg = 'Order not found.';
                $msgType = 'error';
              } elseif ((int)$oRow['branch_id'] !== (int)$currentBranchId) {
                $msg = 'Order does not belong to this branch.';
                $msgType = 'error';
              } else {
                $added = 0;
                $notDeducted = [];
                $totalAdded = 0.0;
                try {
                  $conn->begin_transaction();
                  $prodStmt = $conn->prepare('SELECT COALESCE(base_price, price, 0) AS base_price FROM products WHERE id=? LIMIT 1');
                  $prodStmt->bind_param('i', $productId);
                  $prodStmt->execute();
                  $prodRow = $prodStmt->get_result()->fetch_assoc();
                  $prodStmt->close();
                  $basePrice = (float)($prodRow['base_price'] ?? 0);

                  $insertItem = $conn->prepare('INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)');

                  foreach ($quantities as $idx => $q) {
                    $qty = max(1, (int)$q);
                    $variantId = (int)($variantIds[$idx] ?? 0) ?: null;
                    $extra = 0.0;
                    if ($variantId) {
                      $vStmt = $conn->prepare('SELECT extra_price FROM product_variants WHERE id=? LIMIT 1');
                      $vStmt->bind_param('i', $variantId);
                      $vStmt->execute();
                      $vRow = $vStmt->get_result()->fetch_assoc();
                      $extra = (float)($vRow['extra_price'] ?? 0);
                      $vStmt->close();
                    }

                    $unitPrice = round($basePrice + $extra, 2);
                    $lineTotal = round($unitPrice * $qty, 2);

                    $selSize = null;
                    $insertItem->bind_param('iiisidd', $orderId, $productId, $variantId, $selSize, $qty, $unitPrice, $lineTotal);
                    $insertItem->execute();
                    $added++;
                    $totalAdded += $lineTotal;

                    // Try to deduct inventory; if fail, record but continue (inventory-free fallback)
                    $deducted = deduct_inventory_safely($conn, $currentBranchId, $productId, $qty);
                    if ($deducted) {
                      write_stock_movement($conn, $currentBranchId, $productId, 'sale', $qty, 'order', $orderId, 'Added to order via POS', $user['id'] ?? null);
                    } else {
                      $notDeducted[] = 'Product ID ' . $productId . ' x' . $qty;
                    }
                  }

                  // Update order totals
                  $update = $conn->prepare('UPDATE orders SET subtotal = subtotal + ?, total_amount = total_amount + ? WHERE id = ?');
                  $update->bind_param('ddi', $totalAdded, $totalAdded, $orderId);
                  $update->execute();
                  $update->close();

                  $conn->commit();
                  $msg = "Added {$added} item(s) to order " . htmlspecialchars($oRow['order_no'], ENT_QUOTES) . '.';
                  if (!empty($notDeducted)) {
                    $msg .= ' (Some items not deducted from inventory)';
                    $msgType = 'warning';
                  } else {
                    $msgType = 'success';
                  }
                  write_audit_log($conn, 'ADD_ITEMS_TO_ORDER', 'order_items', null, ['order_id' => $orderId, 'added' => $added, 'total_amount' => $totalAdded]);
                } catch (Throwable $ex) {
                  $conn->rollback();
                  $msg = 'Failed to add items: ' . $ex->getMessage();
                  $msgType = 'error';
                }
              }
            }
        } elseif ($action === 'add_to_cart') {
          // Add the product directly to the cart. Sizes can be added later from the cart.
          $productId = (int)($_POST['product_id'] ?? 0);
          $quantity = max(1, (int)($_POST['quantity'] ?? 1));

          $stmt = $conn->prepare(
            'SELECT p.id,
                COALESCE(NULLIF(p.name,""), p.product_name) product_name,
                COALESCE(NULLIF(p.base_price, 0), NULLIF(p.price, 0), 0) AS price
             FROM products p
             WHERE p.id = ? AND p.is_active = 1 AND p.deleted_at IS NULL LIMIT 1'
          );
          $stmt->bind_param('i', $productId);
          $stmt->execute();
          $product = $stmt->get_result()->fetch_assoc();
          $stmt->close();

          if (!$product) {
            $msg = 'Invalid product.';
            $msgType = 'error';
          } else {
            $basePrice = (float)$product['price'];
            $productName = (string)$product['product_name'];
            $existingIdx = -1;

            foreach ($cart as $idx => $item) {
              if ((int)($item['product_id'] ?? 0) === $productId && empty($item['variant_id'])) {
                $existingIdx = $idx;
                break;
              }
            }

            if ($existingIdx >= 0) {
              $cart[$existingIdx]['qty'] = (int)$cart[$existingIdx]['qty'] + $quantity;
            } else {
              $cart[] = [
                'product_id' => $productId,
                'cartKey' => 'cart_' . uniqid(),
                'name' => $productName,
                'unit_price' => $basePrice,
                'qty' => $quantity,
                'variant_id' => null,
                'size' => '',
                'color' => '',
                'max_qty' => 9999,
              ];
            }

            $msg = 'Added to cart. You can add sizes from the cart panel.';
            $msgType = 'success';
          }
        } elseif ($action === 'add_custom_sizes_to_cart') {
          // Add multiple custom sizes to cart from table
          $productId = (int)($_POST['product_id'] ?? 0);
          $sizesRaw = $_POST['sizes'] ?? '[]';
          $quantitiesRaw = $_POST['quantities'] ?? '[]';

          // Decode JSON if they're strings
          if (is_string($sizesRaw)) {
            $sizes = json_decode($sizesRaw, true) ?? [];
          } else {
            $sizes = is_array($sizesRaw) ? $sizesRaw : [];
          }

          if (is_string($quantitiesRaw)) {
            $quantities = json_decode($quantitiesRaw, true) ?? [];
          } else {
            $quantities = is_array($quantitiesRaw) ? $quantitiesRaw : [];
          }

          if ($productId <= 0 || empty($sizes) || count($sizes) !== count($quantities)) {
            $msg = 'Invalid request.';
            $msgType = 'error';
          } else {
            $stmt = $conn->prepare(
              'SELECT p.id,
                  COALESCE(NULLIF(p.name,""), p.product_name) product_name,
                  COALESCE(NULLIF(p.base_price, 0), NULLIF(p.price, 0), 0) AS price
               FROM products p
               WHERE p.id = ? AND p.is_active = 1 AND p.deleted_at IS NULL LIMIT 1'
            );
            $stmt->bind_param('i', $productId);
            $stmt->execute();
            $product = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$product) {
              $msg = 'Invalid product.';
              $msgType = 'error';
            } else {
              $basePrice = (float)$product['price'];
              $productName = (string)$product['product_name'];
              $addedCount = 0;
              
              // Add each size with its quantity to cart
              foreach ($sizes as $idx => $size) {
                $size = trim((string)$size);
                if (empty($size)) continue;
                
                $qty = max(1, (int)($quantities[$idx] ?? 1));
                
                $cart[] = [
                  'product_id' => $productId,
                  'cartKey' => 'cart_' . uniqid(),
                  'name' => $productName,
                  'unit_price' => $basePrice,
                  'qty' => $qty,
                  'variant_id' => null,
                  'size' => $size,
                  'color' => '',
                  'max_qty' => 9999,
                ];
                
                $addedCount++;
              }

              if ($addedCount > 0) {
                $msg = "Added {$addedCount} size(s) to cart.";
                $msgType = 'success';
              } else {
                $msg = 'No valid sizes to add.';
                $msgType = 'error';
              }
            }
          }
        } elseif ($action === 'add_variants_to_cart') {

          // Add multiple variants with their quantities at once
          $productId = (int)($_POST['product_id'] ?? 0);
          $variantIdsRaw = $_POST['variant_ids'] ?? '[]';
          $quantitiesRaw = $_POST['quantities'] ?? '[]';

          // Decode JSON if they're strings
          if (is_string($variantIdsRaw)) {
            $variantIds = json_decode($variantIdsRaw, true) ?? [];
          } else {
            $variantIds = is_array($variantIdsRaw) ? $variantIdsRaw : [];
          }

          if (is_string($quantitiesRaw)) {
            $quantities = json_decode($quantitiesRaw, true) ?? [];
          } else {
            $quantities = is_array($quantitiesRaw) ? $quantitiesRaw : [];
          }

          if ($productId <= 0 || !is_array($variantIds) || !is_array($quantities)) {
            $msg = 'Invalid variants request.';
            $msgType = 'error';
          } else {
            // Fetch product base price
            $pStmt = $conn->prepare('SELECT COALESCE(NULLIF(p.name,""), p.product_name) product_name, COALESCE(NULLIF(p.base_price, 0), NULLIF(p.price, 0), 0) AS price FROM products p WHERE p.id = ? AND p.is_active = 1 AND p.deleted_at IS NULL LIMIT 1');
            $pStmt->bind_param('i', $productId);
            $pStmt->execute();
            $product = $pStmt->get_result()->fetch_assoc();
            $pStmt->close();

            if (!$product) {
              $msg = 'Product not found.';
              $msgType = 'error';
            } else {
              $addedCount = 0;
              $basePrice = (float)$product['price'];
              $productName = (string)$product['product_name'];

              // Add each numeric variant id as separate cart entry (no freeform sizes allowed)
              foreach ($variantIds as $idx => $varIdRaw) {
                $qty = max(1, (int)($quantities[$idx] ?? 1));
                if ($qty <= 0) continue;

                $variantId = (int)$varIdRaw;
                if ($variantId <= 0) continue; // skip invalid ids

                $cartKey = 'cart_' . uniqid();
                $size = '';
                $color = '';
                $unitPrice = $basePrice;

                // Fetch variant details for this variant id
                $vStmt = $conn->prepare('SELECT size, color, extra_price FROM product_variants WHERE id=? LIMIT 1');
                $vStmt->bind_param('i', $variantId);
                $vStmt->execute();
                $vRow = $vStmt->get_result()->fetch_assoc();
                $vStmt->close();

                if ($vRow) {
                  $size = (string)($vRow['size'] ?? '');
                  $color = (string)($vRow['color'] ?? '');
                  $extra = (float)($vRow['extra_price'] ?? 0);
                  $unitPrice = $basePrice + $extra;
                }

                // Add to cart (variant_id always numeric)
                $cart[] = [
                  'product_id' => $productId,
                  'cartKey' => $cartKey,
                  'name' => $productName,
                  'unit_price' => $unitPrice,
                  'qty' => $qty,
                  'variant_id' => $variantId,
                  'size' => $size,
                  'color' => $color,
                  'max_qty' => 9999,
                ];
                $addedCount++;
              }

              if ($addedCount > 0) {
                $msg = "Added {$addedCount} variant(s) to cart.";
                $msgType = 'success';
              } else {
                $msg = 'No quantities selected.';
                $msgType = 'error';
              }
            }
          }
        }

        if ($action === 'update_cart_item') {
          $cartKey = trim($_POST['cart_key'] ?? '');
          $qty = (int)($_POST['quantity'] ?? 1);

          // Find cart entry by cartKey
          $foundIdx = -1;
          foreach ($cart as $i => $item) {
            if (($item['cartKey'] ?? '') === $cartKey) {
              $foundIdx = $i;
              break;
            }
          }

          if ($foundIdx >= 0) {
            if ($qty <= 0) {
              unset($cart[$foundIdx]);
              $cart = array_values($cart); // re-index
              $msg = 'Item removed from cart.';
            } else {
              $cart[$foundIdx]['qty'] = max(1, $qty);
              $msg = 'Cart updated.';
            }
          }
        }

        if ($action === 'remove_cart_item') {
            $cartKey = trim($_POST['cart_key'] ?? '');
            // Find and remove by cartKey
            $foundIdx = -1;
            foreach ($cart as $i => $item) {
              if (($item['cartKey'] ?? '') === $cartKey) {
                $foundIdx = $i;
                break;
              }
            }
            if ($foundIdx >= 0) {
                unset($cart[$foundIdx]);
                $cart = array_values($cart); // re-index
                $msg = 'Item removed.';
            }
        }

        if ($action === 'clear_cart') {
            $cart = [];
            $msg = 'Cart cleared.';
        }

        if ($action === 'checkout') {
            $submitAction  = $_POST['submit_action'] ?? 'complete';
            $customerName  = trim($_POST['customer_name'] ?? '');
            $paymentMethod = $_POST['payment_method'] ?? 'cash';
          $allowedPaymentMethods = ['cash', 'gcash'];
          if (!in_array($paymentMethod, $allowedPaymentMethods, true)) {
            $paymentMethod = 'cash';
          }
            $paidAmount    = (float)($_POST['paid_amount'] ?? 0);
            $paidAmountValue = (string)($_POST['paid_amount'] ?? '');
            $discountPct   = min(100, max(0, (float)($_POST['discount_pct'] ?? 0)));

            if (empty($cart)) {
                $msg = 'Cart is empty. Add items before checking out.';
                $msgType = 'error';
            } elseif ($customerName === '') {
                $msg = 'Please enter a customer name.';
                $msgType = 'error';
            } else {
                $subtotal = 0;
                foreach ($cart as $item) {
                  $subtotal += ((float)$item['unit_price'] * (int)$item['qty']);
                }

                $discount = round($subtotal * ($discountPct / 100), 2);
                $total = max(0, $subtotal - $discount);

                if (false) {
                    // We now allow partial payments, so we bypass this check.
                } else {
                    $orderNo        = 'POS-' . date('YmdHis') . '-' . random_int(100, 999);
                    $source         = 'pos';
                    $type           = 'regular';
                    $status         = $submitAction === 'hold' ? 'pending' : 'completed';
                    
                    $balance = max(0, $total - $paidAmount);
                    if ($submitAction === 'hold') {
                        $paymentStatus = 'unpaid';
                        $paymentForInsert = null;
                        $amountPaidInsert = 0;
                        $balanceInsert = $total;
                    } else {
                        if ($paidAmount >= $total) {
                            $paymentStatus = 'paid';
                        } elseif ($paidAmount > 0) {
                            $paymentStatus = 'partial';
                        } else {
                            $paymentStatus = 'unpaid';
                        }
                        $paymentForInsert = $paymentMethod;
                        $amountPaidInsert = $paidAmount;
                        $balanceInsert = $balance;
                    }

                    try {
                        $conn->begin_transaction();

                        $insertOrder = $conn->prepare(
                        'INSERT INTO orders (order_no, client_user_id, customer_name, branch_id, processed_by, sales_source, order_type, status, subtotal, discount, total_amount, amount_paid, balance, payment_method, payment_status)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                        );
                        $clientId = null;
                        $processedBy = (int)($user['id'] ?? 0);
                        $insertOrder->bind_param('sssiisssdddddss', $orderNo, $clientId, $customerName, $currentBranchId, $processedBy, $source, $type, $status, $subtotal, $discount, $total, $amountPaidInsert, $balanceInsert, $paymentForInsert, $paymentStatus);
                        $insertOrder->execute();
                        $orderId = (int)$conn->insert_id;

                        $insertItem  = $conn->prepare(
                            'INSERT INTO order_items (order_id, product_id, variant_id, selected_size, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)'
                        );
                        $variantCheckStmt = $conn->prepare('SELECT id FROM product_variants WHERE id=? LIMIT 1');

                        foreach ($cart as $item) {
                            $pid       = (int)$item['product_id'];
                            $qty       = (int)$item['qty'];
                            $unitPrice = (float)$item['unit_price'];
                            $lineTotal = $unitPrice * $qty;

                          $variantId = null;
                          $candidateVariantId = isset($item['variant_id']) ? (int)$item['variant_id'] : 0;
                          if ($candidateVariantId > 0) {
                            $variantCheckStmt->bind_param('i', $candidateVariantId);
                            $variantCheckStmt->execute();
                            $variantExists = $variantCheckStmt->get_result()->fetch_assoc();
                            if ($variantExists) {
                              $variantId = $candidateVariantId;
                            }
                          }
                            $selSize = isset($item['size']) ? $item['size'] : null;

                            $insertItem->bind_param('iiisidd', $orderId, $pid, $variantId, $selSize, $qty, $unitPrice, $lineTotal);
                            $insertItem->execute();

                            // Inventory is managed later; do not deduct here for inventory-free workflow.
                        }

                          $variantCheckStmt->close();

                        $conn->commit();

                        $change = max(0, $paidAmount - $total);
                        if ($submitAction === 'hold') {
                            $msg = 'Transaction held: ' . $orderNo;
                        } else {
                            $msg = 'Sale complete! Order: ' . $orderNo . ' | Change: P' . number_format($change, 2);
                        }

                        write_audit_log($conn, $submitAction === 'hold' ? 'POS_HOLD_CREATE' : 'POS_SALE_CREATE', 'orders', $orderId, [
                            'order_no'       => $orderNo,
                            'customer_name'  => $customerName,
                            'branch_id'      => $currentBranchId,
                            'subtotal'       => $subtotal,
                            'discount_pct'   => $discountPct,
                            'discount_amt'   => $discount,
                            'total_amount'   => $total,
                            'amount_paid'    => $amountPaidInsert,
                            'balance'        => $balanceInsert,
                            'paid_amount'    => $paidAmount,
                            'change'         => $change,
                            'payment_method' => $paymentForInsert,
                        ]);

                        $cart = [];
                    } catch (Throwable $ex) {
                        $conn->rollback();
                        $msg     = 'Checkout failed: ' . $ex->getMessage();
                        $msgType = 'error';
                    }
                }
            }
        }
    }
}

$categories = $conn->query('SELECT id, category_name FROM categories ORDER BY category_name');

$productWhere = ['p.is_active = 1'];
$productParams = [];
$productTypes  = '';
if (column_exists($conn, 'products', 'deleted_at')) {
    $productWhere[] = 'p.deleted_at IS NULL';
}
if ($selectedCategoryId > 0) {
    $productWhere[] = 'p.category_id = ?';
    $productParams[] = $selectedCategoryId;
    $productTypes .= 'i';
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $productWhere[] = '(COALESCE(NULLIF(p.name,""), p.product_name) LIKE ? OR c.category_name LIKE ?)';
    $productParams[] = $like;
    $productParams[] = $like;
    $productTypes .= 'ss';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 6;

$countStmt = $conn->prepare(
  'SELECT COUNT(DISTINCT p.id) c FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN inventory i ON i.product_id = p.id AND i.branch_id = ? WHERE ' . implode(' AND ', $productWhere)
);
$countParams = array_merge([(int)$currentBranchId], $productParams);
$countTypes  = 'i' . $productTypes;
$countStmt->bind_param($countTypes, ...$countParams);
$countStmt->execute();
$totalProducts = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$countStmt->close();
$totalPages = max(1, (int)ceil($totalProducts / $perPage));
if ($page > $totalPages) { $page = $totalPages; }
$offset = ($page - 1) * $perPage;

$productsStmt = $conn->prepare(
    'SELECT p.id,
            COALESCE(NULLIF(p.name,""), p.product_name) product_name,
            COALESCE(NULLIF(p.base_price, 0), NULLIF(p.price, 0), 0) AS price,
            p.image_url,
            COALESCE(c.category_name, "Uncategorized") category_name,
            COALESCE(i.qty_on_hand,0) qty_on_hand
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN inventory i ON i.product_id = p.id AND i.branch_id = ?
     WHERE ' . implode(' AND ', $productWhere) . '
     ORDER BY product_name ASC
     LIMIT ? OFFSET ?'
);
$productsParams = array_merge([(int)$currentBranchId], $productParams, [$perPage, $offset]);
$productsTypes  = 'i' . $productTypes . 'ii';
$productsStmt->bind_param($productsTypes, ...$productsParams);
$productsStmt->execute();
$products = $productsStmt->get_result();

$cartRows     = [];
$cartCount    = 0;
$cartSubtotal = 0.0;
foreach ($cart as $item) {
    $line = (float)$item['unit_price'] * (int)$item['qty'];
    $cartRows[] = [
        'product_id' => (int)$item['product_id'],
        'cartKey'    => (string)($item['cartKey'] ?? ''),
        'name'       => (string)$item['name'],
        'qty'        => (int)$item['qty'],
        'unit_price' => (float)$item['unit_price'],
        'line_total' => $line,
        'max_qty'    => (int)($item['max_qty'] ?? 9999),
        'variant_id' => $item['variant_id'],
        'size'       => (string)($item['size'] ?? ''),
        'color'      => (string)($item['color'] ?? ''),
    ];
    $cartCount    += (int)$item['qty'];
    $cartSubtotal += $line;
}

$branchName = 'Unassigned';
if ($currentBranchId > 0) {
    $bRow = $conn->query('SELECT name FROM branches WHERE id=' . $currentBranchId . ' AND deleted_at IS NULL LIMIT 1')->fetch_assoc();
    if ($bRow) $branchName = $bRow['name'];
}

// Open orders for this branch (to attach items to)
$openOrders = $conn->query('SELECT id, order_no FROM orders WHERE branch_id = ' . (int)$currentBranchId . ' AND status IN ("pending","approved","processing") ORDER BY created_at DESC LIMIT 50');

$cartVariantQtys = [];
foreach ($cartRows as $r) {
  $pid = (int)$r['product_id'];
  $vid = (int)($r['variant_id'] ?? 0);
  if ($vid <= 0) {
    continue;
  }
  if (!isset($cartVariantQtys[$pid])) {
    $cartVariantQtys[$pid] = [];
  }
  if (!isset($cartVariantQtys[$pid][$vid])) {
    $cartVariantQtys[$pid][$vid] = 0;
  }
  $cartVariantQtys[$pid][$vid] += (int)$r['qty'];
}

// Fetch registered clients for autocomplete
$clientsList = [];
$cRes = $conn->query("SELECT id, full_name, email FROM users WHERE role='client' AND deleted_at IS NULL ORDER BY full_name");
if ($cRes) { while ($c = $cRes->fetch_assoc()) { $clientsList[] = $c; } }

render_header('POS Terminal');
?>

<script>
  // Expose variant modal trigger data from PHP session to JS
  window.openVariantModalData = <?= json_encode($_SESSION['openVariantModal'] ?? null, JSON_PRETTY_PRINT) ?>;
  // Expose current cart variant quantities for prefilling modal inputs
  window.cartVariantQtys = <?= json_encode($cartVariantQtys, JSON_PRETTY_PRINT) ?>;
</script>

<?php if ($msg): ?>
<div data-alert class="fixed top-4 right-4 z-50 max-w-sm rounded-xl border px-4 py-3 text-sm shadow-lg <?= $msgType === 'error' ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' ?>">
  <div class="flex items-start gap-2">
    <?php if ($msgType === 'error'): ?>
      <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?php else: ?>
      <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
    <?php endif; ?>
    <span><?= htmlspecialchars($msg, ENT_QUOTES) ?></span>
  </div>
</div>
<?php endif; ?>

<div class="mx-auto max-w-[1600px]">
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-slate-900">POS Terminal</h1>
      <p class="text-xs text-slate-600">Branch: <span class="font-bold text-slate-900"><?= htmlspecialchars($branchName, ENT_QUOTES) ?></span></p>
    </div>
  </div>

  <style>
    @media (min-width: 768px) {
      .pos-layout-grid { grid-template-columns: 1fr 340px; }
      .pos-cart-sidebar { position: sticky; top: 5rem; height: fit-content; }
    }
    @media (min-width: 1024px) {
      .pos-layout-grid { grid-template-columns: 1fr 360px; }
    }
  </style>
  <div class="grid gap-4 pos-layout-grid">

    <!-- LEFT: Product Browser -->
    <section class="space-y-4">
      <!-- Search + Filter bar -->
      <div class="ui-panel p-4">
        <form method="get" class="flex gap-2">
          <div class="relative flex-1">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-900" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                 <input class="w-full rounded-lg border border-slate-300 bg-slate-50 py-2 pl-9 pr-3 text-sm placeholder-slate-400 focus:border-orange-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-orange-100"
                   type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES) ?>" placeholder="Search products...">
          </div>
          <?php if ($selectedCategoryId > 0): ?>
            <input type="hidden" name="category_id" value="<?= (int)$selectedCategoryId ?>">
          <?php endif; ?>
          <button class="soft-button" type="submit">🔎 Search</button>
          <?php if ($search !== '' || $selectedCategoryId > 0): ?>
            <a href="pos.php" class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 hover:bg-slate-50 transition">Reset</a>
          <?php endif; ?>
        </form>

        <div class="mt-3 flex flex-wrap gap-1.5">
          <a href="pos.php<?= $search !== '' ? '?q='.urlencode($search) : '' ?>"
             class="rounded-full px-3 py-1 text-xs font-semibold transition <?= $selectedCategoryId === 0 ? 'bg-orange-500 text-white shadow-sm' : 'bg-slate-100 text-slate-900 hover:bg-slate-200' ?>">All</a>
          <?php while ($cat = $categories->fetch_assoc()): ?>
            <?php
              $catLink = 'pos.php?category_id=' . (int)$cat['id'];
              if ($search !== '') $catLink .= '&q=' . urlencode($search);
            ?>
            <a href="<?= htmlspecialchars($catLink, ENT_QUOTES) ?>"
               class="rounded-full px-3 py-1 text-xs font-semibold transition <?= $selectedCategoryId === (int)$cat['id'] ? 'bg-orange-500 text-white shadow-sm' : 'bg-slate-100 text-slate-900 hover:bg-slate-200' ?>">
              <?= htmlspecialchars($cat['category_name'], ENT_QUOTES) ?>
            </a>
          <?php endwhile; ?>
        </div>
      </div>

      <!-- Product grid -->
      <div class="chart-shell">
        <div class="mb-3 flex items-center justify-between">
          <p class="text-sm font-bold text-slate-800">Available Products</p>
          <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-900"><?= (int)$products->num_rows ?> items</span>
        </div>

        <?php if ($products->num_rows === 0): ?>
          <div class="rounded-xl border border-dashed border-slate-200 py-12 text-center">
            <svg class="mx-auto h-10 w-10 text-slate-200" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            <p class="mt-2 text-sm text-slate-900">No products found.</p>
          </div>
        <?php else: ?>
          <?php
            // Collect products into array so we can fetch variants in a single query
            $productsArr = [];
            while ($row = $products->fetch_assoc()) {
              $productsArr[] = $row;
            }

            // Fetch variants for displayed products
            $variantsMap = [];
            if (!empty($productsArr)) {
              $ids = array_map(function($r){ return (int)$r['id']; }, $productsArr);
              $idList = implode(',', $ids);
              if ($idList !== '') {
                $vQuery = $conn->query('SELECT id, product_id, size, color FROM product_variants WHERE product_id IN (' . $idList . ') ORDER BY product_id, size');
                while ($vr = $vQuery->fetch_assoc()) {
                  $pid = (int)$vr['product_id'];
                  if (!isset($variantsMap[$pid])) $variantsMap[$pid] = [];
                  $variantsMap[$pid][] = $vr;
                }
              }
            }
          ?>

          <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <?php foreach ($productsArr as $p):
              // Build image URL from database path
              $imgUrl = trim((string)($p['image_url'] ?? ''));
              if (empty($imgUrl)) {
                $imgUrl = 'https://placehold.co/400x300/f1f5f9/94a3b8?text=No+Image';
              } else {
                if (!preg_match('#^https?://#i', $imgUrl)) {
                  $imgUrl = preg_replace('#^\./+#', '', $imgUrl);
                  $imgUrl = preg_replace('#^\.\./+#', '', $imgUrl);
                  if (strpos($imgUrl, 'uploads/') === 0) {
                    $imgUrl = '../' . $imgUrl;
                  }
                }
              }
              $inStock = true;
              $lowStock = false;
              $productVariants = $variantsMap[(int)$p['id']] ?? [];
            ?>
              <article class="group relative overflow-hidden rounded-xl border border-slate-200 bg-white transition-shadow hover:shadow-md <?= !$inStock ? 'opacity-60' : '' ?>" data-product-description="<?= htmlspecialchars((string)($p['description'] ?? ''), ENT_QUOTES) ?>">
                <div class="relative aspect-[4/3] overflow-hidden bg-slate-100">
                  <img src="<?= htmlspecialchars($imgUrl, ENT_QUOTES) ?>"
                       alt="<?= htmlspecialchars($p['product_name'], ENT_QUOTES) ?>"
                       class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                       onerror="this.src='https://placehold.co/400x300/f1f5f9/94a3b8?text=No+Image'">
                  <?php if (!$inStock): ?>
                    <div class="absolute inset-0 flex items-center justify-center bg-white/70">
                      <span class="rounded-full bg-rose-500 px-2.5 py-1 text-[11px] font-bold text-white">OUT OF STOCK</span>
                    </div>
                  <?php elseif ($lowStock): ?>
                    <span class="absolute top-2 right-2 rounded-full bg-amber-500 px-2 py-0.5 text-[10px] font-bold text-white">LOW STOCK</span>
                  <?php endif; ?>
                </div>

                <div class="p-3">
                  <p class="line-clamp-1 text-sm font-bold text-slate-900"><?= htmlspecialchars($p['product_name'], ENT_QUOTES) ?></p>
                  <p class="mt-0.5 text-[11px] text-slate-900"><?= htmlspecialchars($p['category_name'], ENT_QUOTES) ?></p>

                  <div class="mt-3 flex items-end justify-between gap-2">
                    <p class="text-lg font-extrabold text-orange-600">&#8369;<?= number_format((float)$p['price'], 2) ?></p>

                    <?php if ($inStock): ?>
                            <button type="button"
                              class="open-bulk-modal flex items-center gap-1 rounded-lg bg-orange-500 px-3 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-orange-600 active:scale-95"
                              data-product-id="<?= (int)$p['id'] ?>"
                              data-product-name="<?= htmlspecialchars($p['product_name'], ENT_QUOTES) ?>"
                              data-product-description="<?= htmlspecialchars((string)($p['description'] ?? ''), ENT_QUOTES) ?>"
                              data-has-sizes="<?= !empty($productVariants) ? '1' : '0' ?>">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Add
                      </button>
                    <?php else: ?>
                      <span class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-900">Unavailable</span>
                    <?php endif; ?>
                  </div>

                  <p class="mt-1.5 text-[11px] text-emerald-600">Made-to-Order</p>
                  <?php
                    // Filter out blank/Standard variants for display
                    $displayVariants = array_filter($productVariants, function($v) {
                      $s = strtolower(trim((string)($v['size'] ?? '')));
                      return $s !== '' && $s !== 'standard' && $s !== 'std';
                    });
                  ?>
                  <?php if (!empty($displayVariants)): ?>
                  <div class="mt-2">
                    <span class="text-[11px] text-slate-900 font-semibold">Sizes:</span>
                    <div class="mt-1 flex flex-wrap gap-1">
                      <?php foreach ($displayVariants as $v):
                        $sizeLabel = trim((string)($v['size'] ?? ''));
                      ?>
                        <span class="inline-flex items-center rounded border border-slate-200 bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-900"><?= htmlspecialchars($sizeLabel, ENT_QUOTES) ?></span>
                      <?php endforeach; ?>
                    </div>
                  </div>
                  <?php endif; ?>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($totalPages > 1): ?>
        <div class="mt-4 flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900">
          <span><?= number_format($totalProducts) ?> items · page <?= $page ?> of <?= $totalPages ?></span>
          <div class="flex flex-wrap gap-1">
            <?php
              $pageBaseQuery = [];
              if ($search !== '') $pageBaseQuery['q'] = $search;
              if ($selectedCategoryId > 0) $pageBaseQuery['category_id'] = $selectedCategoryId;
              for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++):
            ?>
              <a href="?<?= http_build_query(array_merge($pageBaseQuery, ['page' => $p])) ?>"
                 class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold <?= $p === $page ? 'bg-orange-500 text-white' : 'border border-slate-300 text-slate-900 hover:bg-slate-100' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>
          </div>
        </div>
        <?php endif; ?>
    </section>

    <!-- RIGHT: Cart + Checkout -->
    <aside class="pos-cart-sidebar">
      <div class="chart-shell p-0 overflow-hidden">

        <!-- Cart header -->
        <div class="bg-gradient-to-r from-orange-500 to-orange-600 px-4 py-3">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-bold text-white">Cart</p>
              <p class="text-xs text-orange-100"><?= (int)$cartCount ?> item(s)</p>
            </div>
            <?php if (!empty($cartRows)): ?>
              <form method="post">
                <input type="hidden" name="action" value="clear_cart">
                <button type="submit" class="rounded-lg bg-white/20 px-2.5 py-1 text-xs font-semibold text-white hover:bg-white/30 transition">Clear All</button>
              </form>
            <?php endif; ?>
          </div>
        </div>

        <div id="quickAddPanel" class="hidden border-b border-slate-200 bg-white">
          <div class="bg-slate-900 px-4 py-2.5 flex items-center justify-between">
            <div>
              <p class="text-[10px] font-semibold uppercase tracking-widest text-slate-900">Adding to Cart</p>
              <p id="quickAddProductName" class="text-sm font-bold text-white leading-tight">Select a product</p>
            </div>
            <button id="quickAddCloseBtn" type="button" class="flex h-7 w-7 items-center justify-center rounded-lg bg-white/10 text-white hover:bg-white/20 text-sm leading-none">✕</button>
          </div>
          <form id="quickAddForm" method="post" class="p-3 space-y-3">
            <input type="hidden" name="action" value="add_custom_sizes_to_cart">
            <input type="hidden" name="product_id" id="quickAddProductId" value="">

            <div class="rounded-lg border border-slate-200 overflow-hidden">
              <table class="w-full text-xs">
                <thead class="bg-slate-50 border-b border-slate-200">
                  <tr class="text-slate-900 uppercase tracking-wider text-[10px]">
                    <th class="px-3 py-2 text-left font-semibold">Size</th>
                    <th class="px-3 py-2 text-center font-semibold">Qty</th>
                    <th class="px-3 py-2 text-center font-semibold w-10"></th>
                  </tr>
                </thead>
                <tbody id="quickAddRows" class="divide-y divide-slate-100"></tbody>
              </table>
            </div>

            <div class="flex gap-2">
              <button id="quickAddRowBtn" type="button" class="flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-900 hover:bg-slate-50 transition">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add Size
              </button>
              <button type="submit" class="flex-1 rounded-lg bg-orange-500 px-3 py-2 text-xs font-bold text-white shadow-sm hover:bg-orange-600 transition active:scale-95">
                ✓ Confirm Sizes
              </button>
            </div>
          </form>
        </div>

        <!-- Cart items list -->
        <div class="max-h-64 overflow-y-auto">
          <?php if (empty($cartRows)): ?>
            <div class="flex flex-col items-center justify-center py-10">
              <svg class="h-10 w-10 text-slate-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2 9m12-9l2 9m-9-4h2"/></svg>
              <p class="mt-2 text-xs text-slate-900">Cart is empty</p>
            </div>
          <?php else: ?>
            <!-- Group cart items by product_id -->
            <?php 
              $groupedByProduct = [];
              foreach ($cartRows as $row) {
                $pid = (int)$row['product_id'];
                if (!isset($groupedByProduct[$pid])) {
                  $groupedByProduct[$pid] = [
                    'product_id' => $pid,
                    'name' => $row['name'],
                    'variants' => [],
                    'total_qty' => 0,
                    'group_total' => 0.0,
                  ];
                }
                $groupedByProduct[$pid]['variants'][] = $row;
                $groupedByProduct[$pid]['total_qty'] += (int)$row['qty'];
                $groupedByProduct[$pid]['group_total'] += (float)$row['line_total'];
              }
            ?>
            <?php foreach ($groupedByProduct as $group): ?>
              <div class="border-b border-slate-100">
                <div class="px-4 py-2.5 relative">
                    <div class="flex items-start justify-between gap-2">
                      <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-800 truncate"><?= htmlspecialchars($group['name'], ENT_QUOTES) ?></p>
                        <p class="text-xs text-slate-900 mt-0.5">×<?= (int)$group['total_qty'] ?> pcs &nbsp;·&nbsp; <span class="font-semibold text-orange-600">&#8369;<?= number_format($group['group_total'], 2) ?></span></p>
                      </div>
                      <button type="button"
                              class="toggle-size-selector shrink-0 flex items-center gap-1 text-xs px-2.5 py-1 rounded-lg bg-orange-50 border border-orange-200 text-orange-700 font-semibold hover:bg-orange-100 transition"
                              data-product-id="<?= (int)$group['product_id'] ?>"
                              data-product-name="<?= htmlspecialchars($group['name'], ENT_QUOTES) ?>">
                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Add sizes
                      </button>
                    </div>

                    <!-- Size input table (hidden by default) -->
                    <div class="size-input-panel hidden absolute right-4 top-full z-50 mt-2 w-[340px] rounded-xl bg-white border border-slate-200 shadow-xl">
                      <div class="bg-slate-900 px-4 py-2.5 rounded-t-xl flex items-center justify-between">
                        <p class="text-xs font-bold text-white">Add More Sizes</p>
                        <button type="button" class="close-size-input flex h-6 w-6 items-center justify-center rounded bg-white/10 text-white hover:bg-white/20 text-xs">✕</button>
                      </div>
                      <div class="p-3">
                        <div class="rounded-lg border border-slate-200 overflow-hidden mb-3">
                          <table class="w-full text-xs">
                            <thead class="bg-slate-50 border-b border-slate-200">
                              <tr class="text-slate-900 uppercase tracking-wider text-[10px]">
                                <th class="px-3 py-2 text-left font-semibold">Size</th>
                                <th class="px-3 py-2 text-center font-semibold">Qty</th>
                                <th class="px-2 py-2 text-center font-semibold w-8"></th>
                              </tr>
                            </thead>
                            <tbody class="size-input-table-body divide-y divide-slate-100" data-product-id="<?= (int)$group['product_id'] ?>">
                            </tbody>
                          </table>
                        </div>
                        <div class="flex gap-2">
                          <button type="button" class="add-size-row flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-900 hover:bg-slate-50 transition" data-product-id="<?= (int)$group['product_id'] ?>">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            Add Row
                          </button>
                          <button type="button" class="add-custom-sizes flex-1 rounded-lg bg-orange-500 px-3 py-2 text-xs font-bold text-white hover:bg-orange-600 transition" data-product-id="<?= (int)$group['product_id'] ?>">
                            ✓ Confirm Sizes
                          </button>
                        </div>
                      </div>
                    </div>
                  
                  <!-- Variant breakdown (table format) -->
                  <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <table class="w-full text-xs">
                      <thead class="border-b border-slate-300">
                        <tr class="text-slate-900">
                          <th class="px-2 py-2 text-left font-semibold">Size</th>
                          <th class="px-2 py-2 text-center font-semibold">Quantity</th>
                          <th class="px-2 py-2 text-center font-semibold">Action</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php
                          // If any variant in group has a non-empty size label, hide generic (size-empty) rows
                          $hasSized = false;
                          foreach ($group['variants'] as $row) {
                            if (!empty(trim((string)($row['size'] ?? '')))) { $hasSized = true; break; }
                          }
                        ?>
                        <?php foreach ($group['variants'] as $row): ?>
                          <?php
                            $rowSizeLabel = trim((string)($row['size'] ?? ''));
                            $isStandard = strtolower($rowSizeLabel) === 'standard' || strtolower($rowSizeLabel) === 'std' || $rowSizeLabel === '';
                            if ($hasSized && $isStandard) continue;
                            $displaySize = $rowSizeLabel ?: '—';
                          ?>
                          <tr class="border-b border-slate-200 hover:bg-slate-100">
                            <td class="px-2 py-2 text-left">
                              <span class="inline-flex items-center rounded border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-900">
                                <?= htmlspecialchars($displaySize, ENT_QUOTES) ?>
                              </span>
                            </td>
                            <td class="px-2 py-2 text-center">
                              <form method="post" class="inline-flex items-center gap-1">
                                <input type="hidden" name="action" value="update_cart_item">
                                <input type="hidden" name="cart_key" value="<?= htmlspecialchars($row['cartKey'], ENT_QUOTES) ?>">
                                <button type="submit" name="quantity" value="<?= max(0, $row['qty']-1) ?>" class="flex h-6 w-6 items-center justify-center rounded border border-slate-300 text-xs font-bold text-slate-900 hover:bg-slate-200 transition">−</button>
                                <span class="w-6 text-center font-semibold"><?= (int)$row['qty'] ?></span>
                                <button type="submit" name="quantity" value="<?= $row['qty']+1 ?>" class="flex h-6 w-6 items-center justify-center rounded border border-slate-300 text-xs font-bold text-slate-900 hover:bg-slate-200 transition">+</button>
                              </form>
                            </td>
                            <td class="px-2 py-2 text-center">
                              <form method="post" class="inline">
                                <input type="hidden" name="action" value="remove_cart_item">
                                <input type="hidden" name="cart_key" value="<?= htmlspecialchars($row['cartKey'], ENT_QUOTES) ?>">
                                <button type="submit" class="text-xs font-bold text-rose-500 hover:text-rose-700 transition">Remove</button>
                              </form>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <!-- Checkout form -->
        <form method="post" id="checkoutForm" class="border-t border-slate-200 p-4 space-y-3">
          <input type="hidden" name="action" value="checkout">

          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-900">Customer <span class="text-rose-500">*</span></label>
            <input class="w-full rounded-lg border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm placeholder-slate-400 focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                   type="text" name="customer_name" id="customerNameInput"
                   placeholder="Search or type name..." list="clientSuggestions" required
                   autocomplete="off">
            <datalist id="clientSuggestions">
              <?php foreach ($clientsList as $cl): ?>
                <option value="<?= htmlspecialchars($cl['full_name'], ENT_QUOTES) ?>"><?= htmlspecialchars($cl['email'], ENT_QUOTES) ?></option>
              <?php endforeach; ?>
            </datalist>
            <?php if (!empty($clientsList)): ?>
              <p class="mt-1 text-[10px] text-slate-500">Type to search registered clients or enter a walk-in name.</p>
            <?php endif; ?>
          </div>

          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-900">Payment Method</label>
            <select class="w-full rounded-lg border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100" name="payment_method">
              <option value="cash" class="text-slate-900 bg-white">Cash</option>
              <option value="gcash" class="text-slate-900 bg-white">GCash</option>
            </select>
          </div>

          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-900">Discount (%)</label>
            <input id="discountInput"
                   class="w-full rounded-lg border border-slate-300 bg-white text-slate-900 px-3 py-2 text-sm focus:border-orange-400 focus:outline-none focus:ring-2 focus:ring-orange-100"
                   type="number" name="discount_pct" min="0" max="100" step="0.01" value="0">
          </div>

          <!-- Amount summary -->
          <div class="rounded-xl border border-orange-100 bg-orange-50 p-3 space-y-1.5">
            <div class="flex justify-between text-xs text-slate-900">
              <span>Subtotal</span>
              <span id="displaySubtotal">&#8369;<?= number_format($cartSubtotal, 2) ?></span>
            </div>
            <div id="discountRow" class="flex justify-between text-xs text-emerald-600 <?= $cartSubtotal == 0 ? 'hidden' : '' ?>">
              <span>Discount (<span id="discountPctLabel">0</span>%)</span>
              <span>- &#8369;<span id="displayDiscount">0.00</span></span>
            </div>
            <div class="border-t border-orange-200 pt-1.5 flex items-center justify-between">
              <span class="text-xs font-bold text-slate-900">Total Due</span>
              <span id="displayTotal" class="text-2xl font-extrabold text-orange-600"
                    data-subtotal="<?= number_format($cartSubtotal, 2, '.', '') ?>">
                &#8369;<?= number_format($cartSubtotal, 2) ?>
              </span>
            </div>
          </div>

          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-900">Cash Tendered</label>
            <input id="paidAmountInput"
                   class="w-full rounded-lg border px-3 py-2 text-sm text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-orange-100 <?= $paidAmountError !== '' ? 'border-rose-400 focus:border-rose-400 focus:ring-rose-100' : 'border-slate-300 focus:border-orange-400' ?>"
                   type="number" step="0.01" min="0" name="paid_amount" placeholder="0.00" value="<?= htmlspecialchars($paidAmountValue, ENT_QUOTES) ?>">
            <p id="paidAmountError" class="mt-1 text-xs font-semibold <?= $paidAmountError !== '' ? 'text-rose-600' : 'hidden text-rose-600' ?>" aria-live="polite">
              <?= htmlspecialchars($paidAmountError, ENT_QUOTES) ?>
            </p>
          </div>

          <div class="flex items-center justify-between rounded-lg bg-slate-50 border border-slate-200 px-3 py-2">
            <span class="text-xs text-slate-900">Change</span>
            <span id="cartChange" class="text-sm font-bold text-emerald-600">&#8369;0.00</span>
          </div>

          <div class="grid grid-cols-2 gap-2 pt-1">
                <button class="rounded-lg border-2 border-slate-300 bg-white px-3 py-2.5 text-sm font-bold text-slate-900 hover:border-slate-400 hover:bg-slate-50 transition"
                  type="submit" name="submit_action" value="hold">⏸ Hold</button>
                <button class="rounded-lg bg-orange-500 px-3 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-orange-600 transition active:scale-95"
                  type="submit" name="submit_action" value="complete">💳 Complete</button>
          </div>
        </form>
      </div>
    </aside>

  </div>
</div>

  <script>
  (function(){
    const presetSizes = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];

    const quickAddPanel = document.getElementById('quickAddPanel');
    const quickAddForm = document.getElementById('quickAddForm');
    const quickAddProductId = document.getElementById('quickAddProductId');
    const quickAddProductName = document.getElementById('quickAddProductName');
    const quickAddRows = document.getElementById('quickAddRows');
    const quickAddRowBtn = document.getElementById('quickAddRowBtn');
    const quickAddCloseBtn = document.getElementById('quickAddCloseBtn');

    function buildQuickAddRow(selectedSize = '', qty = 1) {
      const row = document.createElement('tr');
      row.className = 'quick-add-row bg-white';
      row.innerHTML = `
        <td class="px-3 py-2">
          <select class="quick-size-select w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-orange-200 focus:border-orange-400">
            ${presetSizes.map(size => `<option value="${size}" ${selectedSize === size ? 'selected' : ''}>${size}</option>`).join('')}
          </select>
        </td>
        <td class="px-3 py-2 text-center">
          <input type="number" min="1" value="${Math.max(1, parseInt(qty || 1, 10))}" class="quick-qty-input w-14 rounded-lg border border-slate-300 px-2 py-1.5 text-center text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-orange-200 focus:border-orange-400">
        </td>
        <td class="px-2 py-2 text-center w-10">
          <button type="button" class="quick-remove-row flex h-6 w-6 items-center justify-center rounded text-slate-900 hover:text-rose-500 hover:bg-rose-50 transition mx-auto" title="Remove row">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </td>
      `;
      return row;
    }

    function ensureQuickAddRow() {
      if (!quickAddRows) return;
      if (!quickAddRows.querySelector('.quick-add-row')) {
        quickAddRows.appendChild(buildQuickAddRow('', 1));
      }
    }

    function openQuickAddPanel(productId, productName) {
      if (!quickAddPanel || !quickAddForm || !quickAddProductId || !quickAddProductName || !quickAddRows) return;
      quickAddProductId.value = String(productId || '');
      quickAddProductName.textContent = productName || '';
      quickAddRows.innerHTML = '';
      quickAddRows.appendChild(buildQuickAddRow('', 1));
      quickAddPanel.classList.remove('hidden');
      const firstSizeSelect = quickAddRows.querySelector('.quick-size-select');
      if (firstSizeSelect) {
        firstSizeSelect.focus();
      }
    }

    // Product card +Add opens the inline quick-add panel on the right side for all products.
    document.addEventListener('click', function(e) {
      const openBtn = e.target.closest('.open-bulk-modal');
      if (!openBtn) return;

      e.preventDefault();
      const productId = openBtn.getAttribute('data-product-id');
      const productName = openBtn.getAttribute('data-product-name') || '';

      openQuickAddPanel(productId, productName);
    });

    if (quickAddRowBtn) {
      quickAddRowBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (!quickAddRows) return;
        quickAddRows.appendChild(buildQuickAddRow('', 1));
        const lastSizeSelect = quickAddRows.querySelector('.quick-add-row:last-child .quick-size-select');
        if (lastSizeSelect) {
          lastSizeSelect.focus();
        }
      });
    }

    if (quickAddCloseBtn) {
      quickAddCloseBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (quickAddPanel) {
          quickAddPanel.classList.add('hidden');
        }
      });
    }

    document.addEventListener('click', function(e) {
      const removeBtn = e.target.closest('.quick-remove-row');
      if (!removeBtn) return;
      e.preventDefault();
      const row = removeBtn.closest('.quick-add-row');
      if (row) {
        row.remove();
      }
      ensureQuickAddRow();
    });

    if (quickAddForm) {
      quickAddForm.addEventListener('submit', function(e) {
        const rows = quickAddRows ? Array.from(quickAddRows.querySelectorAll('.quick-add-row')) : [];
        const sizes = [];
        const quantities = [];

        rows.forEach(function(row) {
          const size = (row.querySelector('.quick-size-select')?.value || '').trim();
          const qty = Math.max(1, parseInt(row.querySelector('.quick-qty-input')?.value || '1', 10));
          if (size) {
            sizes.push(size);
            quantities.push(qty);
          }
        });

        if (sizes.length === 0) {
          e.preventDefault();
          alert('Please select at least one size.');
          const firstSizeSelect = quickAddRows ? quickAddRows.querySelector('.quick-size-select') : null;
          if (firstSizeSelect) {
            firstSizeSelect.focus();
          }
          return;
        }

        let sizesInput = quickAddForm.querySelector('input[name="sizes"]');
        let qtyInput = quickAddForm.querySelector('input[name="quantities"]');

        if (!sizesInput) {
          sizesInput = document.createElement('input');
          sizesInput.type = 'hidden';
          sizesInput.name = 'sizes';
          quickAddForm.appendChild(sizesInput);
        }

        if (!qtyInput) {
          qtyInput = document.createElement('input');
          qtyInput.type = 'hidden';
          qtyInput.name = 'quantities';
          quickAddForm.appendChild(qtyInput);
        }

        sizesInput.value = JSON.stringify(sizes);
        qtyInput.value = JSON.stringify(quantities);
      });
    }

    // Size input table handlers
    document.addEventListener('click', function(e) {
      const toggleBtn = e.target.closest('.toggle-size-selector');
      if (!toggleBtn) return;

      e.preventDefault();
      const panel = toggleBtn.closest('.px-4')?.querySelector('.size-input-panel');
      if (!panel) return;

      const isHidden = panel.classList.contains('hidden');
      if (isHidden) {
        document.querySelectorAll('.size-input-panel:not(.hidden)').forEach(p => p.classList.add('hidden'));
        panel.classList.remove('hidden');
        ensureInitialSizeRow(panel);
      } else {
        panel.classList.add('hidden');
      }
    });

    // Close panels when clicking outside
    document.addEventListener('click', function(e){
      if (e.target.closest('.size-input-panel') || e.target.closest('.toggle-size-selector')) return;
      document.querySelectorAll('.size-input-panel:not(.hidden)').forEach(p => p.classList.add('hidden'));
    });

    // Close button
    document.addEventListener('click', function(e) {
      const closeBtn = e.target.closest('.close-size-input');
      if (!closeBtn) return;

      e.preventDefault();
      const panel = closeBtn.closest('.size-input-panel');
      if (panel) panel.classList.add('hidden');
    });

    // Add row button inside cart-side size panel
    document.addEventListener('click', function(e) {
      const addRowBtn = e.target.closest('.add-size-row');
      if (!addRowBtn) return;

      e.preventDefault();
      const panel = addRowBtn.closest('.size-input-panel');
      if (!panel) return;
      const tableBody = ensureInitialSizeRow(panel);
      if (!tableBody) return;
      const newRow = createSizeInputRow();
      if (newRow) {
        tableBody.appendChild(newRow);
        const firstSelect = newRow.querySelector('.size-input');
        if (firstSelect) firstSelect.focus();
      }
    });

    // Remove row button inside cart-side size panel
    document.addEventListener('click', function(e) {
      const removeBtn = e.target.closest('.remove-size-row');
      if (!removeBtn) return;

      e.preventDefault();
      const row = removeBtn.closest('.size-input-row');
      const panel = removeBtn.closest('.size-input-panel');
      if (row) row.remove();
      if (panel) ensureInitialSizeRow(panel);
    });

    function createSizeInputRow() {
      const newRow = document.createElement('tr');
      newRow.className = 'bg-white size-input-row';
      newRow.innerHTML = `
        <td class="px-3 py-2">
          <select class="size-input w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-orange-200 focus:border-orange-400">
            ${presetSizes.map(size => `<option value="${size}">${size}</option>`).join('')}
          </select>
        </td>
        <td class="px-3 py-2 text-center">
          <input type="number" class="qty-input w-14 rounded-lg border border-slate-300 px-2 py-1.5 text-xs font-bold text-slate-800 text-center focus:outline-none focus:ring-2 focus:ring-orange-200 focus:border-orange-400" value="1" min="1">
        </td>
        <td class="px-2 py-2 text-center w-8">
          <button type="button" class="remove-size-row flex h-6 w-6 items-center justify-center rounded text-slate-900 hover:text-rose-500 hover:bg-rose-50 transition mx-auto" title="Remove">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </td>
      `;
      return newRow;
    }

    function ensureInitialSizeRow(panel) {
      const tableBody = panel.querySelector('.size-input-table-body');
      if (!tableBody) return null;
      if (!tableBody.querySelector('.size-input-row')) {
        tableBody.appendChild(createSizeInputRow());
      }
      return tableBody;
    }

    // Add custom sizes to cart
    document.addEventListener('click', function(e) {
      const addBtn = e.target.closest('.add-custom-sizes');
      if (!addBtn) return;

      e.preventDefault();
      const panel = addBtn.closest('.size-input-panel');
      const tableBody = panel ? panel.querySelector('.size-input-table-body') : null;
      const productId = addBtn.getAttribute('data-product-id');
      if (!tableBody || !productId) return;

      const rows = Array.from(tableBody.querySelectorAll('.size-input-row'));
      const sizes = [];
      const quantities = [];

      rows.forEach(function(row) {
        const size = (row.querySelector('.size-input')?.value || '').trim();
        const qty = Math.max(1, parseInt(row.querySelector('.qty-input')?.value || '1', 10));
        if (size) {
          sizes.push(size);
          quantities.push(qty);
        }
      });

      if (sizes.length === 0) {
        alert('Please add at least one size.');
        return;
      }

      const fd = new FormData();
      fd.append('action', 'add_custom_sizes_to_cart');
      fd.append('product_id', productId);
      fd.append('sizes', JSON.stringify(sizes));
      fd.append('quantities', JSON.stringify(quantities));

      fetch('', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function(response) { return response.text(); })
        .then(function() { location.reload(); })
        .catch(function(err) { alert('Error: ' + err.message); });
    });

    // Allow form submission with POST via PHP handler

  })();

  (function () {
    var paidInput       = document.getElementById('paidAmountInput');
    var totalNode       = document.getElementById('displayTotal');
    var subtotalNode    = document.getElementById('displaySubtotal');
    var changeNode      = document.getElementById('cartChange');
    var discountInput   = document.getElementById('discountInput');
    var discountRow     = document.getElementById('discountRow');
    var discountPctLbl  = document.getElementById('discountPctLabel');
    var displayDiscount = document.getElementById('displayDiscount');
    var paymentError    = document.getElementById('paidAmountError');
    var checkoutForm    = document.getElementById('checkoutForm');

    var BASE = parseFloat(totalNode ? totalNode.dataset.subtotal : '0') || 0;

    function setPaymentError(message, isError) {
      if (!paidInput || !paymentError) return;

      if (isError) {
        paymentError.textContent = message || 'Hindi sakto ang bayad.';
        paymentError.classList.remove('hidden');
        paymentError.classList.add('text-rose-600');
        paidInput.classList.remove('border-slate-300', 'focus:border-orange-400');
        paidInput.classList.add('border-rose-400', 'focus:border-rose-400');
      } else {
        paymentError.textContent = '';
        paymentError.classList.add('hidden');
        paymentError.classList.remove('text-rose-600');
        paidInput.classList.remove('border-rose-400', 'focus:border-rose-400');
        paidInput.classList.add('border-slate-300', 'focus:border-orange-400');
      }
    }

    function update() {
      if (!paidInput || !totalNode || !changeNode || !discountInput) return;

      var discPct  = Math.min(100, Math.max(0, parseFloat(discountInput.value || '0') || 0));
      var discount = parseFloat((BASE * (discPct / 100)).toFixed(2));
      var total    = Math.max(0, BASE - discount);
      var paidText = (paidInput.value || '').trim();
      var paid     = parseFloat(paidText || '0') || 0;
      var change   = paid - total;

      subtotalNode.innerHTML = '&#8369;' + BASE.toFixed(2);
      totalNode.innerHTML    = '&#8369;' + total.toFixed(2);
      totalNode.dataset.total = total.toFixed(2);

      if (discPct > 0 && BASE > 0) {
        discountRow.classList.remove('hidden');
        discountPctLbl.textContent  = discPct % 1 === 0 ? String(discPct) : discPct.toFixed(2);
        displayDiscount.textContent = discount.toFixed(2);
      } else {
        discountRow.classList.add('hidden');
      }

      changeNode.innerHTML  = '&#8369;' + Math.abs(change).toFixed(2);
      changeNode.className  = 'text-sm font-bold ' + (change < 0 ? 'text-rose-600' : 'text-emerald-600');

      if (paidText !== '' && paid < total) {
        // Allow partial payment
        changeNode.innerHTML = 'Balance: &#8369;' + Math.abs(change).toFixed(2);
        changeNode.className = 'text-sm font-bold text-amber-600';
        setPaymentError('', false);
      } else {
        setPaymentError('', false);
      }
    }

    if (checkoutForm && paidInput && totalNode && changeNode) {
      checkoutForm.addEventListener('submit', function(e) {
        var submitter = e.submitter || document.activeElement;
        var action = submitter && submitter.value ? submitter.value : 'complete';
        if (action !== 'complete') return;

        var discPct = Math.min(100, Math.max(0, parseFloat(discountInput.value || '0') || 0));
        var total = Math.max(0, BASE - parseFloat((BASE * (discPct / 100)).toFixed(2)));
        var paid = parseFloat(paidInput.value || '0') || 0;

        // Partial payments are now allowed, no validation needed here.
        // The backend handles downpayments correctly.
      });

      paidInput.addEventListener('input', update);
      discountInput.addEventListener('input', update);
      update();
    }
})();
</script>

<?php render_footer(); ?>
