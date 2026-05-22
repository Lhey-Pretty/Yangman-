<?php
require 'includes/db.php';
$orderNo = 'CNV-20260516000312-434';
$stmt = $conn->prepare("SELECT id FROM orders WHERE order_no = ?");
$stmt->bind_param("s", $orderNo);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $id = $row['id'];
    $conn->query("DELETE FROM customization_requests WHERE order_id = $id");
    $conn->query("DELETE FROM order_items WHERE order_id = $id");
    $conn->query("DELETE FROM payments WHERE order_id = $id");
    $conn->query("DELETE FROM orders WHERE id = $id");
    echo "Deleted order $orderNo (ID: $id)";
} else {
    echo "Order not found";
}
