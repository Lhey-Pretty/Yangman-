<?php
require 'includes/db.php';
$res = $conn->query('SELECT order_no, created_at, status FROM orders ORDER BY id DESC LIMIT 2');
while($r=$res->fetch_assoc()) {
    print_r($r);
}
?>
