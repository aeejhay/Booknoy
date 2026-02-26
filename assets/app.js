/**
 * BookNoy – Phantom connect, Solana transfer, dashboard state.
 * Wooden Box: tiles, SOL price, Save SOL (deposit to Savings Address).
 */

const API = (() => {
  if (typeof window === 'undefined') return '/api';
  const base = window.BOOKNOY_API || document.querySelector('script[data-api-base]')?.dataset?.apiBase;
  if (base) return base.replace(/\/$/, '') + '/api';
  const path = (window.location.pathname || '').replace(/\/[^/]*$/, '');
  return path ? path + '/api' : '/api';
})();
const EXPLORER = (() => {
  if (typeof window === 'undefined') return 'https://explorer.solana.com/tx/';
  const base = window.BOOKNOY_EXPLORER || 'https://explorer.solana.com/tx/';
  return (base.endsWith('/') ? base : base + '/');
})();

function explorerTxUrl(signature) {
  if (!signature) return '';
  return EXPLORER + signature;
}

// RPC: use same-origin proxy to avoid CORS (browser "Failed to fetch" when calling Solana RPC directly)
const RPC_URL = (() => {
  if (typeof window === 'undefined') return 'https://api.mainnet-beta.solana.com';
  const apiPath = API.startsWith('/') ? API : '/' + API;
  return window.location.origin + apiPath + '/rpc_proxy.php';
})();

function api(path, options = {}) {
  const url = path.startsWith('http') ? path : `${API}${path}`;
  return fetch(url, {
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...options.headers },
    ...options,
  }).then(async (r) => {
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(data.error || r.statusText);
    return data;
  });
}

function shortAddress(addr) {
  if (!addr || addr.length < 12) return addr;
  return addr.slice(0, 4) + '…' + addr.slice(-4);
}

/** Show a playful message comparing dashboard "saved" SOL vs wallet balance. */
function updateSavingsRealityMessage(totalSavedSol, walletSol) {
  const block = document.getElementById('savings-reality-msg');
  const textEl = document.getElementById('savings-reality-text');
  if (!block || !textEl) return;

  const minSavedToShow = 0.1;
  if (totalSavedSol < minSavedToShow || walletSol == null) {
    block.classList.add('hidden');
    return;
  }

  const wallet = walletSol;
  const ratio = wallet / (totalSavedSol || 1); // safe divide

  // Case 1: wallet is much LOWER than "saved" → gentle call-out
  if (ratio < 0.6) {
    const messagesLow = [
      "You only fool yourself—you don't have savings. Buy SOL in Phantom now.",
      "That \"saved\" number is just a dream until it's in your wallet. Get SOL in Phantom.",
      "Your tiles say one thing; your wallet says another. Time to make it real—buy SOL.",
    ];
    textEl.textContent = messagesLow[Math.floor(Math.random() * messagesLow.length)];
    block.classList.remove('hidden');
    return;
  }

  // Case 2: wallet has MORE than the dashboard total → praise the user
  if (ratio > 1.1) {
    const messagesHigh = [
      "Your wallet is flexing harder than the board. Nice one—real savings live on-chain.",
      "Legend move. Your Solana balance is ahead of your tiles. Keep stacking wisely.",
      "You’re not just playing the game—you’re beating it. Wallet > dashboard, respect.",
    ];
    textEl.textContent = messagesHigh[Math.floor(Math.random() * messagesHigh.length)];
    block.classList.remove('hidden');
    return;
  }

  // Case 3: wallet and saved are close → encouragement
  const messagesEven = [
    "Nice balance—your wallet and tiles are in sync. Keep going.",
    "You’re tracking your savings honestly. Keep going and level up.",
    "Solid work. Your wallet backs up your tiles. Keep going.",
  ];
  textEl.textContent = messagesEven[Math.floor(Math.random() * messagesEven.length)];
  block.classList.remove('hidden');
}

/** Fetch SOL balance for a wallet via RPC proxy (getBalance). */
async function fetchWalletBalanceSol(walletAddress) {
  if (!walletAddress) return null;
  const res = await fetch(RPC_URL, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      jsonrpc: '2.0',
      id: 1,
      method: 'getBalance',
      params: [walletAddress],
    }),
  }).catch(() => null);
  if (!res?.ok) return null;
  const data = await res.json().catch(() => ({}));
  const lamports = data?.result?.value ?? null;
  if (lamports === null) return null;
  return lamports / 1e9;
}

/** SOL/USD: try our API first, then CoinGecko (client). Cache result. */
let _priceCache = { value: null, ts: 0 };
const PRICE_CACHE_MS = 60 * 1000;

