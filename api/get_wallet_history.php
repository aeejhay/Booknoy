<?php
declare(strict_types=1);

/**
 * Fetch recent wallet activity: Solana on-chain txs + tile mark/unmark log (honesty log).
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

session_start();
if (empty($_SESSION['user_id']) || empty($_SESSION['wallet_address'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

require_once __DIR__ . '/../lib/solana.php';

$config = require __DIR__ . '/../config/config.php';
$pdo = require __DIR__ . '/../config/db.php';
$rpcUrl = $config['SOLANA_RPC_URL'] ?? 'https://api.mainnet-beta.solana.com';
$walletAddress = $_SESSION['wallet_address'];
$userId = (int) $_SESSION['user_id'];
$limit = (int) ($_GET['limit'] ?? 15);
$limit = max(1, min(30, $limit));

$transactions = [];
$res = solanaRpc($rpcUrl, 'getSignaturesForAddress', [
    $walletAddress,
    ['limit' => $limit],
]);
if ($res && !isset($res['error'])) {
    $signatures = $res['result'] ?? [];
    if (is_array($signatures)) {
        $transactions = array_map(function ($sig) {
            return [
                'type' => 'tx',
                'signature' => $sig['signature'] ?? '',
                'blockTime' => isset($sig['blockTime']) ? (int) $sig['blockTime'] : null,
                'slot' => isset($sig['slot']) ? (int) $sig['slot'] : null,
                'err' => $sig['err'] ?? null,
            ];
        }, $signatures);
    }
}

$activities = [];
try {
    $stmt = $pdo->prepare('
        SELECT l.tile_id, l.usd_value, l.action, l.created_at_utc, t.tx_signature, t.sol_amount
        FROM tile_activity_log l
        LEFT JOIN tiles t ON t.id = l.tile_id
        WHERE l.user_id = ?
        ORDER BY l.created_at_utc DESC
        LIMIT 30
    ');
    $stmt->execute([$userId]);
    while ($row = $stmt->fetch()) {
        $activities[] = [
            'type' => $row['action'],
            'tile_id' => (int) $row['tile_id'],
            'usd_value' => (int) $row['usd_value'],
            'created_at_utc' => $row['created_at_utc'],
            'tx_signature' => $row['tx_signature'] ?? null,
            'sol_amount' => isset($row['sol_amount']) ? (float) $row['sol_amount'] : null,
        ];
    }
} catch (Throwable $e) {
    // Table may not exist
}

$items = [];
foreach ($transactions as $t) {
    $items[] = ['sort_ts' => $t['blockTime'] ?? 0, 'payload' => $t];
}
foreach ($activities as $a) {
    $items[] = ['sort_ts' => strtotime($a['created_at_utc'] ?? '0'), 'payload' => $a];
}
usort($items, function ($x, $y) {
    return $y['sort_ts'] - $x['sort_ts'];
});
$items = array_slice($items, 0, 30);
$items = array_map(function ($x) {
    return $x['payload'];
}, $items);

echo json_encode([
    'address' => $walletAddress,
    'items' => $items,
]);
