<?php
// Minimal diagnostic health check — never disclose internal errors, versions, or environment metadata
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

$dbUrl = getenv('DATABASE_URL') ?: (getenv('POSTGRES_URL') ?: getenv('POSTGRES_URL_NON_POOLING'));
$healthy = false;

if ($dbUrl) {
    try {
        $parts = parse_url($dbUrl);
        $dsn   = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;connect_timeout=3',
            $parts['host'],
            $parts['port'] ?? 5432,
            ltrim($parts['path'] ?? '', '/')
        );
        $user = isset($parts['user']) ? urldecode($parts['user']) : '';
        $pass = isset($parts['pass']) ? urldecode($parts['pass']) : '';
        $pdo  = new PDO($dsn, $user, $pass);
        $pdo->query('SELECT 1');
        $healthy = true;
    } catch (Exception $e) {
        error_log('Health check DB error: ' . $e->getMessage());
    }
}

http_response_code($healthy ? 200 : 503);
echo json_encode([
    'status' => $healthy ? 'ok' : 'degraded',
]);
