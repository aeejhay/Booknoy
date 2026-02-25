<?php
declare(strict_types=1);

/**
 * Unmark a completed tile (undo). Records to tile_activity_log for honesty / Latest wallet activity.
 */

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
if (empty($_SESSION['user_id']) || empty($_SESSION['wallet_address'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$config = require __DIR__ . '/../config/config.php';
$rateLimitKey = 'last_tile_at';
$rateSec = (int) ($config['RATE_LIMIT_TILE_SECONDS'] ?? 3);
if (!empty($_SESSION[$rateLimitKey]) && (time() - (int) $_SESSION[$rateLimitKey]) < $rateSec) {
    http_response_code(429);
    echo json_encode(['error' => 'Rate limited. Wait a few seconds.']);
    exit;
}

require_once __DIR__ . '/../lib/progress.php';

$pdo = require __DIR__ . '/../config/db.php';

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$tileId = (int) ($input['tile_id'] ?? 0);

if ($tileId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing tile_id']);
    exit;
}

$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT t.id, t.usd_value, t.is_completed, t.challenge_id FROM tiles t JOIN challenges c ON c.id = t.challenge_id WHERE t.id = ? AND c.user_id = ?');
$stmt->execute([$tileId, $userId]);
$tile = $stmt->fetch();

if (!$tile) {
    http_response_code(404);
    echo json_encode(['error' => 'Tile not found']);
    exit;
}

if ((int) $tile['is_completed'] !== 1) {
    http_response_code(400);
    echo json_encode(['error' => 'Tile is not completed']);
    exit;
}

$challengeId = (int) $tile['challenge_id'];
$usdValue = (int) $tile['usd_value'];
$nowUtc = gmdate('Y-m-d H:i:s');

$_SESSION[$rateLimitKey] = time();

$pdo->beginTransaction();
try {
    $pdo->prepare('UPDATE tiles SET is_completed = 0, completed_at_utc = NULL, tx_signature = NULL, sol_amount = NULL, sol_usd_price = NULL WHERE id = ?')
        ->execute([$tileId]);

    try {
        $pdo->prepare('INSERT INTO tile_activity_log (user_id, challenge_id, tile_id, usd_value, action, created_at_utc) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $challengeId, $tileId, $usdValue, 'unmark_complete', $nowUtc]);
    } catch (Throwable $e) {
        // Table may not exist; unmark still succeeds
    }

    try {
        $stmt = $pdo->prepare('SELECT id FROM lesson_unlocks WHERE challenge_id = ? ORDER BY unlocked_at_utc DESC LIMIT 1');
        $stmt->execute([$challengeId]);
        $lastUnlock = $stmt->fetch();
        if ($lastUnlock) {
            $pdo->prepare('DELETE FROM lesson_unlocks WHERE id = ?')->execute([$lastUnlock['id']]);
        }
    } catch (Throwable $e) {
        // Continue
    }

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Failed to unmark tile: ' . $e->getMessage()]);
    exit;
}

$stmt = $pdo->prepare('SELECT SUM(usd_value) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
$stmt->execute([$challengeId]);
$usdCompleted = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT usd_goal FROM challenges WHERE id = ?');
$stmt->execute([$challengeId]);
$row = $stmt->fetch();
$usdGoal = $row ? (int) $row['usd_goal'] : 0;
$progressPct = $usdGoal > 0 ? $usdCompleted / $usdGoal : 0;
$stage = progressToStage($progressPct, $config['STAGE_THRESHOLDS']);

$stmtCount = $pdo->prepare('SELECT COUNT(*) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
$stmtCount->execute([$challengeId]);
$completedCount = (int) $stmtCount->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(sol_amount), 0) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
$stmt->execute([$challengeId]);
$totalSolSaved = (float) $stmt->fetchColumn();

echo json_encode([
    'success' => true,
    'tile_id' => $tileId,
    'progress' => [
        'usd_completed' => $usdCompleted,
        'usd_goal' => $usdGoal,
        'progress_pct' => round($progressPct, 4),
        'stage' => $stage,
        'total_sol_saved' => $totalSolSaved,
        'tiles_completed_count' => $completedCount,
    ],
]);
