# KitaPengYu (Rumah)

Shared-rental bill tracker for housemates. An admin records rent and utilities for the month, splits each bill, and tracks who has paid. Money moves outside the app (bank transfer or QR); the app records instructions, receipts, and proof. It does not hold funds.

Live: https://rentrack.up.railway.app/ (UI name: Rumah)

## Tech stack

- PHP 8.4, Laravel 13, Inertia 2
- Vue 3, TypeScript, Vite 8, Tailwind CSS, Ziggy
- PostgreSQL in production, SQLite for local development and tests
- S3-compatible private storage for receipts and payment proof, served via short-lived signed URLs
- Google sign-in (Laravel Socialite), Laravel Breeze session auth
- Brevo for transactional email, DomPDF for PDF receipts
- PHPUnit (47 test files), Vitest, Larastan, Pint, GitHub Actions CI (SQLite and PostgreSQL matrix)
- Deployed on Railway

## Key features

- Houses with one admin and any number of housemates; join by code, with code regenerate/disable
- Monthly expenses split equally, by percentage, or by custom amounts; amounts stored as integer sen
- Payment claims with proof upload; admin confirms or rejects; batch "settle up" payments across several shares
- House payment QR image for transfer instructions
- Recurring bills (create, edit, pause, resume, stop) with a scheduled generator command
- Deposit ledger: held, deducted, refunded, or forfeited, with a downloadable PDF receipt
- Notifications and an audit log of financial actions

## Architecture notes

- Server-rendered Inertia pages; no separate JSON API.
- Business rules live in services (`ExpenseService`, `SplitCalculator`, `PaymentReconciler`, `RecurringSeriesService`, `HouseMembershipService`) and are covered by feature tests.
- One active house per user is enforced by a partial unique index, which is why PostgreSQL is required in production.
- Scheduled commands: `GenerateRecurringExpenses`, `ReconcilePayments`.
- Policies and a `house.admin` middleware gate admin-only actions.

## Local setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate
composer dev
```

Run checks with `php artisan test`, `npm test`, and `vendor/bin/pint`.

## Screenshots

Add images to `docs/screenshots/` and link them here: dashboard, expense split, payment proof review, deposit receipt.
