# BookNoy – Gamified Savings on Solana (MVP)

A mobile-first web app: connect Phantom, choose a savings track, send SOL to your own Savings Address by completing wooden box tiles. Progress is tracked in SOL and USD; BookNoy evolves through 10 stages.

**Repository:** [https://github.com/aeejhay/Booknoy](https://github.com/aeejhay/Booknoy.git)

## Requirements

- PHP 8+ with PDO MySQL and cURL
- MySQL 5.7+ (or MariaDB)
- HTTPS in production (assumed)
- Modern browser with Phantom wallet (or compatible Solana wallet)

## Setup (localhost / XAMPP)

1. **Database**
   - Create a database and user (e.g. `booknoy` / `booknoy_user`).
   - Import schema: open `sql/schema.sql` in phpMyAdmin and run it, or:
     ```bash
     mysql -u root -p booknoy < sql/schema.sql
     ```

2. **Config**
   - Copy `config/config.local.php.example` to `config/config.local.php`.
   - Set your DB credentials and optional Solana RPC URL. Do not commit `config.local.php` (it is in `.gitignore`).
     ```php
     return [
       'DB_HOST'         => 'localhost',
       'DB_NAME'         => 'booknoy',
       'DB_USER'         => 'booknoy_user',
       'DB_PASS'         => 'your_password',
       'SOLANA_RPC_URL'  => 'https://api.mainnet-beta.solana.com',
     ];
     ```

3. **Run**
   - Point your server document root to this folder (or open `http://localhost/booknoy/`).
   - Use HTTPS in production; for local dev, HTTP is fine.

## Setup (shared hosting / cPanel)

1. Create MySQL database and user in cPanel → MySQL Databases.
2. Import `sql/schema.sql` via phpMyAdmin.
3. Upload the project (or clone into `public_html/booknoy`).
4. Create `config/config.local.php` with your DB host, name, user, password, and `SOLANA_RPC_URL`.
5. Ensure the site is served over HTTPS.

## Project structure

- `index.php` – Landing; Connect Phantom, then redirect to onboarding or dashboard.
- `onboarding.php` – Choose track (25/50/100), set Savings Address, generate board.
- `dashboard.php` – BookNoy card, total SOL, tiles count, USD progress, lessons, history, “Open Wooden Box”.
- `api/login.php` – POST wallet_address; create/fetch user, session, return challenge if any.
- `api/create_challenge.php` – POST track, savings_address; create challenge and tiles.
- `api/get_state.php` – GET; return challenge, tiles, progress, lessons, history.
- `api/complete_tile.php` – POST tile_id, tx_signature, sol_usd_price_at_time; verify tx then mark tile complete.
- `api/get_price.php` – GET; proxy SOL/USD from CoinGecko.
- `config/config.php` – Default config; override via `config/config.local.php`.
- `config/db.php` – PDO instance.
- `lib/board.php` – `generateTiles(goal, allowedValues)`.
- `lib/solana.php` – RPC and transfer verification.
- `lib/progress.php` – Progress percentage → stage (1–10).
- `assets/app.js` – Phantom connect, SOL transfer (Solana web3.js), dashboard UI.
- `assets/booknoy.css` – Extra styles and animations.

## Tracks and goals

- **25** → USD goal $1,500  
- **50** → USD goal $3,000  
- **100** → USD goal $5,000  

Tiles are generated with values {1, 2, 5, 10, 20, 50} so the set sums exactly to the goal.

## Security

- Solana addresses validated; prepared statements for all DB access.
- Tile completion rate-limited (e.g. one request per 3 seconds per session).
- Server verifies each transaction (sender, receiver, lamports) via Solana RPC before marking a tile complete.

## Clone and push (GitHub)

```bash
git clone https://github.com/aeejhay/Booknoy.git
cd Booknoy
# Create config/config.local.php from config.local.php.example and set your DB and RPC.
```

To push from an existing project:

```bash
git init
git add .
git commit -m "Initial commit: BookNoy MVP"
git branch -M main
git remote add origin https://github.com/aeejhay/Booknoy.git
git push -u origin main
```

Secrets (DB password, etc.) belong only in `config/config.local.php`, which is listed in `.gitignore` and is never committed.

## Disclaimer

SOL and crypto prices fluctuate. BookNoy is for habit-building only, not financial advice. Users keep full control of funds in their own Savings Address.
