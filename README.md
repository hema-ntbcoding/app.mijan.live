# app.mijan.live

Mijan — Trading Platform

We are starting the development of **app.mijan.live**, a trading-related web platform.

## Status

- Project setup started: 24 December 2026
- Current stage: Auth + Admin/Trader panels — Laravel 13, Livewire 4, Tailwind CSS 4, Alpine.js, MySQL 8

## Roles & panels

| Role | Panel | Routes |
|---|---|---|
| `admin` | Admin Console | `/admin/dashboard`, `/admin/traders` |
| `trader` | Trader Console | `/trader/dashboard` |

- `/` → redirects to login (guests) or the user's panel (authenticated)
- Admin can create / edit / block / suspend / soft-delete trader accounts, toggle login access, and impersonate (login as) a trader
- Both roles can update their profile and change password from the profile menu (header)
- Demo accounts (seeded): `admin@mijan.live` / `password`, `trader@mijan.live` / `password`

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
