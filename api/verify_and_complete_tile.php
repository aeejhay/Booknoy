<?php
declare(strict_types=1);

/**
 * Finance Realism Mode (Verified):
 * - Requires an on-chain SOL transfer from the connected wallet to the challenge's Savings Address.
 * - Only marks tile complete after backend verifies the transaction on-chain.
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
$pdo = require __DIR__ . '/../config/db.php';

require_once __DIR__ . '/../lib/solana.php';
require_once __DIR__ . '/../lib/progress.php';

$rateLimitKey = 'last_verify_tile_at';
$rateSec = (int) ($config['RATE_LIMIT_TILE_SECONDS'] ?? 3);
if (!empty($_SESSION[$rateLimitKey]) && (time() - (int) $_SESSION[$rateLimitKey]) < $rateSec) {
    http_response_code(429);
    echo json_encode(['error' => 'Rate limited. Wait a few seconds.']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$tileId = (int) ($input['tile_id'] ?? 0);
$walletFromClient = trim((string) ($input['wallet_address'] ?? ''));
$txSignature = trim((string) ($input['tx_signature'] ?? ''));
$lamportsExpectedClient = (int) ($input['lamports_expected'] ?? 0);
$solUsdPriceAtTime = isset($input['sol_usd_price_at_time']) ? (float) $input['sol_usd_price_at_time'] : 0.0;

$userId = (int) $_SESSION['user_id'];
$walletAddress = (string) $_SESSION['wallet_address'];

if ($tileId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing tile_id']);
    exit;
}

if ($walletFromClient !== '' && $walletFromClient !== $walletAddress) {
    http_response_code(400);
    echo json_encode(['error' => 'Wallet mismatch. Reconnect Phantom and try again.']);
    exit;
}

if ($txSignature === '' || !preg_match('/^[1-9A-HJ-NP-Za-km-z]{60,100}$/', $txSignature)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid tx signature']);
    exit;
}

if ($solUsdPriceAtTime < (float) $config['PRICE_SANITY_MIN'] || $solUsdPriceAtTime > (float) $config['PRICE_SANITY_MAX']) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid or missing SOL/USD price. Refresh and try again.']);
    exit;
}

// Server-side expected lamports (do not trust client)
$stmt = $pdo->prepare('SELECT t.id, t.usd_value, t.is_completed, t.challenge_id, c.savings_address, c.user_id, c.status, c.realism_mode
  FROM tiles t
  JOIN challenges c ON c.id = t.challenge_id
  WHERE t.id = ? AND c.user_id = ? ORDER BY t.id LIMIT 1');
$stmt->execute([$tileId, $userId]);
$tile = $stmt->fetch();

if (!$tile) {
    http_response_code(404);
    echo json_encode(['error' => 'Tile not found']);
    exit;
}

if ((int) ($tile['realism_mode'] ?? 0) !== 1) {
    http_response_code(400);
    echo json_encode(['error' => 'Verified Mode is OFF for this challenge. Turn it ON to verify on-chain savings.']);
    exit;
}

if (($tile['status'] ?? 'active') !== 'active') {
    http_response_code(400);
    echo json_encode(['error' => 'Challenge is not active']);
    exit;
}

if ((int) $tile['is_completed'] === 1) {
    http_response_code(400);
    echo json_encode(['error' => 'Tile already completed']);
    exit;
}

$savingsAddress = (string) $tile['savings_address'];
if (!isValidSolanaAddress($savingsAddress)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid Savings Address on challenge. Update it and try again.']);
    exit;
}

$usdValue = (int) $tile['usd_value'];
$lamportsExpected = (int) floor(($usdValue / $solUsdPriceAtTime) * 1e9);
if ($lamportsExpected <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Computed lamports too small']);
    exit;
}

// Basic client sanity: they should be sending what they computed.
if ($lamportsExpectedClient > 0) {
    $diff = abs($lamportsExpectedClient - $lamportsExpected);
    if ($diff > 5_000) {
        http_response_code(400);
        echo json_encode(['error' => 'Price mismatch. Refresh SOL price and try again.']);
        exit;
    }
}

// Prevent reusing a signature for another tile.
$stmt = $pdo->prepare('SELECT id FROM tiles WHERE tx_signature = ? LIMIT 1');
$stmt->execute([$txSignature]);
if ($stmt->fetchColumn()) {
    http_response_code(400);
    echo json_encode(['error' => 'This transaction signature was already used.']);
    exit;
}

// Cooldown: same as offline mode (one tile per day when configured).
$cooldownHours = (float) ($config['TILE_COOLDOWN_HOURS'] ?? 24);
if ($cooldownHours > 0) {
    $challengeId = (int) $tile['challenge_id'];
    $stmtLast = $pdo->prepare('SELECT MAX(completed_at_utc) AS last_completed FROM tiles WHERE challenge_id = ? AND is_completed = 1');
    $stmtLast->execute([$challengeId]);
    $lastCompleted = $stmtLast->fetchColumn();
    if ($lastCompleted) {
        $lastTs = strtotime((string) $lastCompleted);
        $hoursSince = (time() - $lastTs) / 3600;
        if ($hoursSince < $cooldownHours) {
            $hoursLeft = ceil($cooldownHours - $hoursSince);
            http_response_code(429);
            echo json_encode([
                'error' => 'You can only complete one tile per ' . ($cooldownHours >= 24 ? 'day' : round($cooldownHours) . ' hour(s)') . '. Try again in ' . $hoursLeft . ' hour(s).',
                'next_available_in_hours' => $hoursLeft,
            ]);
            exit;
        }
    }
}

// Verify on-chain via getTransaction (jsonParsed preferred)
$commitment = (string) ($config['REALISM_CONFIRMATION_LEVEL'] ?? 'confirmed');
$res = solanaRpc((string) ($config['SOLANA_RPC_URL'] ?? 'https://api.mainnet-beta.solana.com'), 'getTransaction', [
    $txSignature,
    [
        'encoding' => 'jsonParsed',
        'commitment' => $commitment,
        'maxSupportedTransactionVersion' => 0,
    ],
]);

if (!$res || isset($res['error'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Transaction not found yet. Wait a moment and try again.']);
    exit;
}

$tx = $res['result'] ?? null;
if (!$tx || !isset($tx['transaction'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid transaction response']);
    exit;
}

if (empty($tx['blockTime'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Transaction not confirmed yet. Try again.']);
    exit;
}

$meta = $tx['meta'] ?? null;
if (!$meta || (isset($meta['err']) && $meta['err'] !== null)) {
    http_response_code(400);
    echo json_encode(['error' => 'Transaction failed on-chain']);
    exit;
}

$actualLamports = 0;

// Preferred: parse system transfer instruction(s)
$instructions = $tx['transaction']['message']['instructions'] ?? [];
if (is_array($instructions)) {
    foreach ($instructions as $ix) {
        $program = $ix['program'] ?? '';
        $parsed = $ix['parsed'] ?? null;
        if ($program !== 'system' || !is_array($parsed)) continue;
        if (($parsed['type'] ?? '') !== 'transfer') continue;
        $info = $parsed['info'] ?? [];
        if (!is_array($info)) continue;
        $source = (string) ($info['source'] ?? '');
        $dest = (string) ($info['destination'] ?? '');
        $lamports = (int) ($info['lamports'] ?? 0);
        if ($source === $walletAddress && $dest === $savingsAddress && $lamports > 0) {
            $actualLamports = max($actualLamports, $lamports);
        }
    }
}

// Fallback: call again with encoding=json so we can use account indexes + pre/post balances reliably.
if ($actualLamports <= 0) {
    $res2 = solanaRpc((string) ($config['SOLANA_RPC_URL'] ?? 'https://api.mainnet-beta.solana.com'), 'getTransaction', [
        $txSignature,
        [
            'encoding' => 'json',
            'commitment' => $commitment,
            'maxSupportedTransactionVersion' => 0,
        ],
    ]);
    $tx2 = $res2['result'] ?? null;
    if ($tx2 && isset($tx2['transaction'], $tx2['meta'])) {
        $meta2 = $tx2['meta'];
        $msg2 = $tx2['transaction']['message'] ?? null;
        $accountKeys2 = $msg2['accountKeys'] ?? [];
        $accountKeyStrings2 = [];
        foreach ($accountKeys2 as $k => $v) {
            $accountKeyStrings2[$k] = is_array($v) ? (string) ($v['pubkey'] ?? '') : (string) $v;
        }
        $senderIndex = null;
        $receiverIndex = null;
        $inst2 = $msg2['instructions'] ?? [];
        foreach ($inst2 as $ix) {
            $programIdIndex = $ix['programIdIndex'] ?? null;
            if ($programIdIndex === null) continue;
            $program = $accountKeyStrings2[(int) $programIdIndex] ?? '';
            if ($program !== '11111111111111111111111111111111') continue; // System program
            $accounts = $ix['accounts'] ?? [];
            if (!is_array($accounts) || count($accounts) < 2) continue;
            $candidateSenderIndex = (int) $accounts[0];
            $candidateReceiverIndex = (int) $accounts[1];
            $candidateSender = $accountKeyStrings2[$candidateSenderIndex] ?? '';
            $candidateReceiver = $accountKeyStrings2[$candidateReceiverIndex] ?? '';
            if ($candidateSender === $walletAddress && $candidateReceiver === $savingsAddress) {
                $senderIndex = $candidateSenderIndex;
                $receiverIndex = $candidateReceiverIndex;
                break;
            }
        }
        if ($receiverIndex !== null) {
            $pre = $meta2['preBalances'] ?? [];
            $post = $meta2['postBalances'] ?? [];
            $receiverPre = (int) ($pre[$receiverIndex] ?? 0);
            $receiverPost = (int) ($post[$receiverIndex] ?? 0);
            $actualLamports = max(0, $receiverPost - $receiverPre);
        }
    }
}

if ($actualLamports <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Transfer instruction not found for this Savings Address.']);
    exit;
}

$tolerance = (int) ($config['REALISM_TOLERANCE_LAMPORTS'] ?? 5000);
if ($actualLamports < max(0, $lamportsExpected - $tolerance)) {
    http_response_code(400);
    echo json_encode(['error' => 'Lamports received below expected. Send the correct amount and try again.']);
    exit;
}

$_SESSION[$rateLimitKey] = time();

$nowUtc = gmdate('Y-m-d H:i:s');
$solAmount = $actualLamports / 1e9;
$solAmountStr = number_format($solAmount, 9, '.', '');

// Finalize (atomic) + protect against races/double-complete
$challengeId = (int) $tile['challenge_id'];
$pdo->beginTransaction();
try {
    // Lock tile row and ensure still incomplete
    $lock = $pdo->prepare('SELECT is_completed FROM tiles WHERE id = ? FOR UPDATE');
    $lock->execute([$tileId]);
    $row = $lock->fetch();
    if (!$row || (int) ($row['is_completed'] ?? 0) === 1) {
        throw new RuntimeException('Tile already completed');
    }

    $upd = $pdo->prepare('UPDATE tiles SET is_completed = 1, completed_at_utc = ?, tx_signature = ?, sol_amount = ?, sol_usd_price = ? WHERE id = ? AND is_completed = 0');
    $upd->execute([$nowUtc, $txSignature, $solAmountStr, (string) $solUsdPriceAtTime, $tileId]);
    if ($upd->rowCount() !== 1) {
        throw new RuntimeException('Could not complete tile');
    }

    // Honesty log (best-effort)
    try {
        $pdo->prepare('INSERT INTO tile_activity_log (user_id, challenge_id, tile_id, usd_value, action, created_at_utc) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $challengeId, $tileId, $usdValue, 'mark_complete', $nowUtc]);
    } catch (Throwable $e) {
        // Table may not exist yet; continue
    }

    // Lesson unlock: same logic as complete_tile.php
    $stmt = $pdo->prepare('SELECT id FROM lessons ORDER BY ordering ASC');
    $stmt->execute();
    $lessons = $stmt->fetchAll();
    $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
    $stmtCount->execute([$challengeId]);
    $completedCount = (int) $stmtCount->fetchColumn();
    $lessonIndex = $completedCount - 1;
    if ($lessonIndex >= 0 && isset($lessons[$lessonIndex])) {
        $lessonId = (int) $lessons[$lessonIndex]['id'];
        $pdo->prepare('INSERT IGNORE INTO lesson_unlocks (challenge_id, lesson_id, unlocked_at_utc) VALUES (?, ?, ?)')
            ->execute([$challengeId, $lessonId, $nowUtc]);
    }

    // Challenge completion + totals
    $stmt = $pdo->prepare('SELECT SUM(usd_value) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
    $stmt->execute([$challengeId]);
    $usdCompleted = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT usd_goal FROM challenges WHERE id = ?');
    $stmt->execute([$challengeId]);
    $rowGoal = $stmt->fetch();
    $usdGoal = $rowGoal ? (int) $rowGoal['usd_goal'] : 0;
    $progressPct = $usdGoal > 0 ? $usdCompleted / $usdGoal : 0;
    $stage = progressToStage($progressPct, $config['STAGE_THRESHOLDS']);

    $status = $progressPct >= 1 ? 'completed' : 'active';
    if ($progressPct >= 1) {
        $pdo->prepare('UPDATE challenges SET status = ? WHERE id = ?')->execute(['completed', $challengeId]);
    }

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(sol_amount), 0) FROM tiles WHERE challenge_id = ? AND is_completed = 1');
    $stmt->execute([$challengeId]);
    $totalSolSaved = (float) $stmt->fetchColumn();

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Failed to complete tile: ' . $e->getMessage()]);
    exit;
}

$explorerBase = (string) ($config['SOLANA_EXPLORER_BASE_URL'] ?? 'https://explorer.solana.com/tx/');
$explorerUrl = rtrim($explorerBase, '/') . '/' . $txSignature;

echo json_encode([
    'success' => true,
    'tile_id' => $tileId,
    'tx_signature' => $txSignature,
    'explorer_url' => $explorerUrl,
    'sol_amount' => (float) $solAmountStr,
    'lamports_actual' => $actualLamports,
    'lamports_expected' => $lamportsExpected,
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

