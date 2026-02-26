<?php
/**
 * BookNoy – Config
 *
 * SETUP (shared hosting / cPanel):
 * 1. Create a MySQL database and user in cPanel → MySQL Databases.
 * 2. Import sql/schema.sql via phpMyAdmin or: mysql -u USER -p DATABASE < sql/schema.sql
 * 3. Copy this file to config.local.php (or set env) and set:
 *    - DB_HOST (often 'localhost')
 *    - DB_NAME, DB_USER, DB_PASS
 * 4. Set SOLANA_RPC_URL to a public RPC (e.g. https://api.mainnet-beta.solana.com) or your own.
 * 5. Ensure PHP 8+, PDO MySQL, and cURL are enabled. Use HTTPS in production.
 *
 * Optional: config.local.php (same dir) returning an array that overrides keys below.
 * Do not commit config.local.php if it contains secrets.
 */

declare(strict_types=1);

$base = [
    'DB_HOST'     => 'localhost',
    'DB_NAME'     => 'booknoy_4dw_scapfu',
    'DB_USER'     => 'root',
    'DB_PASS'     => 'cL0Efi5Cajee!',
    'DB_CHARSET'  => 'utf8mb4',

    //'SOLANA_RPC_URL' => 'https://api.mainnet-beta.solana.com',
    'SOLANA_RPC_URL' => 'https://api.devnet.solana.com',

    'ALLOWED_GOALS' => [1500, 2000, 3000, 5000],

    'TILE_ALLOWED_VALUES' => [50, 20, 15, 10, 5],

    'RATE_LIMIT_TILE_SECONDS' => 3,

    // Hours to wait between marking tiles complete (24 = one per day). Set to 0 in config.local.php to test.
    'TILE_COOLDOWN_HOURS' => 0,

    // Finance Realism Mode (Verified)
    // - Tolerance is only for tiny rounding/parse differences; keep small.
    // - Confirmation level controls how "final" a tx must be before a tile can complete.
    'REALISM_TOLERANCE_LAMPORTS' => 5000,
    'REALISM_CONFIRMATION_LEVEL' => 'confirmed', // 'confirmed' | 'finalized'
    'SOLANA_EXPLORER_BASE_URL' => 'https://explorer.solana.com/tx/',

    'STAGE_THRESHOLDS' => [
        1  => [0,    0.05],
        2  => [0.06, 0.12],
        3  => [0.13, 0.20],
        4  => [0.21, 0.30],
        5  => [0.31, 0.40],
        6  => [0.41, 0.50],
        7  => [0.51, 0.65],
        8  => [0.66, 0.80],
        9  => [0.81, 0.99],
        10 => [1.0,  1.0],
    ],

    'PRICE_SANITY_MIN' => 1.0,
    'PRICE_SANITY_MAX' => 1000.0,
];

$localPath = __DIR__ . '/config.local.php';
if (is_file($localPath)) {
    $local = require $localPath;
    $base = array_merge($base, $local);
}

return $base;
