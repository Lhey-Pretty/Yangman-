<?php

function canvasing_supports_image_url(mysqli $conn): bool {
    return function_exists('column_exists') ? column_exists($conn, 'customization_requests', 'image_url') : true;
}

function canvasing_has_images_table(mysqli $conn): bool {
    return (bool)($conn->query("SHOW TABLES LIKE 'customization_images'")->num_rows ?? 0);
}

function canvasing_get_branches(mysqli $conn): mysqli_result {
    return $conn->query('SELECT id, name FROM branches WHERE deleted_at IS NULL ORDER BY name');
}

function canvasing_get_requests(mysqli $conn, int $userId, bool $hasImageUrl, bool $hasCustImgTable): mysqli_result {
    if ($hasImageUrl) {
        $stmt = $conn->prepare('SELECT o.order_no, o.status, o.created_at, c.work_status, c.target_date, c.quoted_price, c.design_description, c.shirt_type, c.shirt_size, c.shirt_color, c.image_url FROM orders o JOIN customization_requests c ON c.order_id=o.id WHERE o.client_user_id=? ORDER BY o.id DESC');
    } elseif ($hasCustImgTable) {
        $stmt = $conn->prepare('SELECT o.order_no, o.status, o.created_at, c.work_status, c.target_date, c.quoted_price, c.design_description, c.shirt_type, c.shirt_size, c.shirt_color, MAX(ci.image_url) AS image_url FROM orders o JOIN customization_requests c ON c.order_id=o.id LEFT JOIN customization_images ci ON ci.customization_request_id=c.id WHERE o.client_user_id=? GROUP BY o.order_no,o.status,o.created_at,c.work_status,c.target_date,c.quoted_price,c.design_description,c.shirt_type,c.shirt_size,c.shirt_color ORDER BY MAX(o.id) DESC');
    } else {
        $stmt = $conn->prepare('SELECT o.order_no, o.status, o.created_at, c.work_status, c.target_date, c.quoted_price, c.design_description, c.shirt_type, c.shirt_size, c.shirt_color, NULL AS image_url FROM orders o JOIN customization_requests c ON c.order_id=o.id WHERE o.client_user_id=? ORDER BY o.id DESC');
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return $stmt->get_result();
}

function canvasing_store_request(mysqli $conn, array $user, array $input): array {
    $msg = '';
    $msgType = 'success';

    $branchId = (int)($input['branch_id'] ?? 0);
    $desc = trim($input['design_description'] ?? '');
    $shirtType = trim($input['shirt_type'] ?? '');
    $shirtSize = trim($input['shirt_size'] ?? '');
    $shirtColor = trim($input['shirt_color'] ?? '');
    $placement = trim($input['print_placement'] ?? '');
    $placementOther = trim($input['print_placement_other'] ?? '');
    if ($placementOther !== '') {
        $placement = $placementOther;
    }
    $qty = max(1, (int)($input['quantity'] ?? 1));
    $targetDate = $input['target_date'] ?: null;
    $fullName = trim($input['full_name'] ?? '');
    $contactNo = trim($input['contact_no'] ?? '');
    $notes = trim($input['additional_notes'] ?? '');

    if ($branchId <= 0) {
        return ['msg' => 'Please select a branch.', 'msgType' => 'error'];
    }
    if ($desc === '') {
        return ['msg' => 'Design description is required.', 'msgType' => 'error'];
    }
    if ($fullName === '') {
        return ['msg' => 'Please enter your full name.', 'msgType' => 'error'];
    }

    $imageUrl = trim($input['image_url'] ?? '');
    if (!empty($_FILES['reference_image']['name']) && is_uploaded_file($_FILES['reference_image']['tmp_name'])) {
        $uploadError = null;
        $imageUrl = store_uploaded_image(
            $_FILES['reference_image'],
            __DIR__ . '/../public/uploads/',
            'uploads',
            'ref',
            ['jpg', 'jpeg', 'png', 'webp'],
            5 * 1024 * 1024,
            $uploadError
        );
        if (!$imageUrl) {
            return ['msg' => $uploadError ?: 'Invalid image upload.', 'msgType' => 'error'];
        }
    }

    $orderNo = 'CNV-' . date('YmdHis') . '-' . random_int(100,999);
    $stmt = $conn->prepare('INSERT INTO orders (order_no, client_user_id, customer_name, branch_id, sales_source, order_type, status, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $source = 'canvasing';
    $orderType = 'customized';
    $status = 'pending';
    $total = 0.00;
    $pm = null;
    $ps = 'unpaid';
    $stmt->bind_param('sisisssdss', $orderNo, $user['id'], $fullName, $branchId, $source, $orderType, $status, $total, $pm, $ps);

    if (!$stmt->execute()) {
        return ['msg' => 'Error: ' . $conn->error, 'msgType' => 'error'];
    }

    $orderId = (int)$conn->insert_id;
    $quotedPrice = 0.00;
    $workStatus = 'pending';
    $fullDesc = $desc;
    if ($notes !== '') {
        $fullDesc .= "\n\nAdditional Notes: " . $notes;
    }
    if ($contactNo !== '') {
        $fullDesc .= "\nContact: " . $contactNo;
    }

    $hasImageUrl = canvasing_supports_image_url($conn);
    $hasCustImgTable = canvasing_has_images_table($conn);

    if ($hasImageUrl) {
        $cs = $conn->prepare('INSERT INTO customization_requests (order_id, design_description, image_url, shirt_type, shirt_size, shirt_color, print_placement, quoted_price, target_date, work_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $cs->bind_param('issssssdss', $orderId, $fullDesc, $imageUrl, $shirtType, $shirtSize, $shirtColor, $placement, $quotedPrice, $targetDate, $workStatus);
        $cs->execute();
    } else {
        $cs = $conn->prepare('INSERT INTO customization_requests (order_id, design_description, shirt_type, shirt_size, shirt_color, print_placement, quoted_price, target_date, work_status) VALUES (?,?,?,?,?,?,?,?,?)');
        $cs->bind_param('isssssdss', $orderId, $fullDesc, $shirtType, $shirtSize, $shirtColor, $placement, $quotedPrice, $targetDate, $workStatus);
        $cs->execute();
        if ($imageUrl !== '' && $hasCustImgTable) {
            $reqRow = $conn->query('SELECT id FROM customization_requests WHERE order_id=' . (int)$orderId . ' LIMIT 1')->fetch_assoc();
            if ($reqRow) {
                $is = $conn->prepare('INSERT INTO customization_images (customization_request_id, image_url, notes) VALUES (?,?,?)');
                $inotes = 'Uploaded from canvasing form';
                $is->bind_param('iss', $reqRow['id'], $imageUrl, $inotes);
                $is->execute();
            }
        }
    }

    write_audit_log($conn, 'CUSTOMER_CANVASING_CREATE', 'customization_requests', $orderId, [
        'order_no' => $orderNo,
        'branch_id' => $branchId,
        'qty' => $qty,
    ]);

    return ['msg' => 'Request submitted successfully! Reference: ' . $orderNo, 'msgType' => 'success'];
}