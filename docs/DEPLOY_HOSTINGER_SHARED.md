# Hostinger Business (Shared) — Production Deployment Guide

Target: `https://app.mijan.live` on **Hostinger Business (shared hosting)** with SSH + hPanel + MySQL.
App: Laravel 13 (`php ^8.3`) + Livewire 4 + Vite build + MySQL + DeepSeek AI gateway + Fyers/Binance market data.

> **Shared hosting par kya chalega / kya nahi**
>
> | Feature | Shared Business |
> |---|---|
> | Admin + Trader panels, chart, drawings, market access, AI Prompts | ✅ |
> | Fyers on-demand candles + Binance public data + synthetic datasets | ✅ |
> | Trader Bot (DeepSeek SSE) | ✅ (timeout tuning ke saath; neeche Step 9) |
> | Queue (`market:backfill`) via cron worker | ✅ |
> | **Exness MT5 bridge (`127.0.0.1:8765`)** | ❌ shared par nahi — deploy ke baad Exness source disable karna hai (Step 8) |
> | **`market:collect` live recorder (daemon)** | ❌ long-running loop shared par nahi chalta — Fyers on-demand refresh hi data fresh rakhega |

---

## 0. Pre-flight (5 min)

hPanel → `app.mijan.live` → **Manage**:

1. **PHP version:** `PHP Configuration` → **PHP 8.3** ya **PHP 8.4** select karo (Laravel 13 ko `^8.3` chahiye). PHP 8.2 ya neeche par app nahi chalegi.
2. **PHP extensions** (usually enabled by default — SSH se confirm karo):
   ```bash
   php -m | grep -iE 'ctype|dom|fileinfo|filter|gd|iconv|mbstring|openssl|pdo_mysql|session|simplexml|tokenizer|xml|xmlreader|xmlwriter|zip|zlib|curl'
   ```
   Missing ho to `PHP Configuration` → PHP Extensions se enable karo.
