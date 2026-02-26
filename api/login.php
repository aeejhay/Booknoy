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

require_once __DIR__ . '/../lib/solana.php';

$pdo = require __DIR__ . '/../config/db.php';

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$wallet = trim((string) ($input['wallet_address'] ?? ''));

if (!isValidSolanaAddress($wallet)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid wallet address']);
    exit;
}

$stmt = $pdo->prepare('SELECT id, wallet_address FROM users WHERE wallet_address = ?');
$stmt->execute([$wallet]);
$user = $stmt->fetch();

if (!$user) {
    $pdo->prepare('INSERT INTO users (wallet_address) VALUES (?)')->execute([$wallet]);
    $userId = (int) $pdo->lastInsertId();
    $user = ['id' => $userId, 'wallet_address' => $wallet];
}

session_start();
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['wallet_address'] = $user['wallet_address'];

$challenge = null;
$stmt = $pdo->prepare('SELECT id, track, usd_goal, savings_address, realism_mode, status FROM challenges WHERE user_id = ? AND status = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$user['id'], 'active']);
$challenge = $stmt->fetch();

echo json_encode([
    'user' => ['id' => (int) $user['id'], 'wallet_address' => $user['wallet_address']],
    'challenge' => $challenge ? [
        'id' => (int) $challenge['id'],
        'track' => (int) $challenge['track'],
        'usd_goal' => (int) $challenge['usd_goal'],
        'savings_address' => $challenge['savings_address'],
        'realism_mode' => (int) ($challenge['realism_mode'] ?? 0),
        'status' => $challenge['status'],
    ] : null,
]);
