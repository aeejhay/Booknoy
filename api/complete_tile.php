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

require_once __DIR__ . '/../lib/solana.php';
require_once __DIR__ . '/../lib/progress.php';

$pdo = require __DIR__ . '/../config/db.php';

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$tileId = (int) ($input['tile_id'] ?? 0);
$txSignature = trim((string) ($input['tx_signature'] ?? ''));
$solUsdPriceAtTime = isset($input['sol_usd_price_at_time']) ? (float) $input['sol_usd_price_at_time'] : 0;
$markCompleteOnly = !empty($input['mark_complete_only']);

$userId = (int) $_SESSION['user_id'];
$walletAddress = $_SESSION['wallet_address'];

if ($tileId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing tile_id']);
    exit;
}

$stmt = $pdo->prepare('SELECT t.id, t.usd_value, t.is_completed, t.challenge_id, c.savings_address, c.realism_mode, c.user_id FROM tiles t JOIN challenges c ON c.id = t.challenge_id WHERE t.id = ? AND c.user_id = ?');
$stmt->execute([$tileId, $userId]);
$tile = $stmt->fetch();

if (!$tile) {
    http_response_code(404);
    echo json_encode(['error' => 'Tile not found']);
    exit;
}

if ((int) $tile['is_completed'] === 1) {
    http_response_code(400);
    echo json_encode(['error' => 'Tile already completed']);
    exit;
}

$usdValue = (int) $tile['usd_value'];
$nowUtc = gmdate('Y-m-d H:i:s');

if ($markCompleteOnly) {
    if ((int) ($tile['realism_mode'] ?? 0) === 1) {
        http_response_code(400);
        echo json_encode(['error' => 'Verified Mode is ON. Use Save (Verify) to complete this tile with an on-chain transfer.']);
        exit;
    }
    $cooldownHours = (float) ($config['TILE_COOLDOWN_HOURS'] ?? 24);
    if ($cooldownHours > 0) {
        $challengeId = (int) $tile['challenge_id'];
        $stmtLast = $pdo->prepare('SELECT MAX(completed_at_utc) AS last_completed FROM tiles WHERE challenge_id = ? AND is_completed = 1');
        $stmtLast->execute([$challengeId]);
        $lastCompleted = $stmtLast->fetchColumn();
        if ($lastCompleted) {
            $lastTs = strtotime($lastCompleted);
            $hoursSince = (time() - $lastTs) / 3600;
            if ($hoursSince < $cooldownHours) {
                $hoursLeft = ceil($cooldownHours - $hoursSince);
                http_response_code(429);
                echo json_encode([
                    'error' => 'You can only mark one tile complete per ' . ($cooldownHours >= 24 ? 'day' : round($cooldownHours) . ' hour(s)') . '. Try again in ' . $hoursLeft . ' hour(s).',
                    'next_available_in_hours' => $hoursLeft,
                ]);
                exit;
            }
        }
    }

    // User bought SOL in Phantom (connected wallet = only address). They mark the tile complete in-app; no on-chain transfer.
    $solAmount = isset($input['sol_amount']) ? (float) $input['sol_amount'] : 0;
    $priceFromClient = isset($input['sol_usd_price_at_time']) ? (float) $input['sol_usd_price_at_time'] : 0;
    if ($priceFromClient >= $config['PRICE_SANITY_MIN'] && $priceFromClient <= $config['PRICE_SANITY_MAX']) {
        $solUsdPriceAtTime = $priceFromClient;
        if ($solAmount <= 0) {
            $solAmount = $usdValue / $solUsdPriceAtTime;
        }
    } else {
        $ch = curl_init('https://api.coingecko.com/api/v3/simple/price?ids=solana&vs_currencies=usd');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $solUsdPriceAtTime = null;
        if ($raw) {
            $data = json_decode($raw, true);
            $solUsdPriceAtTime = isset($data['solana']['usd']) ? (float) $data['solana']['usd'] : null;
        }
        if ($solUsdPriceAtTime > 0) {
            $solAmount = $usdValue / $solUsdPriceAtTime;
        }
    }
    if ($solAmount <= 0) {
        $solAmount = $usdValue / 100.0;
        $solUsdPriceAtTime = 100.0;
    }
    $solAmountStr = number_format((float) $solAmount, 9, '.', '');
    $_SESSION[$rateLimitKey] = time();
    $stmt = $pdo->prepare('UPDATE tiles SET is_completed = 1, completed_at_utc = ?, tx_signature = NULL, sol_amount = ?, sol_usd_price = ? WHERE id = ?');
    $stmt->execute([$nowUtc, $solAmountStr, (string) $solUsdPriceAtTime, $tileId]);
} else {
    // Legacy: verify on-chain transfer then mark complete.
    if ($txSignature === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Missing tx_signature. Use mark_complete_only if you only want to mark the tile complete.']);
        exit;
    }
    if ($solUsdPriceAtTime < $config['PRICE_SANITY_MIN'] || $solUsdPriceAtTime > $config['PRICE_SANITY_MAX']) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid or missing SOL/USD price. Refresh and try again.']);
        exit;
    }
    $savingsAddress = $tile['savings_address'];
    $solAmount = $usdValue / $solUsdPriceAtTime;
    $lamports = (int) round($solAmount * 1e9);
    if ($lamports <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Computed lamports too small']);
        exit;
    }
    list($verified, $verifyError) = verifySolanaTransfer(
        $config['SOLANA_RPC_URL'],
        $txSignature,
        $walletAddress,
        $savingsAddress,
        $lamports,
        1
    );
    if (!$verified) {
        http_response_code(400);
        echo json_encode(['error' => 'Transaction verification failed: ' . ($verifyError ?? 'unknown')]);
        exit;
    }
    $_SESSION[$rateLimitKey] = time();
    $solAmountStr = number_format($solAmount, 9, '.', '');
    $stmt = $pdo->prepare('UPDATE tiles SET is_completed = 1, completed_at_utc = ?, tx_signature = ?, sol_amount = ?, sol_usd_price = ? WHERE id = ?');
    $stmt->execute([$nowUtc, $txSignature, $solAmountStr, (string) $solUsdPriceAtTime, $tileId]);
}

