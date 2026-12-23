# app.mijan.live

Mijan — Trading Platform

We are starting the development of **app.mijan.live**, a trading-related web platform.

## Status

- Project setup started: 24 December 2026
- Current stage: Auth + Admin/Trader panels + Market data foundation (Step 1) — Laravel 13, Livewire 4, Tailwind CSS 4, Alpine.js, MySQL 8

## Roles & panels

| Role | Panel | Routes |
|---|---|---|
| `admin` | Admin Console | `/admin/dashboard`, `/admin/traders` |
| `trader` | Trader Console | `/trader/dashboard` |

- `/` → redirects to login (guests) or the user's panel (authenticated)
- Admin can create / edit / block / suspend / soft-delete trader accounts, toggle login access, and impersonate (login as) a trader
- Both roles can update their profile and change password from the profile menu (header)
- Demo accounts (seeded): `admin@mijan.live` / `password`, `trader@mijan.live` / `password`

## Market data foundation (Step 1)

Multi-source data layer — a chart can be driven by **Exness**, **Binance**, a **custom generated dataset**, or the **local DB archive**:

| Table | Purpose |
|---|---|
| `data_sources` | Source registry — `exness` (broker), `binance` (exchange), `custom` (synthetic) |
| `symbols` | Instruments per source with precision / contract metadata (seeded: `XAUUSD` @ Exness, `BTCUSDT` & `ETHUSDT` @ Binance) |
| `market_candles` | Bid OHLC + ask OHLC + spread (points & price) + tick/real volume, unique per symbol + timeframe + UTC time |
| `data_sync_runs` | Resumable sync checkpoints for backfill / incremental / live ingestion |
| `chart_datasets` + `chart_dataset_candles` | Synthetic datasets (any date range) for experiments & strategy testing |

- Standard timeframes and limits live in `config/market.php` (canonical base timeframe `1m`; custom timeframes are aggregated from it)
- Seed market metadata: `php artisan db:seed --class=MarketDataSeeder`

## Stack

- **Backend:** Laravel 13 (PHP 8.6) + Livewire 4
- **Frontend:** Tailwind CSS 4, Alpine.js 3 (Livewire bundled), Vite 8
- **Database:** MySQL 8 (`utf8mb4_unicode_ci`)
- **Charts / UI libs:** lightweight-charts, flatpickr, dayjs, html2canvas-pro, jspdf
- **Icons:** blade-heroicons (`<x-heroicon-* />`)
- **Brand mark:** bot logo in `<x-brand-logo />` (inline SVG); PWA icons, `favicon.ico` and `favicon.png` are generated from the same geometry via `npm run icons`
- **Testing:** PHPUnit 13
- **Code style:** Laravel Pint

## Local setup

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

## Run (dev)

```powershell
php artisan serve --host=127.0.0.1 --port=8010
npm run dev
```

## Troubleshooting

- Layout / component changes not showing after pulling or copying views? Run `php artisan view:clear` — Blade serves cached compiled views until cleared (stale views can break the responsive shell).
