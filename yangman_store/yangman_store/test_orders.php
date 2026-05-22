<?php
require 'includes/db.php';
$res=mysqli_query($conn, 'SELECT status, count(*) c FROM orders group by status');
print_r($res->fetch_all(MYSQLI_ASSOC));
