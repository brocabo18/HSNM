<?php
// Database Configuration (read from environment variables)
$host = getenv('ROUTER_DB_HOST') ?: 'localhost';
$dbname = getenv('ROUTER_DB_NAME') ?: 'netops_pro';
$username = getenv('ROUTER_DB_USER') ?: 'root';
$password = getenv('ROUTER_DB_PASS') !== false ? getenv('ROUTER_DB_PASS') : '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Router Inventory DB error: " . $e->getMessage());
    http_response_code(500);
    die("ERROR: Could not connect to database.");
}
