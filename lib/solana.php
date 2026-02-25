<?php
declare(strict_types=1);

/**
 * Call Solana JSON-RPC from PHP.
 */
function solanaRpc(string $url, string $method, array $params = []): ?array {
    $body = json_encode([
        'jsonrpc' => '2.0',
        'id'      => (string) mt_rand(1, 99999),
        'method'  => $method,
        'params'  => $params,
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($err || $raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Verify a transfer: sender, receiver, lamports, and confirmation.
 * Returns [bool success, string? error].
 */
function verifySolanaTransfer(
    string $rpcUrl,
    string $txSignature,
    string $expectedSender,
    string $expectedReceiver,
    int $expectedLamportsMin,
    float $toleranceLamports = 0
): array {
    $res = solanaRpc($rpcUrl, 'getTransaction', [
        $txSignature,
        ['encoding' => 'json', 'maxSupportedTransactionVersion' => 0],
    ]);
    if (!$res || isset($res['error'])) {
        return [false, 'Transaction not found or RPC error'];
    }
    $tx = $res['result'] ?? null;
    if (!$tx || !isset($tx['transaction'])) {
        return [false, 'Invalid transaction response'];
    }
    $meta = $tx['meta'] ?? null;
    if (!$meta) {
        return [false, 'Missing meta'];
    }
    if (isset($meta['err']) && $meta['err'] !== null) {
        return [false, 'Transaction failed on-chain'];
    }
    $msg = $tx['transaction']['message'] ?? null;
    if (!$msg) {
        return [false, 'Missing message'];
    }
    $accountKeys = $msg['accountKeys'] ?? [];
    if (is_string($accountKeys)) {
        return [false, 'Parsed account keys not supported'];
    }
    $instructions = $msg['instructions'] ?? [];
    $innerInstructions = $meta['innerInstructions'] ?? [];
    $accountKeyStrings = [];
    foreach ($accountKeys as $k => $v) {
        $accountKeyStrings[$k] = is_array($v) ? ($v['pubkey'] ?? '') : (string) $v;
    }
    $senderIndex = null;
    $receiverIndex = null;
    $programIdIndex = array_search('11111111111111111111111111111111', $accountKeyStrings);
    if ($programIdIndex === false) {
        $programIdIndex = null;
    }
    foreach ($instructions as $ix) {
        $programIndex = $ix['programIdIndex'] ?? null;
        if ($programIndex !== null && isset($accountKeyStrings[$programIndex])
            && $accountKeyStrings[$programIndex] === '11111111111111111111111111111111') {
            $accounts = $ix['accounts'] ?? [];
            if (count($accounts) >= 2) {
                $senderIndex = $accounts[0];
                $receiverIndex = $accounts[1];
                break;
            }
        }
    }
    if ($senderIndex === null || $receiverIndex === null) {
        return [false, 'Transfer instruction not found'];
    }
    $sender = $accountKeyStrings[$senderIndex] ?? '';
    $receiver = $accountKeyStrings[$receiverIndex] ?? '';
    if ($sender !== $expectedSender) {
        return [false, 'Sender mismatch'];
    }
    if ($receiver !== $expectedReceiver) {
        return [false, 'Receiver mismatch'];
    }
    $preBalances = $meta['preBalances'] ?? [];
    $postBalances = $meta['postBalances'] ?? [];
    $receiverPost = (int) ($postBalances[$receiverIndex] ?? 0);
    $receiverPre = (int) ($preBalances[$receiverIndex] ?? 0);
    $actualLamports = $receiverPost - $receiverPre;
    if ($actualLamports < $expectedLamportsMin - (int) $toleranceLamports) {
        return [false, 'Lamports received below expected'];
    }
    return [true, null];
}

/**
 * Validate Solana base58 address format (32–44 chars typical).
 */
function isValidSolanaAddress(string $address): bool {
    if (strlen($address) < 32 || strlen($address) > 44) {
        return false;
    }
    return (bool) preg_match('/^[1-9A-HJ-NP-Za-km-z]+$/', $address);
}
