<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['user_id'])) {
  header('Location: index.php');
  exit;
}
$pageTitle = 'Dashboard – BookNoy';
$config = require __DIR__ . '/config/config.php';
$rpcUrl = $config['SOLANA_RPC_URL'] ?? 'https://api.mainnet-beta.solana.com';
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <!-- Solana web3 (for Verified Mode transfers). Safe as global `solanaWeb3`. -->
  <script src="https://unpkg.com/@solana/web3.js@1.95.2/lib/index.iife.min.js"></script>
  <script>
    window.BOOKNOY_RPC = <?= json_encode($rpcUrl) ?>;
    window.BOOKNOY_EXPLORER = <?= json_encode($config['SOLANA_EXPLORER_BASE_URL'] ?? 'https://explorer.solana.com/tx/') ?>;
    tailwind.config = {
      theme: { extend: {
        fontFamily: { sans: ['Outfit', 'system-ui', 'sans-serif'] },
        colors: {
          brand: { gold: '#F6D34A', goldDeep: '#D9A11D', lime: '#8DEB3B', green: '#2FBF4A', forest: '#0B5B2B', night: '#05351A' },
          ui: { cream: '#FFF7E6', card: '#F4F0E6', border: '#E6D7B8', ink: '#0F172A' },
          wood: { light: '#D1A06A', mid: '#A56A3A', dark: '#6A3E22' }
        }
      }}
    };
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700&display=swap" rel="stylesheet">
  <link href="assets/theme.css" rel="stylesheet">
  <link href="assets/booknoy.css" rel="stylesheet">
