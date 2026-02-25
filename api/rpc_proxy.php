<?php
declare(strict_types=1);

/**
 * Solana JSON-RPC proxy – avoids CORS when the browser calls getLatestBlockhash / confirmTransaction.
 * Only allows methods needed for tile SOL transfers.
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
    echo json_encode(['jsonrpc' => '2.0', 'error' => ['code' => -32600, 'message' => 'Method not allowed'], 'id' => null]);
    exit;
}

$config = require __DIR__ . '/../config/config.php';
$rpcUrl = $config['SOLANA_RPC_URL'] ?? 'https://api.mainnet-beta.solana.com';

$allowedMethods = ['getLatestBlockhash', 'getTransaction', 'sendRawTransaction', 'getBalance'];

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body) || empty($body['method'])) {
    http_response_code(400);
    echo json_encode(['jsonrpc' => '2.0', 'error' => ['code' => -32600, 'message' => 'Invalid request'], 'id' => $body['id'] ?? null]);
    exit;
}

$method = $body['method'];
if (!in_array($method, $allowedMethods, true)) {
    http_response_code(400);
    echo json_encode(['jsonrpc' => '2.0', 'error' => ['code' => -32601, 'message' => 'Method not allowed'], 'id' => $body['id'] ?? null]);
    exit;
}

$id = $body['id'] ?? 1;
$params = $body['params'] ?? [];

$rpcBody = json_encode([
    'jsonrpc' => '2.0',
    'id'      => $id,
    'method'  => $method,
    'params'  => $params,
]);

$ch = curl_init($rpcUrl);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $rpcBody,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
]);
$response = curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

if ($err || $response === false) {
    http_response_code(502);
    echo json_encode(['jsonrpc' => '2.0', 'error' => ['code' => -32603, 'message' => 'RPC request failed: ' . $err], 'id' => $id]);
    exit;
}

echo $response;
