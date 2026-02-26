<?php
declare(strict_types=1);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

session_start();
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$config = require __DIR__ . '/../config/config.php';
$rateLimitKey = 'last_realism_toggle_at';
$rateSec = 1;
if (!empty($_SESSION[$rateLimitKey]) && (time() - (int) $_SESSION[$rateLimitKey]) < $rateSec) {
    http_response_code(429);
    echo json_encode(['error' => 'Rate limited. Try again.']);
    exit;
}

$pdo = require __DIR__ . '/../config/db.php';
$userId = (int) $_SESSION['user_id'];

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$enabled = $input['enabled'] ?? null;

$stmt = $pdo->prepare('SELECT id, realism_mode FROM challenges WHERE user_id = ? AND status = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$userId, 'active']);
$challenge = $stmt->fetch();
if (!$challenge) {
    http_response_code(404);
    echo json_encode(['error' => 'No active challenge']);
    exit;
}

$newValue = null;
if ($enabled === null) {
    $newValue = ((int) ($challenge['realism_mode'] ?? 0)) ? 0 : 1;
} else {
    $newValue = !empty($enabled) ? 1 : 0;
}

$_SESSION[$rateLimitKey] = time();

$upd = $pdo->prepare('UPDATE challenges SET realism_mode = ? WHERE id = ? AND user_id = ? AND status = ?');
$upd->execute([$newValue, (int) $challenge['id'], $userId, 'active']);

echo json_encode([
    'success' => true,
    'realism_mode' => $newValue,
]);

