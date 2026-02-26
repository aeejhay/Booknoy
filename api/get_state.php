<?php
declare(strict_types=1);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

session_start();
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

require_once __DIR__ . '/../lib/progress.php';

$pdo = require __DIR__ . '/../config/db.php';
$config = require __DIR__ . '/../config/config.php';

$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT id, track, usd_goal, savings_address, realism_mode, status FROM challenges WHERE user_id = ? AND status = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$userId, 'active']);
$challenge = $stmt->fetch();

if (!$challenge) {
    echo json_encode(['wallet_address' => $_SESSION['wallet_address'] ?? null, 'challenge' => null, 'tiles' => [], 'progress' => null, 'lessons' => [], 'history' => []]);
    exit;
}

$challengeId = (int) $challenge['id'];
$usdGoal = (int) $challenge['usd_goal'];

$stmt = $pdo->prepare('SELECT id, usd_value, is_completed, completed_at_utc, tx_signature, sol_amount, sol_usd_price FROM tiles WHERE challenge_id = ? ORDER BY id');
$stmt->execute([$challengeId]);
$tiles = $stmt->fetchAll();

$usdCompleted = 0;
$totalSolSaved = '0';
foreach ($tiles as $t) {
    if (!empty($t['is_completed'])) {
        $usdCompleted += (int) $t['usd_value'];
        $totalSolSaved = bcadd($totalSolSaved, (string) ($t['sol_amount'] ?? '0'), 9);
    }
}

$progressPct = $usdGoal > 0 ? $usdCompleted / $usdGoal : 0;
$stage = progressToStage($progressPct, $config['STAGE_THRESHOLDS']);

$completedCount = count(array_filter($tiles, fn($t) => !empty($t['is_completed'])));

$stmt = $pdo->prepare('SELECT lesson_id FROM lesson_unlocks WHERE challenge_id = ? ORDER BY unlocked_at_utc');
$stmt->execute([$challengeId]);
$unlockedIds = array_column($stmt->fetchAll(), 'lesson_id');

$stmt = $pdo->query('SELECT id, lesson_key, title, body, ordering FROM lessons ORDER BY ordering');
$allLessons = $stmt->fetchAll();
$lessons = [];
foreach ($allLessons as $i => $l) {
    $unlocked = in_array((int) $l['id'], $unlockedIds, true);
    $lessons[] = [
        'id' => (int) $l['id'],
        'lesson_key' => $l['lesson_key'],
        'title' => $l['title'],
        'body' => $l['body'],
        'ordering' => (int) $l['ordering'],
        'unlocked' => $unlocked,
    ];
}

$stmt = $pdo->prepare('SELECT completed_at_utc, usd_value, sol_amount, tx_signature FROM tiles WHERE challenge_id = ? AND is_completed = 1 ORDER BY completed_at_utc DESC LIMIT 10');
$stmt->execute([$challengeId]);
$history = $stmt->fetchAll();

echo json_encode([
    'wallet_address' => $_SESSION['wallet_address'] ?? null,
    'challenge' => [
        'id' => (int) $challenge['id'],
        'track' => (int) $challenge['track'],
        'usd_goal' => $usdGoal,
        'savings_address' => $challenge['savings_address'],
        'realism_mode' => (int) ($challenge['realism_mode'] ?? 0),
        'status' => $challenge['status'],
    ],
    'tiles' => array_map(function ($t) {
        return [
            'id' => (int) $t['id'],
            'usd_value' => (int) $t['usd_value'],
            'is_completed' => (int) $t['is_completed'] === 1,
            'completed_at_utc' => $t['completed_at_utc'],
            'tx_signature' => $t['tx_signature'],
            'is_verified' => !empty($t['tx_signature']),
            'sol_amount' => $t['sol_amount'] ? (float) $t['sol_amount'] : null,
            'sol_usd_price' => $t['sol_usd_price'] ? (float) $t['sol_usd_price'] : null,
        ];
    }, $tiles),
    'progress' => [
        'usd_completed' => $usdCompleted,
        'usd_goal' => $usdGoal,
        'progress_pct' => round($progressPct, 4),
        'stage' => $stage,
        'total_sol_saved' => (float) $totalSolSaved,
        'tiles_completed_count' => $completedCount,
    ],
    'lessons' => $lessons,
    'history' => array_map(function ($h) {
        return [
            'date_utc' => $h['completed_at_utc'],
            'usd_value' => (int) $h['usd_value'],
            'sol_amount' => $h['sol_amount'] ? (float) $h['sol_amount'] : null,
            'tx_signature' => $h['tx_signature'],
        ];
    }, $history),
]);
