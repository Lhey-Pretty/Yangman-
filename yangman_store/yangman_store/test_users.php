<?php
require_once 'config.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$result = $conn->query("SELECT id, full_name, email, role FROM users ORDER BY id LIMIT 20");
while ($row = $result->fetch_assoc()) {
    echo $row['id'] . ' | ' . $row['full_name'] . ' | ' . $row['email'] . ' | ' . $row['role'] . PHP_EOL;
}
