<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../models/ShopModel.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$user = ensure_valid_user_session($conn);
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// REQ #2: CSRF verification — accept token from POST body or X-CSRF-Token header
$csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$userId = (int)$user['id'];

$sizesJson = $_POST['sizes'] ?? ($_POST['sizes[]'] ?? '[]');
$qtysJson = $_POST['quantities'] ?? ($_POST['quantities[]'] ?? '[]');
$variantIdsJson = $_POST['variant_ids'] ?? ($_POST['variant_ids[]'] ?? '[]');
$productId = (int)($_POST['product_id'] ?? 0);

if ($productId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid product ID']);
    exit;
}

$sizes = json_decode($sizesJson, true) ?: [];
$qtys = json_decode($qtysJson, true) ?: [];
$variantIds = json_decode($variantIdsJson, true) ?: [];

if (empty($sizes) || count($sizes) !== count($qtys) || count($sizes) !== count($variantIds)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid bulk data']);
    exit;
}

$added = 0;
try {
    for ($i = 0; $i < count($sizes); $i++) {
        $size = trim($sizes[$i]);
        $qty = max(1, (int)$qtys[$i]);
        $variantId = (int)$variantIds[$i];

        // Determine unit price if variant exists
        $unitPrice = 0.0;
        if ($variantId > 0) {
            $v = shop_get_variant($conn, $variantId);
            $unitPrice = $v ? (float)$v['price'] : 0.0;
        } else {
            $p = shop_get_product($conn, $productId);
            $unitPrice = $p ? (float)($p['base_price'] ?? $p['price'] ?? 0) : 0.0;
        }

        if (shop_add_to_cart($conn, $userId, $productId, $variantId > 0 ? $variantId : null, $qty, $size, '', $unitPrice)) {
            $added++;
        } else {
            $lastError = $conn->error;
        }
    }
    if ($added === 0) {
        echo json_encode(['ok' => false, 'error' => 'Failed to add items to cart', 'db_error' => $lastError ?? '']);
    } else {
        echo json_encode(['ok' => true, 'added' => $added]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

exit;
