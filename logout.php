<?php
require_once 'config.php';

if ($pdo && isset($_SESSION['user_id'])) {
    logAudit($pdo, 'user_logout', "User " . ($_SESSION['username'] ?? '') . " logged out", 'user', $_SESSION['user_id']);
}

// Thoroughly destroy session
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

session_destroy();
header("Location: " . BASE_URL . "/login");
exit;
