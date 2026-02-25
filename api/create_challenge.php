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

require_once __DIR__ . '/../lib/solana.php';
require_once __DIR__ . '/../lib/board.php';

$pdo = require __DIR__ . '/../config/db.php';
$config = require __DIR__ . '/../config/config.php';

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$goal = (int) ($input['goal'] ?? $input['track'] ?? 0);
$savingsAddress = trim((string) ($input['savings_address'] ?? ''));

$allowedGoals = $config['ALLOWED_GOALS'] ?? [1500, 2000, 3000, 5000];
if (!in_array($goal, $allowedGoals, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid goal. Use 1500, 2000, 3000, or 5000.']);
    exit;
}

if (!isValidSolanaAddress($savingsAddress)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid savings address']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$allowedValues = $config['TILE_ALLOWED_VALUES'] ?? [50, 20, 15, 10, 5];
$tiles = generateTiles($goal, $allowedValues);
$usdGoal = $goal;

$pdo->beginTransaction();
try {
    $pdo->prepare('UPDATE challenges SET status = ? WHERE user_id = ? AND status = ?')
        ->execute(['completed', $userId, 'active']);

    $stmt = $pdo->prepare('INSERT INTO challenges (user_id, track, usd_goal, savings_address, status) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $usdGoal, $usdGoal, $savingsAddress, 'active']);
    $challengeId = (int) $pdo->lastInsertId();

    $ins = $pdo->prepare('INSERT INTO tiles (challenge_id, usd_value, is_completed) VALUES (?, ?, 0)');
    foreach ($tiles as $usdValue) {
        $ins->execute([$challengeId, $usdValue]);
    }

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Failed to create challenge']);
    exit;
}

echo json_encode([
    'challenge_id' => $challengeId,
    'usd_goal' => $usdGoal,
    'savings_address' => $savingsAddress,
    'tiles_count' => count($tiles),
]);
