<?php
require 'includes/db.php';
$conn->query("UPDATE customization_requests c JOIN orders o ON c.order_id=o.id SET c.image_url='uploads/ref_20260515113401_3e8eb93d.jpg' WHERE o.order_no='CNV-20260516000312-434'");
echo 'Updated ' . $conn->affected_rows;