</head>
<body class="bn-page font-sans text-ui-ink antialiased">
  <main class="max-w-lg mx-auto px-4 py-4 pb-28">
    <header class="flex items-center justify-between mb-4">
      <a href="index.php" class="bn-link"><img src="assets/images/logo-booknoy.png" alt="BookNoy" class="h-8 w-auto object-contain" /></a>
      <div class="relative">
        <button id="wallet-menu-btn" type="button" class="flex items-center gap-1 px-2 py-1 rounded-full bg-ui-card text-xs text-ui-ink/80 border border-ui-border hover:bg-ui-cream">
          <span id="wallet-short" class="font-mono"></span>
          <span aria-hidden="true" class="text-[10px]">▾</span>
        </button>
        <div id="wallet-menu" class="hidden absolute right-0 mt-2 w-48 bn-card rounded-2xl p-3 shadow-lg border border-ui-border bg-ui-card z-20">
          <p class="text-[11px] text-ui-ink/60 mb-1">Connected wallet</p>
          <p id="wallet-menu-address" class="text-[11px] font-mono break-all mb-2"></p>
          <button id="btn-disconnect-wallet" type="button" class="w-full text-left text-xs font-semibold text-red-600 hover:text-red-700">
            Disconnect wallet
          </button>
        </div>
      </div>
    </header>

    <!-- BookNoy card: level icon (1–12) + rank title -->
    <section id="booknoy-card" class="bn-card rounded-2xl p-4 mb-6 border-2 border-ui-border">
      <div class="flex items-center gap-4">
        <div id="booknoy-icon" class="w-20 h-20 rounded-xl overflow-hidden flex-shrink-0 bg-ui-cream border-2 border-ui-border flex items-center justify-center">
          <img id="booknoy-card-level" src="assets/images/level/level_1.png" alt="Level 1" class="w-full h-full object-contain" />
        </div>
        <div class="min-w-0 flex-1">
          <div class="flex items-center gap-2 flex-wrap">
            <p id="booknoy-rank-title" class="font-bold text-brand-forest">Pocket Saver</p>
            <span id="booknoy-stage" class="bn-badge">Stage 1</span>
            <span class="bn-mood-dot" aria-hidden="true"></span>
          </div>
          <p id="booknoy-mood" class="text-sm text-ui-ink/90 mt-0.5">Ready to save!</p>
          <div class="bn-progress-track mt-2">
            <div id="booknoy-progress-bar" class="bn-progress-fill" style="width: 0%"></div>
          </div>
        </div>
      </div>
    </section>

    <!-- BookNoy progress sprite (large) + wooden chest side by side -->
    <section class="flex flex-col sm:flex-row items-center justify-center gap-4 sm:gap-6 mb-6">
      <div class="flex-shrink-0 w-40 h-40 sm:w-52 sm:h-52 md:w-60 md:h-60 rounded-2xl overflow-hidden flex items-center justify-center" aria-hidden="true">
        <img id="booknoy-hero-sprite" src="assets/images/booknoy_sprite/bkny_sprite1.png" alt="BookNoy progress" class="w-full h-full object-contain" data-sprite-base="assets/images/booknoy_sprite/bkny_sprite" />
      </div>
      <div class="flex-shrink-0">
        <button id="open-wooden-box" type="button" class="bn-wooden-chest-btn sticky bottom-20 z-10" aria-label="Open Wooden Box">
          <img id="wooden-chest-img" src="assets/images/wooden-close.png" alt="Wooden box" class="bn-chest-single w-48 sm:w-60 h-auto object-contain" width="240" height="160" data-src-closed="assets/images/wooden-close.png" data-src-open="assets/images/wooden-open.png" />
        </button>
      </div>
    </section>

    <!-- Stats -->
    <section class="grid grid-cols-2 gap-3 mb-6">
      <div class="bn-card rounded-2xl p-4">
        <p class="text-xs text-ui-ink/70 uppercase tracking-wide">Total saved (SOL)</p>
        <p id="total-sol" class="text-xl font-bold text-brand-forest mt-1">0</p>
        <p class="text-xs text-ui-ink/50 mt-0.5">From completed tiles</p>
      </div>
      <div class="bn-card rounded-2xl p-4">
        <p class="text-xs text-ui-ink/70 uppercase tracking-wide">Wallet balance (SOL)</p>
        <p id="wallet-balance-sol" class="text-xl font-bold text-brand-forest mt-1">—</p>
        <p class="text-xs text-ui-ink/50 mt-0.5">Phantom wallet</p>
      </div>
      <div class="bn-card rounded-2xl p-4">
        <p class="text-xs text-ui-ink/70 uppercase tracking-wide">Tiles done</p>
        <p id="tiles-count" class="text-xl font-bold text-brand-forest mt-1">0</p>
      </div>
      <div class="bn-card rounded-2xl p-4 flex flex-col">
        <p class="text-xs text-ui-ink/70 uppercase tracking-wide mb-2">Buy SOL</p>
        <a id="btn-buy-sol" href="https://phantom.app/ul/v1/fungible" target="_blank" rel="noopener noreferrer" class="bn-btn-primary inline-flex items-center justify-center gap-2 py-2 text-sm">Buy SOL in Phantom</a>
      </div>
      <div class="col-span-2 bn-card rounded-2xl p-4">
        <p class="text-xs text-ui-ink/70 uppercase tracking-wide">USD progress</p>
        <p id="usd-progress" class="text-lg font-semibold text-brand-forest mt-1">$0 / $0</p>
        <div class="bn-progress-track mt-2">
          <div id="usd-progress-bar" class="bn-progress-fill" style="width: 0%"></div>
        </div>
      </div>
    </section>

    <!-- Reality check: saved vs wallet mismatch (hidden when wallet is nearly the same) -->
    <div id="savings-reality-msg" class="hidden w-full bn-card rounded-2xl p-4 border-l-4 border-amber-500/80 bg-amber-50/50 mb-6">
      <p id="savings-reality-text" class="text-sm text-ui-ink font-medium"></p>
      <a id="savings-reality-cta" href="https://phantom.app/ul/v1/fungible" target="_blank" rel="noopener noreferrer" class="inline-block mt-2 text-sm font-semibold text-brand-forest hover:underline">Buy SOL in Phantom →</a>
    </div>

    <!-- Enter Arena CTA -->
    <section class="mb-6">
      <a
        id="enter-arena-btn"
        href="arena.php"
        class="w-full bn-btn-primary flex items-center justify-center gap-2 py-3 text-base no-underline"
      >
        <span class="inline-flex h-5 w-5 rounded-full bg-brand-forest text-ui-cream items-center justify-center text-xs font-bold shadow-sm">
          VS
        </span>
        <span>Enter Arena</span>
      </a>
      <p class="mt-1 text-[11px] text-ui-ink/60 text-center">
        Step into the Wooden Box arena and take on today’s savings tile.
      </p>
    </section>

    <!-- Lesson of the day – scroll card -->
    <section class="bn-scroll-card mb-6">
      <h2 class="font-semibold text-brand-forest mb-2">Lesson of the day</h2>
      <div id="lesson-content">
        <p id="lesson-title" class="font-medium text-ui-ink hidden"></p>
        <p id="lesson-body" class="text-sm text-ui-ink/90 mt-1 hidden"></p>
        <p id="lesson-locked" class="text-sm text-ui-ink/60 italic">Complete a tile to unlock the next lesson.</p>
      </div>
    </section>

    <!-- Wallet history from Solana (transparent: on-chain for this address) -->
    <section class="bn-card rounded-2xl p-4">
      <h2 class="font-semibold text-brand-forest mb-2">Latest wallet activity</h2>
      <p class="text-xs text-ui-ink/60 mb-2">On-chain history for your connected address.</p>
      <ul id="history-list" class="text-sm">
        <li class="bn-receipt-row text-ui-ink/60">Loading…</li>
      </ul>
    </section>
  </main>

  <!-- Wooden Box modal: closed chest → open chest, then tiles -->
  <div id="wooden-box-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-brand-night/60 backdrop-blur-sm" aria-hidden="true" aria-modal="true" role="dialog" aria-labelledby="wooden-box-title">
    <div class="bn-modal bn-modal-wood w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden" role="document">
      <!-- Header: BookNoy status pill + close -->
      <div class="bn-modal-box-header flex items-center justify-between flex-shrink-0">
        <div class="flex items-center gap-2 flex-wrap">
          <h2 id="wooden-box-title" class="font-bold text-ui-cream">Wooden Box</h2>
          <span id="modal-status-pill" class="bn-status-pill text-ui-cream border-ui-cream/40 bg-brand-night/40">Stage 1 · $0 / $0</span>
            <span id="realism-verified-badge" class="hidden bn-verified-badge">Verified</span>
        </div>
        <button id="close-wooden-box" type="button" class="text-ui-cream hover:opacity-80 text-2xl leading-none transition active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-ui-cream rounded p-1" aria-label="Close">&times;</button>
      </div>

      <!-- Chest visual: closed then animates to open -->
      <div id="box-chest-wrap" class="flex-shrink-0 flex justify-center py-3 bg-wood-dark/30 border-b-2 border-wood-dark">
        <img id="box-chest-img" src="assets/images/wooden-close.png" alt="" class="bn-chest-in-modal transition-all duration-500" width="160" height="106" data-src-closed="assets/images/wooden-close.png" data-src-open="assets/images/wooden-open.png" />
      </div>

      <!-- Price row -->
      <div id="modal-price-row" class="flex-shrink-0 px-4 py-2 bg-ui-card border-b border-ui-border flex flex-wrap items-center justify-between gap-2">
        <span id="sol-price-text" class="text-sm font-medium text-ui-ink">SOL price: —</span>
        <span id="price-updated" class="text-xs text-ui-ink/60" title="Est. SOL updates with market price.">—</span>
      </div>

      <!-- Finance Realism Mode toggle -->
      <div id="realism-toggle-row" class="flex-shrink-0 px-4 py-3 bg-ui-card border-b border-ui-border flex items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="text-sm font-semibold text-ui-ink">Verified Mode</p>
          <p class="text-xs text-ui-ink/60" id="realism-toggle-help" title="When ON, tiles only complete after an on-chain SOL transfer to your Savings Address.">
            Requires proof of SOL transfer to your Savings Address.
          </p>
        </div>
        <label class="bn-switch">
          <input id="realism-toggle" type="checkbox" />
          <span class="bn-switch-track" aria-hidden="true"></span>
        </label>
      </div>

      <!-- Error banner (price unavailable) -->
      <div id="modal-price-error" class="hidden flex-shrink-0 mx-4 mt-2 p-3 rounded-lg bg-red-100 border border-red-300 text-red-800 text-sm" role="alert">
        <p id="modal-error-text">Something went wrong. Try again.</p>
        <div class="mt-2 flex flex-wrap gap-2">
          <button id="modal-try-again" type="button" class="bn-btn-secondary px-3 py-1.5 text-xs">Try again</button>
          <a id="modal-buy-sol-in-modal" href="https://phantom.app/ul/v1/fungible" target="_blank" rel="noopener noreferrer" class="hidden bn-btn-primary px-3 py-1.5 text-xs">Buy SOL in Phantom</a>
        </div>
      </div>

      <!-- Verified flow: stepper + success -->
      <div id="verify-stepper" class="hidden flex-shrink-0 mx-4 mt-2 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-ui-ink text-sm">
        <p id="verify-stepper-title" class="font-semibold text-brand-forest mb-2">Saving (Verified)…</p>
        <ol class="bn-stepper" aria-label="Verified save progress">
          <li id="step-1" class="bn-step">Preparing transaction…</li>
          <li id="step-2" class="bn-step">Approve in Phantom…</li>
          <li id="step-3" class="bn-step">Confirming on-chain…</li>
          <li id="step-4" class="bn-step">Saved! Tile completed.</li>
        </ol>
      </div>
      <div id="verify-success" class="hidden flex-shrink-0 mx-4 mt-2 p-3 rounded-lg bg-lime-50 border border-lime-200 text-ui-ink text-sm">
        <p class="font-semibold text-brand-forest">Saved (Verified)!</p>
        <p class="text-xs text-ui-ink/70 mt-1">Your transfer is confirmed on-chain.</p>
        <a id="verify-success-link" href="#" target="_blank" rel="noopener" class="bn-link text-xs mt-2 inline-block">View transaction →</a>
      </div>

      <!-- Tiles area: scrollable -->
      <div id="tiles-scroll-area" class="flex-1 overflow-y-auto min-h-0 p-4">
        <p id="tiles-loading" class="text-ui-ink/70 flex items-center gap-2">
          <span class="bn-spinner w-5 h-5 border-2 border-brand-lime border-t-transparent rounded-full"></span>
          Loading tiles…
        </p>
        <!-- Skeleton grid (shown while loading) -->
        <div id="tiles-skeleton" class="grid grid-cols-2 md:grid-cols-4 gap-3 hidden">
          <!-- filled by JS -->
        </div>
        <div id="tiles-grid" class="grid grid-cols-2 md:grid-cols-4 gap-3 hidden"></div>
        <p id="tiles-microcopy" class="text-xs text-ui-ink/60 mt-3 hidden">Buy SOL in Phantom when you’re ready (Stripe, Apple Pay, etc.). Open the Wooden Box and tap a tile to mark it complete.</p>
        <p id="tiles-tooltip" class="text-xs text-ui-ink/50 mt-1 hidden" title="Your connected wallet is your only address. Mark a tile when you've bought that amount in Phantom.">Est. SOL updates with market price.</p>
      </div>

      <!-- Sticky bottom: filters + Close -->
      <div class="flex-shrink-0 p-4 bg-ui-card border-t-2 border-ui-border flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Filter by amount">
          <button type="button" data-filter="all" class="bn-filter-chip active">All</button>
          <button type="button" data-filter="5" class="bn-filter-chip">$5</button>
          <button type="button" data-filter="10" class="bn-filter-chip">$10</button>
          <button type="button" data-filter="15" class="bn-filter-chip">$15</button>
          <button type="button" data-filter="20" class="bn-filter-chip">$20</button>
          <button type="button" data-filter="50" class="bn-filter-chip">$50</button>
        </div>
        <button id="modal-close-btn" type="button" class="bn-btn-secondary px-4 py-2">Close</button>
      </div>
    </div>
  </div>

  <script type="module" src="assets/app.js"></script>
  <script type="module">
    import { initDashboard } from './assets/app.js';
    initDashboard();
  </script>
  <script>
    (function() {
      var btn = document.getElementById('open-wooden-box');
      var img = document.getElementById('wooden-chest-img');
      if (!btn || !img) return;
      var closed = img.getAttribute('data-src-closed') || 'assets/images/wooden-close.png';
      var open = img.getAttribute('data-src-open') || 'assets/images/wooden-open.png';
      btn.addEventListener('mouseenter', function() { img.src = open; });
      btn.addEventListener('mouseleave', function() { img.src = closed; });
    })();
  </script>
</body>
</html>
