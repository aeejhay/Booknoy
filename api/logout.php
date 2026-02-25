<?php
declare(strict_types=1);

header('Content-Type: application/json');

session_start();

// Clear all session data and destroy the session so the wallet is "disconnected".
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'] ?? false, $params['httponly'] ?? false);
}
session_destroy();

echo json_encode(['success' => true]);