3. **MySQL database + user** banao (`Databases` → `MySQL Databases`). Hostinger naam usually `uXXXXXX_dbname` hota hai; host `localhost`. Password strong rakho.
4. **SSL** (Let's Encrypt) issue karo — `SESSION_SECURE_COOKIE=true` ke liye HTTPS zaroori hai.
5. **SSH Access** enable karo (`Advanced` → `SSH Access`). Connect:
   ```bash
   ssh -p 65002 uXXXXXX@YOUR_SERVER_IP
   ```
6. **Domain docroot:** `app.mijan.live` ka document root `public` folder par set karne ki koshish karo (hPanel domain settings me root folder option). Neeche **Step 3** me Layout A (preferred) aur Layout B (fallback) diya hai.

Local machine par ye available hone chahiye: PHP 8.3+/Composer, Node.js (`npm ci`/`npm run build`), `mysqldump`, `scp` (Windows OpenSSH).

---

## 1. Local production build

Project root (`E:\laragon\www\mijan\app.mijan.live`) me:

```powershell
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

> `public/build` `.gitignore` me hai — isliye build assets **hamesha upload/zip me include** karne padte hain. Shared server par Node nahi chalega.

Local `.env` ka `.env` production par mat bhejo. Deployment package banao (exclude `node_modules`, `.git`, `tests`, local `.env`, logs, caches):

```powershell
$tmp = '..\_mijan_deploy'
if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
robocopy . $tmp /E /XD node_modules .git tests .idea .vscode storage\logs storage\framework\cache storage\framework\sessions storage\framework\views /XF .env .env.backup .env.production database\database.sqlite .phpunit.result.cache
Compress-Archive -Path "$tmp\*" -DestinationPath '..\mijan-deploy.zip' -Force
```

---

## 2. Database transfer

Do rasta hain — **A (recommended, data ready + 145k Fyers symbols already synced)** ya **B (fresh setup)**.

> Shared CPU/Memory par `market:fyers:sync-symbols` (NSE_FO master ~100 MB JSON, `memory_limit 1024M`) fail/limit hit kar sakta hai — isliye **dump import recommended** hai.

### Option A — Local dump import (recommended)

Local DB clean hai (sirf admin + AI settings + market data). Local se export:

```powershell
# Laragon ka mysqldump PATH me na ho to full path use karo, e.g. C:\laragon\bin\mysql\mysql-8.x\bin\mysqldump.exe
mysqldump -u root --single-transaction --quick --routines --triggers --result-file=mijan-production.sql mijan
Compress-Archive -Path mijan-production.sql -DestinationPath mijan-production.zip -Force
scp -P 65002 mijan-production.zip uXXXXXX@YOUR_SERVER_IP:~/
```

Server par import:

```bash
cd ~
unzip -o mijan-production.zip -d mijan-sql
mysql -u uXXXXXX_DBUSER -p uXXXXXX_DBNAME < ~/mijan-sql/mijan-production.sql
# import ke baad dump files hata do (mein data server par na rahe)
rm -rf ~/mijan-sql ~/mijan-production.zip
```

**APP_KEY:** dump ke saath local `.env` ka `APP_KEY` hi production me lagao, tabhi encrypted **DeepSeek key** (`ai_settings`) aur **Fyers token** (`market_connections`) decrypt honge. Naya `APP_KEY` generate kiya to credentials dobara enter karni padengi:
- Admin → AI Settings → DeepSeek key save karo
- Admin → Fyers Integration → reconnect

Import ke baad pending migrations chalao: `php artisan migrate --force`.

### Option B — Fresh DB

```bash
php artisan migrate --force
php artisan db:seed --class=MarketDataSeeder --force
```

- Admin account: `DatabaseSeeder` demo traders + `admin@mijan.live / password` banata hai — production par ya to use turant change karo aur demo traders delete karo, ya neeche tinker se apna admin banao:
  ```bash
  php artisan tinker
  >>> App\Models\User::create(['first_name' => 'Mijan', 'last_name' => 'Admin', 'username' => 'admin', 'email' => 'you@yourdomain.com', 'role' => 'admin', 'status' => 'active', 'password' => 'A-Strong-Password-Here', 'email_verified_at' => now()]);
  ```
- Symbols: Fyers connect karne ke baad sync:
  ```bash
  php artisan market:fyers:sync-symbols --segments=NSE_CM,BSE_CM,NSE_FO,NSE_CD,MCX_COM
  ```
  Shared limits me fail ho to local synced dump (Option A) hi use karo.

---

## 3. Upload app & set document root

### Upload

```bash
# server par
mkdir -p ~/mijan && cd ~/mijan
```

```powershell
# local se (project zip)
scp -P 65002 ..\mijan-deploy.zip uXXXXXX@YOUR_SERVER_IP:~/
```

```bash
# server par
cd ~/mijan
unzip -o ~/mijan-deploy.zip
rm ~/mijan-deploy.zip
chmod -R 775 storage bootstrap/cache
# vendor agar local se bheja hai to permissions:
chmod -R 755 vendor 2>/dev/null || true
```

### Layout A (preferred) — docroot `~/mijan/public`

hPanel domain settings me document root `/home/uXXXXXX/mijan/public` set karo. App files `~/mijan` ke bahar `public` ke andar nahi hain, isliye `.env`, `vendor`, `storage` web se accessible nahi.

### Layout B (fallback) — agar docroot change option na mile

`public_html` ko app ke public folder se link/replace karo:

```bash
cd ~/domains/app.mijan.live
mv public_html public_html.bak
ln -s /home/uXXXXXX/mijan/public public_html
```

- Agar Hostinger `public_html` ko symlink replace karne de to ye best fallback hai (`public_path()` bhi sahi rahta hai, Vite assets direct serve hote hain).
- Agar symlink allow na ho to phir project ko `public_html` ke andar rakho aur standard shared-hosting flatten karo: `public/*` (index.php, `.htaccess`, `build/`) ko `public_html` root me rakho, baaki app folders uske saath hi rakho aur `index.php` me paths adjust karo (`__DIR__.'/vendor/autoload.php'`, `__DIR__.'/bootstrap/app.php'`) — is case me `.htaccess` me `.env`, `storage`, `vendor`, `database`, `bootstrap`, `config`, `routes`, `app` ko deny karna zaroori hai.

---

## 4. `.env` (production)

`~/mijan/.env` banao (`chmod 600 .env`). Ready template repo me hai: `.env.hostinger.example`.

Minimum production values:

```env
APP_NAME=Mijan
APP_ENV=production
APP_KEY=base64:PASTE_YOUR_LOCAL_OR_GENERATED_KEY
APP_DEBUG=false
APP_URL=https://app.mijan.live
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

LOG_CHANNEL=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=uXXXXXX_DBNAME
DB_USERNAME=uXXXXXX_DBUSER
DB_PASSWORD=YOUR_DB_PASSWORD

SESSION_DRIVER=database
SESSION_LIFETIME=240
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=log

# Market data
MARKET_HTTP_TIMEOUT=15
MARKET_HTTP_RETRIES=2
MARKET_ON_DEMAND_ENABLED=true
MARKET_ON_DEMAND_SOURCES=fyers
BINANCE_API_BASE_URL=https://data-api.binance.vision

FYERS_API_BASE_URL=https://api-t1.fyers.in
FYERS_CLIENT_ID=
FYERS_SECRET_KEY=
FYERS_REDIRECT_URI=https://app.mijan.live/admin/integrations/fyers/callback

# DeepSeek AI (fallback — Admin -> AI Settings encrypted DB value takes priority)
DEEPSEEK_API_KEY=
DEEPSEEK_BASE_URL=https://api.deepseek.com
DEEPSEEK_MODEL=deepseek-flash
DEEPSEEK_THINKING=false
DEEPSEEK_TIMEOUT=120
DEEPSEEK_MAX_TOKENS=2048
AI_DEFAULT_PROMPT_LIMIT=50
```

> `APP_KEY` naya banana ho to: `php artisan key:generate --force` (uspored uske baad DeepSeek/Fyers credentials dobara save karni padengi).
> `.env` kabhi `public/`/`public_html` ke andar na rakho.

---

## 5. Laravel optimize & permissions

```bash
cd ~/mijan
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

- `route:cache` + `view:cache` is app par verified hain (Laravel 13.49).
- Har deployment ke baad caches refresh zaroori hain.

---

## 6. Cron jobs (hPanel → Advanced → Cron Jobs)

`which php` se PHP path confirm karo (usually `/usr/bin/php` ya `/usr/bin/php8.3`). Hostinger Business me cron per minute chal sakta hai.

**Queue worker (backfill jobs ke liye):**

```bash
* * * * * /usr/bin/php /home/uXXXXXX/mijan/artisan queue:work --stop-when-empty --max-time=55 >> /home/uXXXXXX/mijan/storage/logs/queue.log 2>&1
```

**Scheduler (future scheduled tasks ke liye — abhi app me koi scheduled task nahi, par add kar dena harmless hai):**

```bash
* * * * * /usr/bin/php /home/uXXXXXX/mijan/artisan schedule:run >> /home/uXXXXXX/mijan/storage/logs/schedule.log 2>&1
```

> `market:collect` recorder shared par **mat** chalana — long-running daemon hai; on-demand Fyers refresh hi use hoga.
> `QUEUE_CONNECTION=database` rakho; worker na chalane par `jobs` table me backfill pending rahenge.

---

## 7. Fyers production connection

1. Fyers API dashboard (myapi.fyers.in) me app open karo:
   - **Website URL:** `https://app.mijan.live`
   - **Redirect URI:** `https://app.mijan.live/admin/integrations/fyers/callback` register karo — aur wahi `.env` ke `FYERS_REDIRECT_URI` me rakho.
   - (Alternative: Fyers ka default `https://trade.fyers.in/api-login/redirect-uri/index.html` use karo aur login ke baad redirect URL copy karke Admin → Fyers Integration me paste karo.)
2. `.env` me `FYERS_CLIENT_ID`, `FYERS_SECRET_KEY`, `FYERS_REDIRECT_URI` bharo → `php artisan config:cache`.
3. Admin → **Fyers Integration** → Generate Login URL → Fyers login → redirect URL paste / callback → **Connect**.
4. Symbols dump me pehle se hain (145k); fresh setup me `market:fyers:sync-symbols` chalao.
5. **Daily token expiry:** Fyers data token daily 6:30 AM IST par expire hota hai — uske baad Admin → Fyers Integration se reconnect karna padega (existing design). Data-only app hai, order placement nahi karta → static IP whitelist ki zaroorat nahi.

---

## 8. Exness source disable (shared launch)

Exness MT5 bridge localhost Windows par chalta hai, Hostinger shared par nahi. Isliye production DB me Exness source inactive kar do:

```bash
cd ~/mijan
php artisan tinker
>>> App\Models\DataSource::where('code', 'exness')->update(['is_active' => false]);
```

Result: chart me Fyers (NSE/BSE/MCX) + Binance (crypto) + Custom datasets dikhenge. Agar future me Exness chahiye to alag Windows machine/VPS se secure tunnel (Cloudflare Tunnel + `EXNESS_BRIDGE_TOKEN`) bana ke `EXNESS_API_BASE_URL` point kar sakte ho.

---

## 9. AI (DeepSeek) production settings

1. Admin → **AI Settings** → DeepSeek API key paste karo, model `deepseek-flash`, thinking **off**, **Test connection** → **Save**.
2. `.env` me `DEEPSEEK_TIMEOUT=120` rakho (shared proxy/timeout risk); agar real prompt par stream beech me cut ho to value aur kam karo ya Hostinger support se PHP/LiteSpeed timeout badhwao.
3. SSE streaming `AiChatController` se hota hai (`ignore_user_abort`, `flush`); LiteSpeed par normally chalta hai. Trader Bot prompt ke baad response poora aaye aur Admin → AI Prompts me save dikhe — ye live smoke test me verify karna hai.
4. Prompt quota / bot access / market access sab DB-driven hai, koi extra config nahi.

---

## 10. Production verification checklist

- [ ] `curl -I https://app.mijan.live/up` → `200 OK`
- [ ] `https://app.mijan.live` → login page, HTTPS lock valid, koi mixed-content warning nahi
- [ ] Admin login → **password change** → Admin → AI Settings → test connection → Fyers connect
- [ ] Admin → Traders → naya trader banao → market access set karo
- [ ] Trader login → `/trader/chart` → candles load (Binance crypto + Fyers symbols) → timeframe change → drawings list
- [ ] Trader Bot prompt → streamed reply → Admin → AI Prompts me prompt + response entry + live search
- [ ] `storage/logs/laravel.log` me koi error nahi; `jobs` table empty (cron worker chal raha hai)

---

## 11. Update / redeploy flow (har future change)

1. Local: tests (`php artisan test`), `npm run build`.
2. Updated files + `public/build` zip karke `scp` → server par extract (ya server par git pull + local se `public/build` upload).
3. Server par:
   ```bash
   cd ~/mijan
   php artisan migrate --force
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
4. Smoke test karo. Rollback ke liye hPanel backup + DB backup use karo (deploy se pehle `mysqldump` production ka bhi le lena).

---

## 12. Troubleshooting

| Symptom | Cause / Fix |
|---|---|
| 500 Internal Server Error | `chmod -R 775 storage bootstrap/cache`; `storage/logs/laravel.log` dekho; `APP_KEY` missing |
| 419 Page Expired | `SESSION_SECURE_COOKIE=true` par HTTP, ya `APP_URL` mismatch → SSL + `config:cache` refresh |
| CSS/JS load nahi ho raha | `public/build` upload nahi hua ya docroot `public` par nahi |
| 508 Resource Limit | Shared CPU/RAM limit — heavy search/aggregation ya multiple AI streams; traffic badhne par VPS |
| AI reply beech me cut / "connect nahi ho paya" | SSE timeout — `DEEPSEEK_TIMEOUT` kam karo; persistent ho to VPS |
| Fyers "token expired" | Daily 6:30 AM IST expiry — Admin → Fyers → reconnect |
| Exness symbols khali | Expected on shared — Exness disabled (Step 8); Fyers/Binance use karo |
| Queue backfill atka | Cron worker check karo (`storage/logs/queue.log`, `jobs` table) |
| Fyers symbol sync memory error | Shared memory limit — local dump import karo (Option A) |

---

## 13. Security hardening after go-live

- Admin password turant change karo; demo accounts delete karo.
- `APP_DEBUG=false`, `APP_ENV=production`, `.env` `chmod 600` aur web root ke bahar.
- Import ki hui dump files server se delete karo (Step 2 me included).
- Fyers client secret aur DeepSeek key kabhi chat/code me commit mat karo.
- hPanel daily backups on rakho; major deploy se pehle manual DB backup.
- VPS par shift karne ka trigger: concurrent users badhna, live recorder chahiye, ya Exness wapas chahiye.
