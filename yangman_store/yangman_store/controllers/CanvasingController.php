<?php

require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../models/CanvasingModel.php';

function canvasing_page_context(mysqli $conn, array $user): array {
    $result = [
        'msg' => '',
        'msgType' => 'success',
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $storeResult = canvasing_store_request($conn, $user, $_POST);
        if (($storeResult['msgType'] ?? '') === 'success') {
            $_SESSION['flash_msg'] = $storeResult['msg'];
            $_SESSION['flash_msg_type'] = 'success';
            if (!headers_sent()) {
                header('Location: ' . $_SERVER['REQUEST_URI']);
            } else {
                echo '<script>window.location.href="' . $_SERVER['REQUEST_URI'] . '";</script>';
            }
            exit;
        } else {
            $result = array_merge($result, $storeResult);
        }
    }

    if (isset($_SESSION['flash_msg'])) {
        $result['msg'] = $_SESSION['flash_msg'];
        $result['msgType'] = $_SESSION['flash_msg_type'] ?? 'success';
        unset($_SESSION['flash_msg'], $_SESSION['flash_msg_type']);
    }

    $hasImageUrl = canvasing_supports_image_url($conn);
    $hasCustImgTable = canvasing_has_images_table($conn);

    return array_merge($result, [
        'branches' => canvasing_get_branches($conn),
        'rows' => canvasing_get_requests($conn, (int)$user['id'], $hasImageUrl, $hasCustImgTable),
        'hasImageUrl' => $hasImageUrl,
        'hasCustImgTable' => $hasCustImgTable,
    ]);
}