async function getSolPrice(forceRefresh = false) {
  if (!forceRefresh && _priceCache.value != null && Date.now() - _priceCache.ts < PRICE_CACHE_MS) {
    return _priceCache.value;
  }
  try {
    const r = await fetch(`${API}/get_price.php`, { credentials: 'same-origin' });
    const data = await r.json().catch(() => ({}));
    if (!data.error && data.sol_usd != null && data.sol_usd > 0) {
      _priceCache = { value: data.sol_usd, ts: Date.now() };
      return _priceCache.value;
    }
  } catch (_) {}
  try {
    const r = await fetch('https://api.coingecko.com/api/v3/simple/price?ids=solana&vs_currencies=usd');
    const data = await r.json();
    if (data?.solana?.usd) {
      _priceCache = { value: data.solana.usd, ts: Date.now() };
      return _priceCache.value;
    }
  } catch (_) {}
  throw new Error('Could not load SOL price. Check your connection and try again.');
}

function getPriceCacheTime() {
  return _priceCache.ts;
}

/** Phantom provider */
function getPhantom() {
  const p = window.solana;
  if (!p?.isPhantom) throw new Error('Phantom not installed');
  return p;
}

/** Landing: Connect Phantom and login */
export function initLanding() {
  const btn = document.getElementById('connect-phantom');
  const status = document.getElementById('connect-status');
  if (!btn) return;

  btn.addEventListener('click', async () => {
    try {
      const phantom = getPhantom();
      const resp = await phantom.connect();
      const wallet = resp.publicKey?.toString() || phantom.publicKey?.toString();
      if (!wallet) throw new Error('No wallet address');
      status.textContent = 'Logging in…';
      status.classList.remove('hidden');
      await api('/login.php', {
        method: 'POST',
        body: JSON.stringify({ wallet_address: wallet }),
      });
      status.textContent = 'Redirecting…';
      const state = await api('/get_state.php');
      if (state.challenge) window.location.href = 'dashboard.php';
      else window.location.href = 'onboarding.php';
    } catch (e) {
      status.textContent = e.message || 'Connection failed';
      status.classList.remove('hidden');
    }
  });
}

/** Onboarding: create challenge */
export function initOnboarding() {
  const form = document.getElementById('onboarding-form');
  const errEl = document.getElementById('onboarding-error');
  if (!form) return;

  const savingsInput = document.getElementById('savings_address');
  if (savingsInput && window.BOOKNOY_WALLET) {
    savingsInput.value = window.BOOKNOY_WALLET;
    savingsInput.placeholder = window.BOOKNOY_WALLET.slice(0, 8) + '…' + window.BOOKNOY_WALLET.slice(-8);
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errEl.classList.add('hidden');
    const goal = parseInt(document.getElementById('goal').value, 10);
    const savings_address = (document.getElementById('savings_address').value.trim() || window.BOOKNOY_WALLET || '').trim();
    if (!savings_address) {
      errEl.textContent = 'Savings address is required.';
      errEl.classList.remove('hidden');
      return;
    }
    try {
      await api('/create_challenge.php', {
        method: 'POST',
        body: JSON.stringify({ goal, savings_address }),
      });
      window.location.href = 'dashboard.php';
    } catch (e) {
      errEl.textContent = e.message || 'Failed to create challenge';
      errEl.classList.remove('hidden');
    }
  });
}

/** UI state machine: idle | opening_box | ready | tx_pending(tile_id) | success(tile_id) | error(tile_id, message) */
let boxState = 'idle';
let boxStateData = null;

function setBoxState(state, data = null) {
  boxState = state;
  boxStateData = data;
}

function getBoxState() {
  return { state: boxState, data: boxStateData };
}

/** Explosive burst + pop when tile is marked complete (wooden box). */
function fireConfetti() {
  const wrap = document.createElement('div');
  wrap.className = 'bn-confetti-wrap';
  wrap.setAttribute('aria-hidden', 'true');

  const colors = ['#8DEB3B', '#F6D34A', '#2FBF4A', '#0B5B2B', '#D9A11D'];
  const particleCount = 28;
  const spread = 220;

  for (let i = 0; i < particleCount; i++) {
    const dot = document.createElement('span');
    dot.className = 'bn-confetti-burst-dot';
    const angle = (i / particleCount) * 2 * Math.PI + Math.random() * 0.5;
    const dist = spread * (0.7 + Math.random() * 0.6);
    const tx = Math.cos(angle) * dist;
    const ty = Math.sin(angle) * dist;
    dot.style.setProperty('--tx', tx + 'px');
    dot.style.setProperty('--ty', ty + 'px');
    dot.style.setProperty('--delay', (i * 0.01) + 's');
    dot.style.background = colors[i % colors.length];
    wrap.appendChild(dot);
  }

  const pop = document.createElement('div');
  pop.className = 'bn-confetti-pop';
  wrap.appendChild(pop);

  document.body.appendChild(wrap);
  setTimeout(() => wrap.remove(), 1800);
}

