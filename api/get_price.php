<?php
declare(strict_types=1);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=60');

function fetchPrice(string $url, int $timeout = 8): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    return ($raw !== false) ? $raw : null;
}

function priceFromCoinGecko(): ?float {
    $raw = fetchPrice('https://api.coingecko.com/api/v3/simple/price?ids=solana&vs_currencies=usd');
    if (!$raw) return null;
    $data = json_decode($raw, true);
    return isset($data['solana']['usd']) ? (float) $data['solana']['usd'] : null;
}

function priceFromBinance(): ?float {
    $raw = fetchPrice('https://api.binance.com/api/v3/ticker/price?symbol=SOLUSDT');
    if (!$raw) return null;
    $data = json_decode($raw, true);
    return isset($data['price']) ? (float) $data['price'] : null;
}

$price = priceFromCoinGecko();
if ($price === null || $price <= 0) {
    $price = priceFromBinance();
}

if ($price === null || $price <= 0) {
    http_response_code(502);
    echo json_encode(['error' => 'Price feed unavailable', 'sol_usd' => null]);
    exit;
}

echo json_encode(['sol_usd' => $price]);