// Honesty log: record mark complete for Latest wallet activity (optional if table not yet created)
try {
    $pdo->prepare('INSERT INTO tile_activity_log (user_id, challenge_id, tile_id, usd_value, action, created_at_utc) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$userId, (int) $tile['challenge_id'], $tileId, $usdValue, 'mark_complete', $nowUtc]);
} catch (Throwable $e) {
    // Table may not exist yet; continue
}

$challengeId = (int) $tile['challenge_id'];
$stmt = $pdo->prepare('SELECT id FROM lessons ORDER BY ordering ASC');
$stmt->execute();
$lessons = $stmt->fetchAll();
$completedCount = 0;
$stmtCount = $pdo->prepare('SELECT COUNT(*) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
$stmtCount->execute([$challengeId]);
$completedCount = (int) $stmtCount->fetchColumn();
$lessonIndex = $completedCount - 1;
if ($lessonIndex >= 0 && isset($lessons[$lessonIndex])) {
    $lessonId = (int) $lessons[$lessonIndex]['id'];
    $pdo->prepare('INSERT IGNORE INTO lesson_unlocks (challenge_id, lesson_id, unlocked_at_utc) VALUES (?, ?, ?)')
        ->execute([$challengeId, $lessonId, $nowUtc]);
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

$status = $progressPct >= 1 ? 'completed' : 'active';
if ($progressPct >= 1) {
    $pdo->prepare('UPDATE challenges SET status = ? WHERE id = ?')->execute(['completed', $challengeId]);
}

$stmt = $pdo->prepare('SELECT COALESCE(SUM(sol_amount), 0) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
$stmt->execute([$challengeId]);
$totalSolSaved = (float) $stmt->fetchColumn();

echo json_encode([
    'success' => true,
    'tile_id' => $tileId,
    'sol_amount' => (float) $solAmountStr,
    'progress' => [
        'usd_completed' => $usdCompleted,
        'usd_goal' => $usdGoal,
        'progress_pct' => round($progressPct, 4),
        'stage' => $stage,
        'total_sol_saved' => $totalSolSaved,
        'tiles_completed_count' => $completedCount,
    ],
    'challenge_status' => $status,
]);
