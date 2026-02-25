<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['user_id'])) {
  header('Location: index.php');
  exit;
}
$pageTitle = 'Set up your challenge – BookNoy';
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
    <div class="text-center mb-6">
      <a href="dashboard.php" class="bn-link text-sm">← Dashboard</a>
      <a href="index.php" class="block mt-2 mb-2"><img src="assets/images/logo-booknoy.png" alt="BookNoy" class="h-10 w-auto mx-auto object-contain" /></a>
      <h1 class="text-2xl font-bold text-brand-forest mt-2">Create your challenge</h1>
      <p class="text-ui-ink/80 text-sm">Choose a savings goal. Tiles ($5 / $10 / $15 / $20 / $50) will be generated to match it.</p>
    </div>

    <script>
      window.BOOKNOY_WALLET = <?= json_encode($_SESSION['wallet_address'] ?? '') ?>;
    </script>
    <form id="onboarding-form" class="space-y-6">
      <div class="bn-card rounded-2xl p-5">
        <label for="goal" class="block font-medium text-brand-forest mb-2">Savings goal (USD)</label>
        <select id="goal" name="goal" class="bn-input" required>
          <option value="1500">$1,500</option>
          <option value="2000">$2,000</option>
          <option value="3000">$3,000</option>
          <option value="5000">$5,000</option>
        </select>
      </div>
      <div class="bn-card rounded-2xl p-5">
        <label for="savings_address" class="block font-medium text-brand-forest mb-2">Savings Address</label>
        <p class="text-xs text-ui-ink/70 mb-2">By default we use your connected wallet. Change it only if you want to send SOL to a different address you control.</p>
        <input type="text" id="savings_address" name="savings_address" placeholder="Same as connected wallet" class="bn-input font-mono text-sm">
      </div>
      <button type="submit" id="btn-generate" class="bn-btn-primary w-full py-3 px-6">
        Generate Board
      </button>
    </form>

    <div id="onboarding-error" class="bn-info-card mt-4 text-sm hidden" role="alert"></div>
  </main>

  <script type="module">
    import { initOnboarding } from './assets/app.js';
    initOnboarding();
  </script>
</body>
</html>
