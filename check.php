<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden'); }
require 'config.php';
$stmt = $pdo->query('SELECT COUNT(*) FROM routers');
echo 'Routers count: ' . $stmt->fetchColumn() . "\n";