/** Dashboard: state, wooden box modal, tile completion (Save SOL) */
export async function initDashboard() {
  const walletShort = document.getElementById('wallet-short');
  const walletMenuBtn = document.getElementById('wallet-menu-btn');
  const walletMenu = document.getElementById('wallet-menu');
  const walletMenuAddress = document.getElementById('wallet-menu-address');
  const disconnectWalletBtn = document.getElementById('btn-disconnect-wallet');
  const openBoxBtn = document.getElementById('open-wooden-box');
  const modal = document.getElementById('wooden-box-modal');
  const closeBoxBtn = document.getElementById('close-wooden-box');
  const modalCloseBtn = document.getElementById('modal-close-btn');
  const tilesGrid = document.getElementById('tiles-grid');
  const tilesLoading = document.getElementById('tiles-loading');
  const tilesSkeleton = document.getElementById('tiles-skeleton');
  const solPriceText = document.getElementById('sol-price-text');
  const priceUpdated = document.getElementById('price-updated');
  const modalPriceError = document.getElementById('modal-price-error');
  const modalStatusPill = document.getElementById('modal-status-pill');
  const boxChestImg = document.getElementById('box-chest-img');
  const tilesMicrocopy = document.getElementById('tiles-microcopy');
  const tilesTooltip = document.getElementById('tiles-tooltip');
  const realismToggle = document.getElementById('realism-toggle');
  const realismBadge = document.getElementById('realism-verified-badge');
  const verifyStepper = document.getElementById('verify-stepper');
  const verifyStepperTitle = document.getElementById('verify-stepper-title');
  const verifySuccess = document.getElementById('verify-success');
  const verifySuccessLink = document.getElementById('verify-success-link');
  const modalErrorBanner = document.getElementById('modal-price-error');
  const modalErrorText = document.getElementById('modal-error-text');
  const modalTryAgain = document.getElementById('modal-try-again');
  const modalBuySol = document.getElementById('modal-buy-sol-in-modal');

  let state = null;
  let solPrice = null;
  let currentFilter = 'all';
  let recommendedTileId = null;
  let lastFailedTileId = null;

  if (walletMenuBtn && walletMenu) {
    const toggleMenu = (e) => {
      e.preventDefault();
      e.stopPropagation();
      walletMenu.classList.toggle('hidden');
    };
    walletMenuBtn.addEventListener('click', toggleMenu);
    walletMenuBtn.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') toggleMenu(e);
    });
  }

  if (disconnectWalletBtn) {
    disconnectWalletBtn.addEventListener('click', async (e) => {
      e.preventDefault();
      disconnectWalletBtn.disabled = true;
      disconnectWalletBtn.textContent = 'Disconnecting…';
      try {
        await api('/logout.php', { method: 'POST' });
      } catch (err) {
        // ignore; we'll still send them home
      }
      window.location.href = 'index.php';
    });
  }

  async function loadState() {
    state = await api('/get_state.php');
    if (!state.challenge) {
      window.location.href = 'onboarding.php';
      return;
    }
    syncRealismModeUI();
    return state;
  }

  function isVerifiedMode() {
    return (state?.challenge?.realism_mode ?? 0) === 1;
  }

  function syncRealismModeUI() {
    const enabled = isVerifiedMode();
    if (realismToggle) {
      realismToggle.checked = enabled;
      realismToggle.disabled = getBoxState().state === 'tx_pending';
    }
    if (realismBadge) {
      realismBadge.classList.toggle('hidden', !enabled);
    }
    if (tilesMicrocopy) {
      tilesMicrocopy.classList.remove('hidden');
      tilesMicrocopy.textContent = enabled
        ? 'Verified Mode is ON. Tap a tile to send SOL to your Savings Address. Tile completes only after on-chain confirmation.'
        : 'Buy SOL in Phantom (your connected wallet). Tap a tile to mark it complete. One tile per day.';
    }
    if (tilesTooltip) {
      tilesTooltip.classList.remove('hidden');
      tilesTooltip.setAttribute(
        'title',
        enabled
          ? 'Verified Mode: this will create a real on-chain SOL transfer to your Savings Address.'
          : 'Your connected wallet is your only address. Mark a tile when you\'ve bought that amount in Phantom.'
      );
    }
  }

  function hideVerifiedUI() {
    if (verifyStepper) verifyStepper.classList.add('hidden');
    if (verifySuccess) verifySuccess.classList.add('hidden');
  }

  function setStepperStep(n) {
    for (let i = 1; i <= 4; i++) {
      const el = document.getElementById('step-' + i);
      if (!el) continue;
      el.classList.toggle('active', i === n);
      el.classList.toggle('done', i < n);
    }
  }

  function showError(message, { showBuySol = false } = {}) {
    if (!modalErrorBanner || !modalErrorText) return;
    modalErrorText.textContent = message || 'Something went wrong. Try again.';
    modalErrorBanner.classList.remove('hidden');
    if (modalBuySol) modalBuySol.classList.toggle('hidden', !showBuySol);
  }

  function hideError() {
    if (!modalErrorBanner) return;
    modalErrorBanner.classList.add('hidden');
  }

  function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
  }

  let _web3 = null;
  async function getWeb3() {
    if (typeof window !== 'undefined' && window.solanaWeb3) return window.solanaWeb3;
    if (_web3) return _web3;
    _web3 = await import('https://esm.sh/@solana/web3.js@1.95.2?bundle');
    return _web3;
  }

  async function rpc(method, params) {
    const res = await fetch(RPC_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ jsonrpc: '2.0', id: 1, method, params }),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data?.error) {
      throw new Error(data?.error?.message || 'RPC error');
    }
    return data.result;
  }

  async function getLatestBlockhash() {
    const result = await rpc('getLatestBlockhash', [{ commitment: 'confirmed' }]);
    return result?.value || result;
  }

  /** Level rank titles (1–12) for the BookNoy card. */
  const BOOKNOY_RANK_TITLES = [
    'Pocket Saver',    // 1
    'Coin Starter',   // 2
    'Barya Builder',  // 3
    'Streak Saver',   // 4
    'Budget Scout',   // 5
    'Vault Rookie',   // 6
    'Treasure Keeper',// 7
    'Gold Grinder',   // 8
    'Jungle Banker',  // 9
    'Chest Guardian', // 10
    'Wealth Warden',  // 11
    'BookNoy Legend', // 12
  ];

  /** Progress (0–1) → stage/level 1–12. Single source: stage badge, level image (level_N.png), and hero sprite (bkny_spriteN.png) all use this so they stay in sync. */
  function progressToLevel(progressPct) {
    return Math.min(12, Math.max(1, Math.ceil((progressPct ?? 0) * 12)));
  }

  /** Update hero sprite (large image beside chest) by progress. */
  function updateBooknoySprite(progressPct) {
    const n = progressToLevel(progressPct);
    const src = 'assets/images/booknoy_sprite/bkny_sprite' + n + '.png';
    const hero = document.getElementById('booknoy-hero-sprite');
    if (hero) hero.src = src;
  }

  /** Update BookNoy card: level icon (1–12) and rank title. Uses assets/images/level/level_1.png … level_12.png. */
  function updateBooknoyCard(progressPct) {
    const level = progressToLevel(progressPct);
    const levelImg = document.getElementById('booknoy-card-level');
    const rankTitle = document.getElementById('booknoy-rank-title');
    if (levelImg) {
      levelImg.alt = 'Level ' + level;
      levelImg.src = 'assets/images/level/level_' + level + '.png';
    }
    if (rankTitle) rankTitle.textContent = BOOKNOY_RANK_TITLES[level - 1] || BOOKNOY_RANK_TITLES[0];
  }

  function renderDashboard() {
    if (!state?.challenge) return;
    const p = state.progress || {};
    document.getElementById('total-sol').textContent = (p.total_sol_saved ?? 0).toFixed(4);
    const totalTiles = state.tiles?.length ?? 0;
    document.getElementById('tiles-count').textContent = (p.tiles_completed_count ?? 0) + ' / ' + totalTiles;
    const walletEl = document.getElementById('wallet-balance-sol');
    const totalSavedSol = p.total_sol_saved ?? 0;
    if (walletEl && state.wallet_address) {
      walletEl.textContent = '…';
      fetchWalletBalanceSol(state.wallet_address).then((sol) => {
        walletEl.textContent = sol != null ? sol.toFixed(4) : '—';
        updateSavingsRealityMessage(totalSavedSol, sol);
      }).catch(() => {
        walletEl.textContent = '—';
        updateSavingsRealityMessage(totalSavedSol, null);
      });
    } else {
      if (walletEl) walletEl.textContent = '—';
      updateSavingsRealityMessage(totalSavedSol, null);
    }
    document.getElementById('usd-progress').textContent =
      `$${(p.usd_completed ?? 0).toLocaleString()} / $${(p.usd_goal ?? 0).toLocaleString()}`;
    const pct = (p.progress_pct ?? 0) * 100;
    document.getElementById('usd-progress-bar').style.width = pct + '%';
    document.getElementById('booknoy-progress-bar').style.width = pct + '%';
    const progressPct = p.progress_pct ?? 0;
    const stage = progressToLevel(progressPct);
    updateBooknoySprite(progressPct);
    updateBooknoyCard(progressPct);
    document.getElementById('booknoy-stage').textContent = 'Stage ' + stage;
    const moods = [
      'Ready to save!', 'Getting started', 'Building up', 'On a roll', 'Halfway there',
      'Strong progress', 'Almost there', 'So close!', 'One more push!', 'Goal reached!',
      'Wealth Warden!', 'BookNoy Legend!',
    ];
    document.getElementById('booknoy-mood').textContent = moods[stage - 1] || moods[0];

    const lastUnlocked = (state.lessons || []).filter((l) => l.unlocked).pop();
    if (lastUnlocked) {
      document.getElementById('lesson-title').textContent = lastUnlocked.title;
      document.getElementById('lesson-body').textContent = lastUnlocked.body;
      document.getElementById('lesson-title').classList.remove('hidden');
      document.getElementById('lesson-body').classList.remove('hidden');
      document.getElementById('lesson-locked').classList.add('hidden');
    } else {
      document.getElementById('lesson-title').classList.add('hidden');
      document.getElementById('lesson-body').classList.add('hidden');
      document.getElementById('lesson-locked').classList.remove('hidden');
    }

    renderWalletHistory();
  }

  /** Fetch and render wallet history: on-chain txs + mark/unmark activity (honesty log). */
  async function renderWalletHistory() {
    const list = document.getElementById('history-list');
    if (!list) return;
    try {
      const data = await api('/get_wallet_history.php');
      const items = data.items || [];
      if (items.length === 0) {
        list.innerHTML = '<li class="bn-receipt-row text-ui-ink/60">No recent activity for this address.</li>';
        return;
      }
      list.innerHTML = items
        .map((item) => {
          if (item.type === 'tx') {
            const dateStr = item.blockTime
              ? new Date(item.blockTime * 1000).toLocaleString(undefined, { dateStyle: 'short', timeStyle: 'short' })
              : '—';
            const sigShort = item.signature ? item.signature.slice(0, 8) + '…' + item.signature.slice(-8) : '—';
            const txLink = item.signature
              ? `<a href="${explorerTxUrl(item.signature)}" target="_blank" rel="noopener" class="bn-link text-xs">View</a>`
              : '';
            return `<li class="bn-receipt-row">
                <span class="font-mono text-xs">${dateStr} · ${sigShort}</span>
                ${txLink}
              </li>`;
          }
          if (item.type === 'mark_complete' || item.type === 'unmark_complete') {
            const dateStr = item.created_at_utc
              ? new Date(item.created_at_utc).toLocaleString(undefined, { dateStyle: 'short', timeStyle: 'short' })
              : '—';
            const isVerified = !!item.tx_signature;
            const solTxt = item.sol_amount != null ? `${Number(item.sol_amount).toFixed(4)} SOL` : '';
            const sigShort = item.tx_signature ? item.tx_signature.slice(0, 8) + '…' + item.tx_signature.slice(-8) : '';
            const txLink = item.tx_signature
              ? `<a href="${explorerTxUrl(item.tx_signature)}" target="_blank" rel="noopener" class="bn-link text-xs">View</a>`
              : '';
            const label = item.type === 'mark_complete'
              ? (isVerified ? `Verified save $${item.usd_value}${solTxt ? ` · ${solTxt}` : ''}` : `Marked $${item.usd_value} complete`)
              : `Unmarked $${item.usd_value}`;
            return `<li class="bn-receipt-row">
                <span class="text-xs">${dateStr} · ${label}${sigShort ? ` · <span class="font-mono">${sigShort}</span>` : ''}</span>
                ${txLink}
              </li>`;
          }
          return '';
        })
        .filter(Boolean)
        .join('');
    } catch (e) {
      list.innerHTML = '<li class="bn-receipt-row text-ui-ink/60">Could not load wallet history. Try again later.</li>';
    }
  }

  function setWalletShort() {
    const addr = state?.wallet_address;
    if (walletShort) walletShort.textContent = addr ? shortAddress(addr) : 'Wallet';
    if (walletMenuAddress) walletMenuAddress.textContent = addr || '';
    if (!addr && walletMenu) walletMenu.classList.add('hidden');
  }

  function updateModalStatusPill() {
    if (!modalStatusPill || !state?.progress) return;
    const p = state.progress;
    const stage = progressToLevel(p.progress_pct ?? 0);
    modalStatusPill.textContent = `Stage ${stage} · $${(p.usd_completed ?? 0).toLocaleString()} / $${(p.usd_goal ?? 0).toLocaleString()}`;
  }

  function showPriceError(show) {
    if (!modalPriceError) return;
    if (show) {
      modalPriceError.classList.remove('hidden');
      modalPriceError.setAttribute('role', 'alert');
    } else {
      modalPriceError.classList.add('hidden');
    }
  }

  function filterTiles(tiles) {
    if (currentFilter === 'all') return tiles;
    const val = parseInt(currentFilter, 10);
    return tiles.filter((t) => t.usd_value === val);
  }

  function renderTilesInModal() {
    if (!tilesGrid || !state?.challenge) return;

    const allTiles = state.tiles || [];
    const filtered = filterTiles(allTiles);
    const completed = filtered.filter((t) => t.is_completed);
    const remaining = filtered.filter((t) => !t.is_completed);

    tilesGrid.innerHTML = '';
    tilesGrid.classList.remove('hidden');

    filtered.forEach((tile) => {
      const approxSol = solPrice ? (tile.usd_value / solPrice).toFixed(4) : '—';
      const isDone = tile.is_completed;
      const isRecommended = recommendedTileId === tile.id;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'bn-tile-box relative ' + (isDone ? 'bn-tile-done' : '') + (isRecommended ? ' bn-tile-recommended' : '');
      btn.dataset.tileId = tile.id;
      btn.dataset.usdValue = tile.usd_value;
      btn.disabled = isDone || getBoxState().state === 'tx_pending';
      const cta = isVerifiedMode() ? 'Save (Verify)' : 'Mark Complete';
      const stamp = tile.is_verified ? '✓ Verified' : '✓ Saved';
      btn.innerHTML = `
        <span class="bn-tile-content">
          <span class="block text-2xl font-bold text-brand-forest">$${tile.usd_value}</span>
          <span class="block text-xs text-ui-ink/70 mt-1" title="Est. SOL equivalent (for display).">est. ${approxSol} SOL</span>
          ${!isDone ? `<span class="bn-tile-cta">${cta}</span>` : ''}
          <span class="bn-tile-saved-stamp bn-stamp-pop">${stamp}</span>
          ${tile.is_verified ? `<span class="bn-tile-verified-pill" title="Verified on-chain">Verified</span>` : ''}
        </span>
      `;
      if (!isDone) {
        btn.addEventListener('click', () => handleTileClick(tile, btn));
      }
      btn.setAttribute('aria-label', isDone ? `$${tile.usd_value} saved` : `Save SOL for $${tile.usd_value} (est. ${approxSol} SOL)`);
      tilesGrid.appendChild(btn);
    });
    syncRealismModeUI();
  }

  function handleTileClick(tile, cardEl) {
    const { state: s } = getBoxState();
    if (s === 'tx_pending' || s === 'opening_box') return;
    if (!state?.challenge) return;
    const price = solPrice ?? null;
    hideError();
    hideVerifiedUI();
    if (isVerifiedMode()) {
      saveVerified(tile, cardEl, price);
    } else {
      markTileComplete(tile, cardEl, price);
    }
  }

  /** Mark tile complete (no transfer). User buys SOL in Phantom; they tap a tile here to record it. */
  async function markTileComplete(tile, cardEl, currentSolPrice) {
    if (!tile || !cardEl) return;
    setBoxState('tx_pending', tile.id);
    lastFailedTileId = tile.id;
    cardEl.classList.add('bn-tile-loading');
    cardEl.disabled = true;
    tilesGrid.querySelectorAll('.bn-tile-box').forEach((el) => {
      if (el !== cardEl) el.disabled = true;
    });

    const usdValue = tile.usd_value;
    const solAmount = currentSolPrice > 0 ? usdValue / currentSolPrice : 0;

    try {
      await api('/complete_tile.php', {
        method: 'POST',
        body: JSON.stringify({
          tile_id: tile.id,
          mark_complete_only: true,
          usd_value: usdValue,
          sol_amount: solAmount,
          sol_usd_price_at_time: currentSolPrice > 0 ? currentSolPrice : undefined,
        }),
      });

      setBoxState('success', tile.id);
      cardEl.classList.remove('bn-tile-loading');
      cardEl.classList.add('bn-tile-done');
      cardEl.querySelector('.bn-tile-saved-stamp')?.classList.add('bn-stamp-pop');
      fireConfetti();

      state = await loadState();
      setWalletShort();
      renderDashboard();
      updateModalStatusPill();
      renderTilesInModal();
      setBoxState('ready');
    } catch (e) {
      const msg = e.message || 'Could not mark tile complete';
      setBoxState('error', { tileId: tile.id, message: msg });
      cardEl.classList.remove('bn-tile-loading');
      cardEl.classList.add('bn-tile-shake');
      setTimeout(() => cardEl.classList.remove('bn-tile-shake'), 500);
      showPriceError(false);
      showError(msg);
      tilesGrid.querySelectorAll('.bn-tile-box').forEach((el) => {
        el.disabled = el.classList.contains('bn-tile-done');
      });
      setBoxState('ready');
    }
  }

  /** Verified Mode: Create real SOL transfer (Phantom) then verify on backend. */
  async function saveVerified(tile, cardEl, currentSolPrice) {
    if (!tile || !cardEl) return;
    if (!state?.challenge?.savings_address) {
      showError('Missing Savings Address on this challenge.');
      return;
    }
    setBoxState('tx_pending', tile.id);
    lastFailedTileId = tile.id;
    if (realismToggle) realismToggle.disabled = true;
    cardEl.classList.add('bn-tile-loading');
    cardEl.disabled = true;
    tilesGrid.querySelectorAll('.bn-tile-box').forEach((el) => {
      if (el !== cardEl) el.disabled = true;
    });

    hideError();
    if (verifySuccess) verifySuccess.classList.add('hidden');
    if (verifyStepper) verifyStepper.classList.remove('hidden');
    if (verifyStepperTitle) verifyStepperTitle.textContent = 'Saving (Verified)…';
    setStepperStep(1);

    try {
      const phantom = getPhantom();
      const usdValue = tile.usd_value;
      const price = currentSolPrice ?? (await getSolPrice());
      const sol = usdValue / price;
      const lamports = Math.floor(sol * 1e9);
      if (!Number.isFinite(lamports) || lamports <= 0) {
        throw new Error('Amount too small. Refresh price and try again.');
      }

      // Pre-check balance (rough): lamports + fee buffer
      const walletSol = await fetchWalletBalanceSol(state.wallet_address);
      const feeBufferLamports = 10_000;
      if (walletSol != null && walletSol * 1e9 < lamports + feeBufferLamports) {
        throw new Error('Insufficient SOL for this tile (plus network fees).');
      }

      const { Transaction, SystemProgram, PublicKey } = await getWeb3();
      const fromPubkey = phantom.publicKey;
      if (!fromPubkey) {
        await phantom.connect();
      }

      setStepperStep(1);
      const bh = await getLatestBlockhash();
      const blockhash = bh?.blockhash || bh?.blockhash?.blockhash;
      if (!blockhash) throw new Error('Could not fetch latest blockhash. Try again.');

      const tx = new Transaction();
      tx.feePayer = phantom.publicKey;
      tx.recentBlockhash = blockhash;
      tx.add(
        SystemProgram.transfer({
          fromPubkey: phantom.publicKey,
          toPubkey: new PublicKey(state.challenge.savings_address),
          lamports,
        })
      );

      setStepperStep(2);
      const resp = await phantom.signAndSendTransaction(tx);
      const signature = resp?.signature || resp;
      if (!signature || typeof signature !== 'string') {
        throw new Error('No transaction signature returned from Phantom.');
      }

      setStepperStep(3);
      let verifyRes = null;
      const attempts = 8;
      for (let i = 0; i < attempts; i++) {
        try {
          verifyRes = await api('/verify_and_complete_tile.php', {
            method: 'POST',
            body: JSON.stringify({
              tile_id: tile.id,
              wallet_address: state.wallet_address,
              tx_signature: signature,
              lamports_expected: lamports,
              sol_usd_price_at_time: price,
              usd_value: usdValue,
            }),
          });
          break;
        } catch (e) {
          const msg = (e.message || '').toLowerCase();
          const retryable = msg.includes('not found') || msg.includes('not confirmed') || msg.includes('try again');
          if (!retryable || i === attempts - 1) throw e;
          await sleep(900 + i * 600);
        }
      }

      setStepperStep(4);
      if (verifySuccessLink && verifyRes?.explorer_url) {
        verifySuccessLink.href = verifyRes.explorer_url;
      } else if (verifySuccessLink) {
        verifySuccessLink.href = explorerTxUrl(signature);
      }
      if (verifyStepper) verifyStepper.classList.add('hidden');
      if (verifySuccess) verifySuccess.classList.remove('hidden');

      cardEl.classList.remove('bn-tile-loading');
      cardEl.classList.add('bn-tile-done', 'bn-tile-flip');
      cardEl.querySelector('.bn-tile-saved-stamp')?.classList.add('bn-stamp-pop');
      fireConfetti();

      state = await loadState();
      setWalletShort();
      renderDashboard();
      updateModalStatusPill();
      renderTilesInModal();
      setBoxState('ready');
    } catch (e) {
      const msg = e.message || 'Verified save failed';
      setBoxState('error', { tileId: tile.id, message: msg });
      cardEl.classList.remove('bn-tile-loading');
      cardEl.classList.add('bn-tile-shake');
      setTimeout(() => cardEl.classList.remove('bn-tile-shake'), 500);
      if (verifyStepper) verifyStepper.classList.add('hidden');
      showError(msg, { showBuySol: msg.toLowerCase().includes('insufficient sol') });
      tilesGrid.querySelectorAll('.bn-tile-box').forEach((el) => {
        el.disabled = el.classList.contains('bn-tile-done');
      });
      setBoxState('ready');
    } finally {
      if (realismToggle) realismToggle.disabled = false;
      syncRealismModeUI();
    }
  }

  function showSkeleton(count = 8) {
    if (!tilesSkeleton || !tilesLoading) return;
    tilesLoading.classList.remove('hidden');
    tilesGrid.classList.add('hidden');
    tilesSkeleton.classList.remove('hidden');
    tilesSkeleton.innerHTML = '';
    for (let i = 0; i < count; i++) {
      const div = document.createElement('div');
      div.className = 'bn-skeleton';
      tilesSkeleton.appendChild(div);
    }
  }

  function hideSkeleton() {
    if (tilesLoading) tilesLoading.classList.add('hidden');
    if (tilesSkeleton) {
      tilesSkeleton.classList.add('hidden');
      tilesSkeleton.innerHTML = '';
    }
  }

  async function loadTilesInModal() {
    showPriceError(false);
    showSkeleton(8);
    try {
      if (!state) await loadState();
      if (!state?.challenge) {
        hideSkeleton();
        if (tilesLoading) {
          tilesLoading.textContent = 'No active challenge. Start one from onboarding.';
          tilesLoading.classList.remove('hidden');
        }
        return;
      }

      solPrice = await getSolPrice();
      const cacheTime = getPriceCacheTime();
      if (solPriceText) solPriceText.textContent = `SOL price: $${solPrice.toFixed(2)}`;
      if (priceUpdated) priceUpdated.textContent = `Updated ${cacheTime ? new Date(cacheTime).toLocaleTimeString() : 'just now'}`;

      hideSkeleton();
      renderTilesInModal();
    } catch (e) {
      hideSkeleton();
      solPrice = null;
      showPriceError(true);
      showError(e.message?.includes('price') ? e.message : 'Could not load SOL price. Tiles disabled.');
      if (tilesGrid) {
        tilesGrid.classList.add('hidden');
        tilesGrid.innerHTML = '';
      }
      if (tilesLoading) {
        tilesLoading.textContent = e.message?.includes('price') ? e.message : 'Could not load SOL price. Tiles disabled.';
        tilesLoading.classList.remove('hidden');
      }
    }
  }

  function openModal() {
    setBoxState('opening_box');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    modal.setAttribute('aria-hidden', 'false');
    hideError();
    hideVerifiedUI();

    const btnImg = document.getElementById('wooden-chest-img');
    const closedSrc = boxChestImg?.dataset?.srcClosed || btnImg?.dataset?.srcClosed || 'assets/images/chest_closed.png';
    const openSrc = boxChestImg?.dataset?.srcOpen || btnImg?.dataset?.srcOpen || 'assets/images/chest_open.png';
    const fallbackClosed = boxChestImg?.dataset?.fallbackClosed || btnImg?.dataset?.fallbackClosed;
    const fallbackOpen = boxChestImg?.dataset?.fallbackOpen || btnImg?.dataset?.fallbackOpen;

    if (boxChestImg) {
      boxChestImg.src = closedSrc;
      boxChestImg.classList.remove('bn-chest-opened');
      boxChestImg.alt = 'Wooden box closed';
      boxChestImg.onerror = function onChestImgError() {
        if (this.dataset.triedFallback) return;
        const fallback = this.classList.contains('bn-chest-opened') ? fallbackOpen : fallbackClosed;
        if (fallback) { this.src = fallback; this.dataset.triedFallback = '1'; }
      };
    }

    // After a short delay, "open" the chest and show content
    setTimeout(() => {
      modal.classList.add('open');
      if (boxChestImg) {
        boxChestImg.src = openSrc;
        boxChestImg.classList.add('bn-chest-opened');
        boxChestImg.alt = 'Wooden box open';
        delete boxChestImg.dataset.triedFallback;
      }
      setBoxState('ready');
      updateModalStatusPill();
      syncRealismModeUI();
      // Pick random recommended tile (remaining only)
      const remaining = (state?.tiles || []).filter((t) => !t.is_completed);
      recommendedTileId = remaining.length ? remaining[Math.floor(Math.random() * remaining.length)].id : null;
      loadTilesInModal();
    }, 400);
  }

  function closeModal() {
    modal.classList.remove('flex', 'open');
    modal.classList.add('hidden');
    modal.setAttribute('aria-hidden', 'true');
    showPriceError(false);
    hideError();
    hideVerifiedUI();
    setBoxState('idle');
  }

  if (openBoxBtn) {
    openBoxBtn.addEventListener('click', () => openModal());
  }
  if (closeBoxBtn) closeBoxBtn.addEventListener('click', closeModal);
  if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
  if (modal) {
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeModal();
    });
  }

  // Filter chips
  document.querySelectorAll('.bn-filter-chip').forEach((chip) => {
    chip.addEventListener('click', () => {
      document.querySelectorAll('.bn-filter-chip').forEach((c) => c.classList.remove('active'));
      chip.classList.add('active');
      currentFilter = chip.dataset.filter || 'all';
      if (state?.tiles && solPrice != null) renderTilesInModal();
    });
  });

  try {
    await loadState();
    setWalletShort();
    renderDashboard();
  } catch (e) {
    if (e.message && e.message.includes('Not logged in')) window.location.href = 'index.php';
  }

  if (modalTryAgain) {
    modalTryAgain.addEventListener('click', () => {
      hideError();
      if (!lastFailedTileId) return;
      const tile = (state?.tiles || []).find((t) => t.id === lastFailedTileId);
      const el = tilesGrid?.querySelector(`[data-tile-id="${lastFailedTileId}"]`);
      if (tile && el && !tile.is_completed) handleTileClick(tile, el);
    });
  }

  if (realismToggle) {
    realismToggle.addEventListener('change', async () => {
      if (!state?.challenge) return;
      if (getBoxState().state === 'tx_pending') return;
      const enabled = realismToggle.checked;
      realismToggle.disabled = true;
      try {
        const res = await api('/toggle_realism_mode.php', {
          method: 'POST',
          body: JSON.stringify({ enabled }),
        });
        state.challenge.realism_mode = res.realism_mode ? 1 : 0;
        syncRealismModeUI();
        renderTilesInModal();
      } catch (e) {
        realismToggle.checked = !enabled;
        showError(e.message || 'Could not toggle Verified Mode');
      } finally {
        realismToggle.disabled = false;
      }
    });
  }
}
