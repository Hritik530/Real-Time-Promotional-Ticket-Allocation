<?php
// Update these values for your local MySQL database.
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'login_register';

$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
if (!$conn) {
    die('Database connection failed: ' . mysqli_connect_error());
}

mysqli_set_charset($conn, 'utf8mb4');

$createAuditTable = "CREATE TABLE IF NOT EXISTS evaluation_history (
    id INT(11) NOT NULL AUTO_INCREMENT,
    order_id INT(11) NOT NULL,
    campaign_name VARCHAR(255) DEFAULT NULL,
    discount_applied DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    evaluation_timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    allocation_reason TEXT NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
mysqli_query($conn, $createAuditTable);
