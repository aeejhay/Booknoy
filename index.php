<?php
declare(strict_types=1);
$pageTitle = 'BookNoy – Gamified Savings on Solana';
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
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
  <main class="max-w-lg mx-auto px-4 py-8 pb-24">
    <div class="relative text-center mb-8">
      <span class="bn-status-pill absolute top-0 right-0" aria-hidden="true">
        <span class="w-2 h-2 rounded-full bg-brand-lime animate-pulse"></span>
        Ready
      </span>
      <img id="hero-sprite" src="assets/images/booknoy_sprite/bkny_sprite1.png" alt="BookNoy" class="inline-block w-32 h-32 object-contain mx-auto mb-4 cursor-pointer animate-bounce-slow" title="Hover to see BookNoy evolved" data-src-default="assets/images/booknoy_sprite/bkny_sprite1.png" data-src-hover="assets/images/booknoy_sprite/bkny_sprite12.png" />
      <img src="assets/images/logo-booknoy.png" alt="BookNoy" class="h-12 w-auto mx-auto mb-2 object-contain" />
      <h1 class="text-xl font-bold text-brand-night mt-2">
        <span class="bn-hero-gradient">Gamified savings</span> on Solana
      </h1>
      <div class="bn-hero-underline w-24 mx-auto"></div>
      <p class="text-ui-ink/80 mt-3 text-sm">Save in SOL, grow your habit.</p>
    </div>

    <section class="bn-card rounded-2xl p-5 mb-6">
      <h2 class="font-semibold text-lg text-brand-forest mb-2">How it works</h2>
      <ul class="text-ui-ink/90 space-y-2 text-sm">
        <li>• Connect your Phantom wallet</li>
        <li>• Pick a <strong>savings goal</strong> ($1,500 / $2,000 / $3,000 / $5,000) and your Savings Address</li>
        <li>• Complete wooden box tiles: each tap sends SOL to <em>your</em> savings wallet</li>
        <li>• BookNoy evolves through 10 stages as you hit your USD goal</li>
      </ul>
    </section>

    <div class="flex flex-col items-center gap-4">
      <button id="connect-phantom" type="button" class="bn-btn-primary w-full max-w-xs py-3 px-6">
        Connect Phantom
      </button>
      <p id="connect-status" class="text-sm text-ui-ink/70 hidden"></p>
    </div>

    <section class="bn-info-card mt-8 text-sm">
      <p class="font-semibold text-brand-forest">Disclaimer</p>
      <p class="mt-1">SOL and crypto prices fluctuate. BookNoy is a habit-building app, not financial advice. You keep full control of your funds in your own Savings Address. Use at your own risk.</p>
    </section>
  </main>

  <script type="module" src="assets/app.js"></script>
  <script type="module">
    import { initLanding } from './assets/app.js';
    initLanding();
  </script>
  <script>
    (function() {
      var img = document.getElementById('hero-sprite');
      if (!img) return;
      var defaultSrc = img.getAttribute('data-src-default');
      var hoverSrc = img.getAttribute('data-src-hover');
      img.addEventListener('mouseenter', function() { img.src = hoverSrc; });
      img.addEventListener('mouseleave', function() { img.src = defaultSrc; });
    })();
  </script>
</body>
</html>
