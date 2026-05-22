<?php
require __DIR__ . '/../includes/db.php';

$date = date('Ymd_His');
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$patterns = ['WEB-%', 'ORD-CUS-%'];
$tables = ['order_items', 'customization_requests', 'payments', 'orders'];

function backup_rows(mysqli $conn, string $table, string $whereSql, array $params): array {
    $sql = 'SELECT * FROM ' . $table . ' ' . $whereSql;
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Failed to prepare backup query for ' . $table . ': ' . $conn->error);
    }
    if ($params) {
        $types = '';
        $values = [];
        foreach ($params as $param) {
            $types .= 's';
            $values[] = $param;
        }
        $stmt->bind_param($types, ...$values);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function build_insert_sql(mysqli $conn, string $table, array $rows): string {
    $sql = "";
    foreach ($rows as $row) {
        $cols = [];
        $vals = [];
        foreach ($row as $key => $value) {
            $cols[] = '`' . str_replace('`', '``', $key) . '`';
            if ($value === null) {
                $vals[] = 'NULL';
            } else {
                $vals[] = "'" . $conn->real_escape_string((string)$value) . "'";
            }
        }
        $sql .= 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n";
    }
    return $sql;
}

$orders = [];
foreach ($patterns as $pattern) {
    $orders = array_merge($orders, backup_rows($conn, 'orders', 'WHERE order_no LIKE ?', [$pattern]));
}

$orderIds = array_values(array_unique(array_map(function ($row) {
    return (int)$row['id'];
}, $orders)));

if (count($orderIds) === 0) {
    echo "No mockup orders found.\n";
    exit(0);
}

$idList = implode(',', array_map('intval', $orderIds));
$orderItems = $conn->query('SELECT * FROM order_items WHERE order_id IN (' . $idList . ')')->fetch_all(MYSQLI_ASSOC);
$customRequests = $conn->query('SELECT * FROM customization_requests WHERE order_id IN (' . $idList . ')')->fetch_all(MYSQLI_ASSOC);
$payments = $conn->query('SELECT * FROM payments WHERE order_id IN (' . $idList . ')')->fetch_all(MYSQLI_ASSOC);

$backupPayload = [
    'orders' => $orders,
    'order_items' => $orderItems,
    'customization_requests' => $customRequests,
    'payments' => $payments,
];

$backupFile = $backupDir . "/mockup_orders_backup_{$date}.json";
file_put_contents($backupFile, json_encode($backupPayload, JSON_PRETTY_PRINT));

$rollbackFile = $backupDir . "/mockup_orders_rollback_{$date}.sql";
$rollbackSql = "START TRANSACTION;\n";
$rollbackSql .= build_insert_sql($conn, 'orders', $orders);
$rollbackSql .= build_insert_sql($conn, 'order_items', $orderItems);
$rollbackSql .= build_insert_sql($conn, 'customization_requests', $customRequests);
$rollbackSql .= build_insert_sql($conn, 'payments', $payments);
$rollbackSql .= "COMMIT;\n";
file_put_contents($rollbackFile, $rollbackSql);

$conn->begin_transaction();
try {
    if (count($payments) > 0) {
        $conn->query('DELETE FROM payments WHERE order_id IN (' . $idList . ')');
    }
    if (count($customRequests) > 0) {
        $conn->query('DELETE FROM customization_requests WHERE order_id IN (' . $idList . ')');
    }
    if (count($orderItems) > 0) {
        $conn->query('DELETE FROM order_items WHERE order_id IN (' . $idList . ')');
    }
    $conn->query('DELETE FROM orders WHERE id IN (' . $idList . ')');
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    echo 'Delete failed: ' . $e->getMessage() . "\n";
    exit(1);
}

$deletedOrders = count($orders);
$deletedItems = count($orderItems);
$deletedRequests = count($customRequests);
$deletedPayments = count($payments);

echo "Deleted orders: {$deletedOrders}\n";
echo "Deleted order_items: {$deletedItems}\n";
echo "Deleted customization_requests: {$deletedRequests}\n";
echo "Deleted payments: {$deletedPayments}\n";
echo "Backup JSON: {$backupFile}\n";
echo "Rollback SQL: {$rollbackFile}\n";
?>