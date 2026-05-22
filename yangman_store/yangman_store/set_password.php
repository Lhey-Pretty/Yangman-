<?php
require_once 'config.php';
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Set password for cashier to "password123"
$password = "password123";
$hash = password_hash($password, PASSWORD_BCRYPT);

$stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE email = ? LIMIT 1");
$stmt->bind_param('ss', $hash, $email);
$email = "haroldmorante@gmail.com";
if ($stmt->execute()) {
    echo "Password updated for cashier. Use: haroldmorante@gmail.com / password123\n";
} else {
    echo "Error: " . $stmt->error . "\n";
}
$stmt->close();
