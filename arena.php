<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['user_id'])) {
  header('Location: index.php');
  exit;
}
$pageTitle = 'Arena – BookNoy World';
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
          ui: { cream: '#FFF7E6', card: '#F4F0E6', border: '#E6D7B8', ink: '#0F172A' }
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
  <main class="max-w-lg mx-auto px-4 py-6 pb-28">
    <header class="flex items-center justify-between mb-6">
      <a href="dashboard.php" class="bn-link font-semibold text-brand-forest flex items-center gap-2">
        <span aria-hidden="true">←</span> Back to Dashboard
      </a>
    </header>

    <section class="bn-card rounded-2xl p-6 text-center overflow-hidden border-2 border-ui-border">
      <img
        src="assets/images/booknoyworld.png"
        alt="Booknoy World – a young adventurer with a bowl of coins in a village by the water"
        class="w-full h-auto rounded-xl object-contain mx-auto mb-6 shadow-lg"
      />
      <h1 class="text-2xl sm:text-3xl font-bold text-brand-forest mb-2">
        Booknoy World is coming Soon
      </h1>
      <p class="text-sm text-ui-ink/80 max-w-sm mx-auto">
        Step into the arena and save your way through the world. We’re building something special.
      </p>
      <a href="dashboard.php" class="inline-block mt-6 bn-btn-primary px-6 py-3">
        Back to Dashboard
      </a>
    </section>
  </main>
</body>
</html>
