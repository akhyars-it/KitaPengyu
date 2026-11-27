# Rumah

Rumah is a shared-rental dashboard for housemates. It records rent, utilities, and household bills by month, splits each bill among the people responsible, and tracks whether each share has been paid and confirmed. Money moves outside the app. The product records instructions, receipts, and proof; it does not collect or settle funds.

The application name in `.env.example` is `Rumah`. The default timezone is `Asia/Kuala_Lumpur`. Amounts on expenses and deposits are stored as integer sen (1 ringgit = 100 sen) and displayed as `RM`.

This document is the system overview, technical design, requirements specification, and runbook for the codebase as it exists today.

---

## 1. System Overview and Architecture

### 1.1 Project summary

A house has one active admin and any number of housemates. A person belongs to at most one active house. The admin creates monthly expenses, chooses who shares each bill, and confirms or rejects payment claims. Housemates mark their own shares paid and can attach proof. The admin also keeps a deposit ledger (held, deducted, refunded, or forfeited) and can download a PDF receipt after a deposit is closed.

The product answers one question, stated on `resources/js/Pages/Welcome.vue`: who needs to pay what, and has it been paid?

### 1.2 Tech stack

| Layer | Choice |
| --- | --- |
| Language | PHP `^8.4.1` (`composer.json`) |
| Framework | Laravel `^13.17` |
| HTTP style | Server-rendered Inertia responses. There is no versioned JSON API under `routes/api.php`. |
| Frontend | Vue 3, TypeScript, Inertia Vue 3 adapter, Vite 8 |
| Routing in the browser | Ziggy (`tightenco/ziggy`) |
| CSS | Tailwind CSS 3, `@tailwindcss/forms`, `@tailwindcss/vite` |
| Auth scaffolding | Laravel Breeze (session). Google sign-in via Laravel Socialite. |
| Database | **PostgreSQL in production** (required). SQLite for local development and tests (`DB_CONNECTION=sqlite` in `.env.example`). MySQL and MariaDB are not supported: the one-active-house-per-user rule is a partial unique index (`... WHERE status = 'active'`), which they cannot create. |
| Sessions, cache, queues | Database drivers (`SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` = `database`) |
| File storage | One private S3-compatible disk, `documents` (`league/flysystem-aws-s3-v3`, `AWS_*` variables, path-style endpoints), for expense receipts, payment proofs and batch receipts, served only through 15-minute signed URLs. Profile pictures use `AVATAR_DISK` (`documents` in production, `public` locally) and are served by the authenticated `/avatars/{user}` route. |
| PDF | `barryvdh/laravel-dompdf`, view `resources/views/deposits/receipt.blade.php` |
| Mail | Production: Brevo's HTTPS API (`MAIL_MAILER=brevo`, `symfony/brevo-mailer`, transport registered in `AppServiceProvider`). Local: `MAIL_MAILER=log`. Verification, email-change and password-reset mail use Laravel's mail stack. |
| Tests | PHPUnit 12. Feature and unit suites under `tests/`. |
| Formatting | Laravel Pint |
| Logs in development | Laravel Pail (`laravel/pail`) |
| Process runner | `concurrently` is an npm dev dependency used by the framework dev script |

Major PHP packages: `inertiajs/inertia-laravel`, `laravel/socialite`, `laravel/tinker`, `barryvdh/laravel-dompdf`, `league/flysystem-aws-s3-v3`, `tightenco/ziggy`.

Major frontend packages: `vue`, `@inertiajs/vue3`, `vite`, `typescript`, `vue-tsc`, `tailwindcss`, `laravel-vite-plugin`, `@vitejs/plugin-vue`.

### 1.3 Architectural pattern

Rumah is a modular monolith. Laravel's HTTP kernel, Eloquent, and a small service layer sit behind Inertia page responses. Vue pages in `resources/js/Pages` are the views. Authorization is split between route middleware (`house.active`, `house.none`, `house.admin`) and policies (`HousePolicy`, `ExpensePolicy`).

There is no service mesh, no message bus beyond Laravel's database queue tables, and no separate API process. Notifications are written to the `notifications` table in the same request. Recurring bills are created by an hourly Artisan command, `expenses:generate-recurring`. In production a Railway cron service runs it (section 4.3).

```
Browser (Vue + Inertia)
        |
        |  session cookie, CSRF, Inertia visits
        v
routes/web.php + routes/auth.php
        |
        |  auth, house.none | house.active | house.admin
        v
Controllers  ---- Form Requests (validation)
        |
        +--> Policies (HousePolicy, ExpensePolicy)
        |
        +--> Services
        |      HouseMembershipService, HouseCodeGenerator
        |      ExpenseService, SplitCalculator
        |      RecurringExpenseGenerator
        |      AuditLogger
        |
        +--> Support
        |      Money (sen), ExpenseCategories, DocumentStorage
        |
        v
Eloquent models  -->  SQLite / configured SQL database
        |
        +--> documents disk, private bucket (receipts, proofs, batch receipts,
                                            profile pictures in production)
        |
        v
Inertia page props  -->  Vue pages
Database notifications  -->  shared prop unread_notifications
```

`bootstrap/app.php` registers the web routes, the console routes, and a health endpoint at `GET /up`. The web middleware stack appends `HandleInertiaRequests` and `AddLinkHeadersForPreloadedAssets`.

`App\Providers\AppServiceProvider` prefetches Vite assets and, when `APP_ENV=production`, forces the `https` URL scheme.

### 1.4 Component breakdown

| Module | Responsibility |
| --- | --- |
| `app/Http/Controllers/Auth/*` | Registration, login, logout, password reset, password confirmation, email verification. Provided by Breeze. |
| `app/Http/Controllers/Auth/GoogleAuthController` | Google OAuth redirect and callback. Links an existing user by `google_id`, then by email, or creates a user with a null password. |
| `app/Http/Controllers/OnboardingController` | Renders `Onboarding` when the user has no active house. |
| `app/Http/Controllers/HouseController` | Create a house, join by code, edit settings, regenerate or disable the house code, leave. |
| `app/Http/Controllers/HouseMemberController` | List members, edit tenant details, remove a housemate, transfer the admin role. |
| `app/Http/Controllers/DashboardController` | Month summary: household totals, the current user's shares, per-member outstanding amounts for admins, held deposits. |
| `app/Http/Controllers/ExpenseController` | Create, show, edit, update, and soft-delete expenses. The index redirects to the dashboard. |
| `app/Http/Controllers/PaymentController` | Payment history, batch settle-up, single-share mark-paid, admin confirm, reject, and mark an inactive share paid. |
| `app/Http/Controllers/DepositController` | Deposit ledger, deductions, refund, forfeit, PDF receipt. |
| `app/Http/Controllers/NotificationController` | JSON list of unread notifications and mark-as-read. |
| `app/Http/Controllers/ProfileController` | Name, email, profile picture, account deletion. |
| `app/Services/SplitCalculator` | Equal, custom, and percentage splits in integer sen. |
| `app/Services/ExpenseService` | Persists expenses and participants inside a transaction. Owns the payment state transitions that controllers call. |
| `app/Services/RecurringExpenseGenerator` | Clones due recurring expenses into the current Kuala Lumpur month. |
| `app/Services/HouseMembershipService` | Create, join, leave, remove, transfer admin. Enforces one active house. |
| `app/Services/HouseCodeGenerator` | 10-character house code with no symbols, unique on `houses.house_code`. |
| `app/Services/AuditLogger` | Writes `audit_logs` for expense create/update and payment pending/confirm/reject. |
| `app/Support/Money` | `toSen`, `fromSen`, `format` (`RM1,234.56`). |
| `app/Support/DocumentStorage` | Stores receipts, proofs and batch receipts on the private `documents` disk. Signed URLs last 15 minutes; signing failures throw. |
| `app/Support/Avatars` | Stores profile pictures on `AVATAR_DISK` and builds the versioned `/avatars/{user}` URL. |
| `app/Support/ExpenseCategories` | Fixed category groups used by validation and the expense form. |
| `app/Policies` | House view/update/manage-members. Expense view/create/update/delete. |
| `app/Http/Middleware/EnsureActiveHouse` | Alias `house.active`. Redirects to onboarding when there is no active, unarchived membership. Sets request attributes `membership` and `house`. |
| `app/Http/Middleware/EnsureNoActiveHouse` | Alias `house.none`. Redirects to the dashboard when the user already has an active house. |
| `app/Http/Middleware/EnsureHouseAdmin` | Alias `house.admin`. Aborts 403 unless the active membership is an admin. |
| `app/Console/Commands/GenerateRecurringExpenses` | `expenses:generate-recurring`. Run hourly by the Railway `scheduler` cron service; also registered in `routes/console.php` for `schedule:work`. |
| `resources/js/Pages` | Inertia pages: Welcome, Auth, Onboarding, Dashboard, Expenses, Payments, Housemates, Deposits, House/Settings, Profile. |
| `resources/js/Layouts` | `AuthenticatedLayout`, `GuestLayout`. |

Shared Inertia props from `HandleInertiaRequests`: `auth.user`, `house` (id, name, role, `is_admin`, payment instructions, description), `flash.status`, and `unread_notifications`.

---

## 2. Technical Design

### 2.1 Data model

Money on `expenses`, `expense_participants`, `deposits`, and `deposit_deductions` is `unsignedInteger` sen. The batch-payment tables `payments` and `payment_allocations` store ringgit as `decimal(10, 2)`. `ExpenseService` and the dashboard use sen. `PaymentController::store` converts sen to a decimal string through `Money::fromSen` when it writes a `Payment`.

Enums (backed strings):

| Enum | Values |
| --- | --- |
| `App\Enums\MemberRole` | `admin`, `housemate` |
| `App\Enums\MemberStatus` | `active`, `left` |
| `App\Enums\PaymentStatus` | `unpaid`, `pending_verification`, `paid` |
| `App\Enums\SplitMethod` | `equal`, `custom`, `percentage` |
| `App\Enums\DepositStatus` | `held`, `refunded`, `forfeited` |

`PaymentStatus::isOutstanding()` is true for every status other than `paid`.

#### `users`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `google_id` | string, nullable, unique | Set by `GoogleAuthController` |
| `name` | string | |
| `email` | string, unique | |
| `pending_email` | string, nullable | Requested new email, applied only after the signed link sent to it is opened |
| `avatar` | string, nullable | Google avatar URL |
| `email_verified_at` | timestamp, nullable | Google callback sets this if it was null |
| `password` | string, nullable | Null for Google-only accounts. Cast `hashed` on `User`. |
| `profile_picture` | string, nullable | Path on `AVATAR_DISK` (older rows may still be on the local `public` disk, which is read as a fallback) |
| `remember_token` | string | |
| `deleted_at` | timestamp, nullable | Set when the account was deleted (anonymised) |
| `created_at`, `updated_at` | timestamps | |

`User` implements `MustVerifyEmail`, and every route except the profile, avatar and auth screens requires a verified email. Changing the email does not take effect until the new address is confirmed (`pending_email`).

Accounts are never hard-deleted. `User::anonymise()` replaces the name and email, clears credentials, Google link, pictures, notifications and sessions, and sets `deleted_at`. The row stays so shared bills, deposits, payments and audit logs remain intact, and every `user_id` FK on those tables restricts deletion.

#### `password_reset_tokens`

| Column | Type |
| --- | --- |
| `email` | string, primary |
| `token` | string |
| `created_at` | timestamp, nullable |

#### `sessions`

| Column | Type |
| --- | --- |
| `id` | string, primary |
| `user_id` | FK, nullable, indexed |
| `ip_address` | string(45), nullable |
| `user_agent` | text, nullable |
| `payload` | longText |
| `last_activity` | integer, indexed |

Session lifetime is 120 minutes (`SESSION_LIFETIME`). `SESSION_ENCRYPT` defaults to false.

#### `houses`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `name` | string | Required |
| `address` | text, nullable | |
| `description` | text, nullable | Max 2000 on write |
| `rental_due_date` | string, nullable | Free-text due description, max 100 |
| `number_of_rooms` | unsigned tinyint, nullable | 1–50 when set |
| `house_code` | string(16), unique | Generated by `HouseCodeGenerator` |
| `house_code_enabled` | boolean, default true | Join requires this to be true |
| `payment_instructions` | text, nullable | Shown on the expense page |
| `created_by` | FK `users` | |
| `archived_at` | timestamp, nullable | Set when the last member leaves |
| `created_at`, `updated_at` | timestamps | |

#### `house_members`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `house_id` | FK `houses`, cascade delete | |
| `user_id` | FK `users`, restrict delete | |
| `role` | string | `admin` or `housemate` |
| `status` | string | `active` or `left` |
| `joined_at` | timestamp | |
| `left_at` | timestamp, nullable | |
| `room_type` | string, nullable | |
| `residence_start_date` | date, nullable | |
| `contract_end_date` | date, nullable | Must be on or after `residence_start_date` |
| `parking_lot_number` | string, nullable | |
| `created_at`, `updated_at` | timestamps | |

Indexes: `(house_id, status)`, `(user_id, status)`.

Partial unique index `house_members_one_active_house_per_user` on `user_id` where `status = 'active'`. A user can have many historical `left` rows and exactly one `active` row.

#### `expenses`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `house_id` | FK `houses`, cascade delete | |
| `name` | string | |
| `category` | string | One of `ExpenseCategories::all()` |
| `amount_sen` | unsigned integer | At least 1 |
| `year_month` | string(7) | `Y-m` |
| `description` | text, nullable | Max 2000 |
| `due_date` | date, nullable | |
| `notes` | text, nullable | Max 2000 |
| `split_method` | string | `equal`, `custom`, `percentage`. On PostgreSQL a check constraint enforces those three values. |
| `created_by` | FK `users` | |
| `receipt_path` | string, nullable | `documents` disk, directory `receipts` |
| `recurring_source_id` | FK expenses, nullable | Root bill of the recurring series this bill was generated from. Unique with `year_month`. |
| `is_recurring` | boolean, default false | |
| `recurrence_day_of_month` | unsigned tinyint, nullable | 1–31 when recurring |
| `created_at`, `updated_at` | timestamps | Indexed on `created_at` |
| `deleted_at` | timestamp, nullable | Soft deletes |

Index: `(house_id, year_month)`.

`Expense::isLocked()` is true when any participant is not `unpaid`. Locked expenses cannot be updated or deleted.

#### `expense_participants`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `expense_id` | FK `expenses`, cascade delete | |
| `user_id` | FK `users`, restrict delete | Unique with `expense_id` |
| `amount_sen` | unsigned integer | |
| `percentage` | decimal(5,2), nullable | Stored for percentage splits. Null on a remainder-only admin row. |
| `remainder_only` | boolean | True on the admin row that only absorbs leftover sen (not chosen as responsible). Recurring bills rebuild splits from the other rows. |
| `payment_status` | string | Indexed. `unpaid`, `pending_verification`, `paid` |
| `paid_at` | timestamp, nullable | |
| `verified_by` | FK `users`, nullable, null on delete | Admin who confirmed |
| `verified_at` | timestamp, nullable | |
| `payment_proof_path` | string, nullable | |
| `created_at`, `updated_at` | timestamps | |

#### `payments`

Written only by the batch settle-up action `PaymentController::store`.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `user_id` | FK `users`, restrict delete | |
| `house_id` | FK `houses`, nullable, null on delete | |
| `amount` | decimal(10,2) | Sum of selected shares, in ringgit |
| `receipt_path` | string | `documents` disk, directory `payment-receipts` |
| `notes` | text, nullable | |
| `paid_at` | timestamp | |
| `created_at`, `updated_at` | timestamps | |

#### `payment_allocations`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `payment_id` | FK `payments`, cascade delete | |
| `expense_participant_id` | FK `expense_participants`, cascade delete, unique | One allocation per share |
| `allocated_amount` | decimal(10,2) | That share in ringgit |
| `created_at`, `updated_at` | timestamps | |

#### `deposits`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `house_id` | FK `houses`, cascade delete | |
| `user_id` | FK `users`, restrict delete | Must be an active member at creation |
| `name` | string, default `''` | Defaults to "Security deposit" in the controller when blank |
| `amount_sen` | unsigned integer | |
| `status` | string | `held`, `refunded`, `forfeited` |
| `created_at`, `updated_at` | timestamps | |

Indexes: `(house_id, status)`, `(user_id, status)`.

`Deposit::netRefundableSen()` is `amount_sen` minus the sum of deduction sen. `isHeld()` is true only for `held`.

#### `deposit_deductions`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `deposit_id` | FK `deposits`, cascade delete | Indexed |
| `amount_sen` | unsigned integer | Cannot exceed remaining refundable sen |
| `description` | string | Required, max 255 |
| `created_at`, `updated_at` | timestamps | |

Deductions are rejected once the deposit is refunded or forfeited.

#### `audit_logs`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `house_id` | FK `houses`, cascade delete | Indexed with `created_at` |
| `expense_id` | FK `expenses`, nullable, null on delete | Indexed with `created_at` |
| `user_id` | FK `users`, nullable, restrict delete | Actor; null for system entries (generated recurring bills) |
| `action` | string | See actions below |
| `description` | string | Human-readable sentence |
| `created_at`, `updated_at` | timestamps | |

Actions written by `AuditLogger`: `expense_created`, `expense_updated`, `expense_generated`, `payment_pending`, `payment_confirmed`, `payment_rejected`. Marking an inactive share paid does not write an audit row.

#### `notifications`

Laravel database notifications. UUID primary key, `type`, morphs `notifiable`, `data` (text JSON), `read_at`, timestamps.

Payload fields used by the UI: `message`, `expense_name`, `amount_sen`, `actor_name`. The notification classes also store `expense_id`, `amount`, and `actor_id`.

#### Framework tables

`cache` and `cache_locks` back `CACHE_STORE=database`. `jobs`, `job_batches`, and `failed_jobs` back `QUEUE_CONNECTION=database`. Application notifications do not implement `ShouldQueue`, so payment notices are inserted directly and do not pass through `jobs`.

### 2.2 Routes

All application routes are web routes. Middleware `web` supplies session, cookies, and CSRF. Named routes below are the Ziggy names used by the Vue pages.

Health: `GET /up` (framework health route in `bootstrap/app.php`).

#### Guest

| Method | Path | Name | Handler |
| --- | --- | --- | --- |
| GET | `/` | — | Inertia `Welcome`. Props: `canLogin`, `canRegister`. |
| GET | `/auth/google` | `auth.google` | `GoogleAuthController@redirect` |
| GET | `/auth/google/callback` | `auth.google.callback` | `GoogleAuthController@callback` |
| GET | `/register` | `register` | `RegisteredUserController@create` |
| POST | `/register` | — | `RegisteredUserController@store` |
| GET | `/login` | `login` | `AuthenticatedSessionController@create` |
| POST | `/login` | — | `AuthenticatedSessionController@store`. Body: `email`, `password`, optional `remember`. |
| GET | `/forgot-password` | `password.request` | `PasswordResetLinkController@create` |
| POST | `/forgot-password` | `password.email` | `PasswordResetLinkController@store` |
| GET | `/reset-password/{token}` | `password.reset` | `NewPasswordController@create` |
| POST | `/reset-password` | `password.store` | `NewPasswordController@store` |

Login is rate-limited to 5 attempts per email and IP (`LoginRequest`). Google routes are `guest` only.

#### Authenticated, any house state

| Method | Path | Name | Handler |
| --- | --- | --- | --- |
| GET | `/profile` | `profile.edit` | `ProfileController@edit` |
| PATCH | `/profile` | `profile.update` | Body: `name`, `email`, optional image `profile_picture` (max 2048 KB) |
| DELETE | `/profile` | `profile.destroy` | Body: `password` (current password) |
| GET | `/notifications` | `notifications.index` | JSON `{ notifications: [...] }` |
| POST | `/notifications/{notification}/read` | `notifications.read` | Marks that user's notification read |
| GET | `/verify-email` | `verification.notice` | |
| GET | `/verify-email/{id}/{hash}` | `verification.verify` | `signed`, `throttle:6,1` |
| POST | `/email/verification-notification` | `verification.send` | `throttle:6,1` |
| GET | `/confirm-password` | `password.confirm` | |
| POST | `/confirm-password` | — | |
| PUT | `/password` | `password.update` | |
| POST | `/logout` | `logout` | |

#### Authenticated, no active house (`house.none`)

| Method | Path | Name | Body |
| --- | --- | --- | --- |
| GET | `/onboarding` | `onboarding` | — |
| POST | `/houses` | `houses.store` | `name` required. Optional `address`, `description` (max 2000), `rental_due_date` (max 100), `number_of_rooms` (1–50), `payment_instructions` (max 2000). |
| POST | `/houses/join` | `houses.join` | `house_code` required, max 16. 5 attempts per user and IP, then lockout. |

Both POSTs redirect to `dashboard`.

#### Authenticated, active house (`house.active`)

| Method | Path | Name | Who | Notes |
| --- | --- | --- | --- | --- |
| GET | `/dashboard` | `dashboard` | member | Query `month` as `Y-m`. Invalid values fall back to the current Kuala Lumpur month. |
| GET | `/expenses` | `expenses.index` | member | Redirects to `dashboard`, forwarding `month`. |
| GET | `/expenses/create` | `expenses.create` | admin | |
| GET | `/expenses/{expense}` | `expenses.show` | member | 404 if the expense is in another house. |
| GET | `/payments` | `payments.index` | member | Current user's shares only. |
| POST | `/payments` | `payments.store` | member | Batch settle-up. |
| POST | `/participants/{participant}/mark-paid` | `payments.mark-paid` | the participant | Optional proof file. |
| GET | `/housemates` | `housemates.index` | member | |
| GET | `/deposits` | `deposits.index` | member | Admins see every deposit. Housemates see their own. |
| GET | `/deposits/{deposit}/receipt` | `deposits.receipt` | admin or owner | PDF download. Only when status is `refunded` or `forfeited`. |
| POST | `/house/leave` | `house.leave` | member | Redirects to onboarding. |

Admin-only (`house.admin`), still inside `house.active`:

| Method | Path | Name | Notes |
| --- | --- | --- | --- |
| POST | `/expenses` | `expenses.store` | Creates the expense. |
| GET | `/expenses/{expense}/edit` | `expenses.edit` | Denied by policy when locked. |
| PUT | `/expenses/{expense}` | `expenses.update` | |
| DELETE | `/expenses/{expense}` | `expenses.destroy` | Soft delete. |
| POST | `/participants/{participant}/confirm` | `payments.confirm` | Pending only. |
| POST | `/participants/{participant}/reject` | `payments.reject` | Returns the share to `unpaid`. |
| POST | `/participants/{participant}/mark-inactive-paid` | `payments.mark-inactive-paid` | Unpaid share of a member who has left. |
| PATCH | `/housemates/{member}` | `housemates.update` | Tenant fields only. |
| DELETE | `/housemates/{member}` | `housemates.destroy` | Sets status `left`. Keeps payment history. |
| POST | `/house/transfer-admin` | `house.transfer-admin` | Body: `member_id`. |
| GET | `/house/settings` | `house.settings` | |
| PATCH | `/house/settings` | `house.update` | Same fields as create, except the code. |
| POST | `/house/code/regenerate` | `house.code.regenerate` | New code, re-enables joining. |
| POST | `/house/code/disable` | `house.code.disable` | Sets `house_code_enabled` false. |
| POST | `/deposits` | `deposits.store` | Body: `user_id`, `amount`, optional `name`. |
| POST | `/deposits/{deposit}/deductions` | `deposits.deductions.store` | Body: `amount`, `description`. |
| POST | `/deposits/{deposit}/refund` | `deposits.refund` | `held` → `refunded`. |
| POST | `/deposits/{deposit}/forfeit` | `deposits.forfeit` | `held` → `forfeited`. |

#### Expense write payload

`StoreExpenseRequest` and `UpdateExpenseRequest` (same rules, update authorizes `ExpensePolicy::update`):

| Field | Rules |
| --- | --- |
| `name` | required, string, max 255 |
| `category` | required, one of the category list in section 3 |
| `amount` | required string, `^\d+(\.\d{1,2})?$` (ringgit) |
| `year_month` | required `Y-m` |
| `description`, `notes` | optional, max 2000 |
| `due_date` | optional date |
| `split_method` | `equal`, `custom`, or `percentage` |
| `responsible_user_ids` | required array, min 1, integer ids |
| `custom_amounts` | optional map of user id → ringgit string |
| `percentages` | required when method is `percentage`. Each value up to two decimals. Sum must be exactly 100.00 (10,000 basis points). |
| `receipt` | optional file, max 5120 KB, `jpg`, `jpeg`, `png`, `pdf` |
| `is_recurring` | boolean |
| `recurrence_day_of_month` | required when recurring, integer 1–31 |

#### Batch payment payload

`POST /payments`:

| Field | Rules |
| --- | --- |
| `expense_participant_ids` | required array, min 1, distinct integers that exist |
| `expense_participant_ids.*` | must belong to the current user, be `unpaid`, and belong to the active house |
| `receipt` | required image, max 10240 KB |
| `notes` | optional string |

`POST /participants/{participant}/mark-paid` accepts an optional `payment_proof` with the same rules as an expense receipt (`DocumentStorage::RULES`).

### 2.3 Critical logic

#### Authentication

Session guard from Laravel Breeze. Passwords use bcrypt with `BCRYPT_ROUNDS=12`. Failed logins increment a rate limiter keyed by transliterated email and IP; the sixth attempt throws a lockout.

Google OAuth (`config/services.php` key `google`):

1. Redirect to Google. A cancelled or invalid-state callback returns to `/login` with an error.
2. Refuse the sign-in unless Google reports the email as verified (`email_verified`).
3. Look up `users.google_id`, then `users.email`.
4. Create a user when neither matches. `password` stays null. Name falls back to `Google User`.
5. When linking to an existing account whose email was never verified, drop its password, remember token, sessions and reset tokens first (prevents pre-account takeover). Then set `google_id`, `avatar` and `email_verified_at`.
6. `Auth::login`, regenerate the session, and redirect to the intended page or `/dashboard`.

`EnsureActiveHouse` then sends a user with no house to `/onboarding`.

#### One house at a time

`HouseMembershipService::assertNoActiveHouse` blocks create and join when `User::activeMembership` exists. The partial unique index is the database backstop. Joining a house the user previously left reactivates that `house_members` row (role housemate, `left_at` null, new `joined_at`) instead of inserting a second row.

House codes are `Str::password(10, symbols: false)`. Join requires `house_code_enabled` and `archived_at` null. A wrong code counts toward the join rate limit.

#### Leaving, removal, and admin transfer

- A non-admin can leave immediately. Status becomes `left` and `left_at` is set. Outstanding shares stay on the expense.
- An admin with other active members must transfer the role first (`transferAdmin` swaps `admin` and `housemate` in one transaction).
- The last active member leaving archives the house and disables the code.
- Removing a member uses the same `left` status. The admin cannot be removed until the role is transferred.
- `hasOutstandingBalance` is exposed to the housemates page. It does not block leave. It reports unpaid and pending shares so the UI can warn.

#### Expense splits (`SplitCalculator`)

All arithmetic is integer sen.

**Equal.** `intdiv(total, count)` per responsible user. Leftover sen is added to the current admin. If the admin was not in the responsible list, they are added as a participant for the leftover only.

**Custom.** Every positive share is kept. The sum must equal `amount_sen`. Zero amounts are dropped.

**Percentage.** Each percentage string is converted to basis points (`40.5` → `4050`, `100` → `10000`). The sum must be exactly 10,000. Each share is `intdiv(points * totalSen, 10000)`. Leftover sen goes to the admin, who is added if they had no percentage. On edit, responsible ids for a percentage expense are participants whose `percentage` is not null, so a remainder-only admin row is not treated as originally responsible.

`ExpenseService` rejects responsible ids that are not active members of the house. Create and update run in a database transaction. Update deletes participants and recreates them. Both write an audit log.

#### Payment state machine

```
unpaid --mark paid / batch pay--> pending_verification --confirm--> paid
                                         |
                                         +--reject--> unpaid
unpaid --admin, member has left--> paid
```

Rules in `ExpenseService`:

- `markPaid` requires the caller to own the share and to be an active member of that house. Only `unpaid` shares move. Proof is optional and stored on the `documents` disk under `proofs`. The previous file is deleted after commit, and only if no other share or payment uses it.
- Batch `PaymentController::store` requires every selected share to be the caller's unpaid share in the active house. It stores one image on the `documents` disk, creates one `payments` row and one `payment_allocations` row per share, and sets each share to `pending_verification` with the same `payment_proof_path`.
- `confirm` and `reject` require `pending_verification`. Confirm sets `verified_by` and `verified_at`. Reject clears `paid_at`, `verified_by`, and `verified_at`.
- `markInactivePaid` requires `unpaid` and a membership that exists and is not active.

Each pending, confirm, and reject action notifies through the database channel:

| Event | Class | Recipient |
| --- | --- | --- |
| Share marked paid | `PaymentPendingNotification` | Active house admin |
| Admin confirms | `PaymentConfirmedNotification` | The housemate |
| Admin rejects | `PaymentRejectedNotification` | The housemate |

`PaymentController` looks up the admin with `House::activeAdmin()`.

An expense locks when any participant leaves `unpaid`. `ExpensePolicy::update` and `ExpensePolicy::delete` both require an active admin of that house and an unlocked expense.

#### Recurring expenses

In production the Railway `scheduler` cron service runs `php artisan expenses:generate-recurring` every hour at minute 5. `routes/console.php` also schedules it hourly in `Asia/Kuala_Lumpur` with `withoutOverlapping()` and `onOneServer()`, which applies wherever `schedule:work` or `schedule:run` is used instead (local development, or a paid Railway plan). Running it directly is safe: it is idempotent within a month and the unique index below blocks duplicates.

A series is a root bill (`recurring_source_id` null) plus every bill generated from it (`recurring_source_id` = root id). A unique index on `(recurring_source_id, year_month)` rules out duplicate months. For each series, `RecurringExpenseGenerator` takes the latest bill before the current month as the template; if that bill has `is_recurring` off, the series stops.

- **Due day:** `min(recurrence_day_of_month, days in month)`, so a 31st bill lands on 28/29 February and 30 April. A bill is created on the first run on or after that day, so a missed run is caught up later in the same month. A month the admin deleted (soft-deleted) is not recreated.
- **Participants:** rebuilt with `SplitCalculator` from members who are still active. Equal splits divide among the remaining responsible housemates. In custom and percentage splits, a departed housemate's amount or percentage goes to the current admin. Leftover sen still goes to the admin (`remainder_only` row).
- **Skipped:** archived houses, houses without an active admin, and templates without a recurrence day. One failing series is logged and does not stop the others.
- **Audit:** each generated bill gets an `expense_generated` audit entry with no user (shown as "Rumah (automatic)"), noting any departed housemates.

Receipts and proofs are not copied, statuses start `unpaid`, and `due_date` uses the clamped day. `--date=Y-m-d` runs the command as of another Kuala Lumpur date.

#### Deposits

Admins record a held deposit for an active member. Further deductions are allowed only while `held`, and only up to `netRefundableSen()`. Refund and forfeit are one-way transitions from `held`. The PDF receipt (`deposit-receipt-{id}.pdf`) includes house name, tenant name, original amount, each deduction, and the final net amount. It is available to the admin and to the deposit owner, and only after the deposit is closed.

#### Dashboard totals

For the selected `year_month`:

- Household total is the sum of expense `amount_sen`.
- Household paid is the sum of participant sen in status `paid`. Outstanding is total minus paid.
- "My" totals use the current user's participant rows. "My outstanding" uses `isOutstanding()`, so pending verification still counts as outstanding.
- Admins also receive per-member totals and the participant list on each expense. Housemates receive an empty participant list on the dashboard payload.
- `my_deposit` is the caller's net held deposits. `total_held_deposits` is the house sum, and is 0 for non-admins.

#### Categories

From `App\Support\ExpenseCategories`:

- Fixed Expenses: House Rent, WiFi / Internet
- Utilities: Electricity, Water, Gas
- Maintenance: Aircond Maintenance, Plumbing, Repairs, Cleaning
- Household: Household Items, Cleaning Supplies, Kitchen Supplies
- Other: Indah Water, Miscellaneous, Other

---

## 3. Software Requirements Specification

### 3.1 Personas and roles

The code defines two membership roles and three access states.

| Persona | How the code recognizes them | What they can do |
| --- | --- | --- |
| Guest | No session | Welcome, register, log in, Google sign-in, password reset. |
| New member | Authenticated, `activeMembership` is null | Onboarding: create a house (becomes admin) or join with a code (becomes housemate). Profile and notifications. |
| Housemate | `house_members.role = housemate`, `status = active` | Dashboard, own payment history, mark own shares paid, batch settle-up, view own deposits and closed-deposit receipts, view housemates, leave the house, edit own profile. |
| House admin | `house_members.role = admin`, `status = active`, and `HouseMember::isAdmin()` | Everything a housemate can do, plus expenses, payment confirmation, inactive-share write-off, member removal, admin transfer, house settings and house code, and the full deposit ledger. |
| Former member | `status = left` | No longer passes `house.active`. Their participant rows and deposit rows remain. |

`HousePolicy`: view requires an active membership of that house. Update and manage-members require that membership to be admin.

`ExpensePolicy`: view requires an active membership of the expense's house. Create requires an admin membership. Update and delete require admin, same house, and an unlocked expense.

There is exactly one admin transition path: `HouseMembershipService::transferAdmin`. Creating a house assigns admin to the creator. Joining assigns housemate.

### 3.2 Functional requirements

#### Identity

- FR-1. Register with name, email, and password (`RegisteredUserController`).
- FR-2. Log in with email and password, optional remember-me. Lock out after 5 failures.
- FR-3. Log in or register through Google. Match `google_id`, then email.
- FR-4. Request a password reset, set a new password, confirm the current password, and change the password while authenticated.
- FR-5. Edit name and email. A new email clears `email_verified_at`.
- FR-6. Upload a profile picture (image, max 2 MB) stored on `AVATAR_DISK`. Replacing a picture deletes the previous file. Only the user and people who share or shared a house with them can load it.
- FR-7. Delete the account after confirming the current password. The account is anonymised, not removed, so shared financial history survives.
- FR-8. Log out.

#### House membership

- FR-9. Create a house with name and optional address, description, rental due text, room count, and payment instructions. The creator becomes the active admin. A unique house code is generated and enabled.
- FR-10. Join an unarchived house with an enabled code. Reactivate a previous membership of that house if one exists.
- FR-11. Refuse create and join while the user already has an active house.
- FR-12. Rate-limit join attempts to 5 per user and IP.
- FR-13. Show house settings to the admin, including the current code and whether it is enabled.
- FR-14. Update house settings.
- FR-15. Regenerate the code and re-enable it, or disable the current code.
- FR-16. List members, active first, with email, role, status, join date, outstanding sen, room, residence dates, and parking lot.
- FR-17. Admin updates tenant details: room type, residence start, contract end, parking lot.
- FR-18. Admin removes an active non-admin. Historical payments stay.
- FR-19. Admin transfers the admin role to another active member.
- FR-20. A member leaves. An admin with other active members must transfer first. The last member archives the house and disables the code.
- FR-21. The housemates page reports whether the current user still has an outstanding balance.

#### Expenses and payments

- FR-22. Admin creates an expense in a month, in a known category, with an optional description, due date, notes, and receipt.
- FR-23. Admin chooses equal, custom, or percentage split and the responsible active housemates.
- FR-24. Admin marks an expense recurring on a day of the month. An hourly command creates the new month's bill on or after that day (clamped to month end), rebuilding the split from active members.
- FR-25. Members open an expense and see each share, status, and proof link.
- FR-26. The expense page shows payment instructions from the house and the audit log.
- FR-27. Admin edits or soft-deletes an expense only while every share is unpaid.
- FR-28. A housemate marks their own unpaid share paid, with optional proof.
- FR-29. A housemate submits one receipt against several of their unpaid shares (`POST /payments`).
- FR-30. Admin confirms or rejects a share that is pending verification.
- FR-31. Admin marks an unpaid share paid when that housemate is no longer active.
- FR-32. The payer sees unpaid shares and payment history on `/payments`.
- FR-33. Dashboard shows the selected month: household total, paid, outstanding, the user's own figures, unpaid expense count, and active member count. Admins also see per-housemate outstanding amounts.

#### Deposits

- FR-34. Admin records a held deposit for an active housemate.
- FR-35. Admin adds a deduction with a description, limited to the remaining refundable amount, only while the deposit is held.
- FR-36. Admin refunds or forfeits a held deposit. Further deductions are refused.
- FR-37. Admin or the deposit owner downloads a PDF receipt after refund or forfeit.
- FR-38. Housemates see only their own deposits. Admins see all deposits in the house.
- FR-39. Dashboard shows the user's net held deposit. Admins also see the house total of net held deposits.

#### Notifications and audit

- FR-40. The active admin receives a database notification when a share is marked paid.
- FR-41. The housemate receives a database notification when their share is confirmed or rejected.
- FR-42. Unread notifications are shared on every Inertia response. `GET /notifications` returns the same payload as JSON. `POST /notifications/{id}/read` marks one read.
- FR-43. Audit log entries are stored for expense creation, expense update (amount and split-method changes called out), payment pending, payment confirmed, and payment rejected. The expense show and edit pages render them.

### 3.3 Non-functional requirements observed in the code

#### Security

- Session authentication with CSRF on web routes. There is no JWT and no token API.
- Passwords are hashed. `password` and `remember_token` are hidden on `User`.
- Login and house-join are rate-limited (5 attempts). Email verification routes are throttled to 6 per minute.
- Authorization is enforced in three places: route middleware, policies, and service-level checks (share ownership, active membership, house id match). Cross-house expense and deposit access returns 404.
- House codes are unguessable 10-character strings and can be disabled or rotated.
- One active house per user is enforced in the service and by a partial unique index.
- Receipts, proofs and batch receipts go to the private `documents` disk and are only exposed as 15-minute signed URLs. There is no permanent-URL fallback, and models do not serialize file URLs.
- The app trusts forwarded headers from the proxy in front of it (`trustProxies(at: '*')` in `bootstrap/app.php`), so rate limits key on the real client IP and HTTPS is detected. Do not expose the app directly to the internet without that proxy.
- Profile pictures are on the public disk and exposed through `asset('storage/...')`.
- Production forces HTTPS (`AppServiceProvider`).
- Google OAuth credentials come from `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI`.
- Account deletion requires the current password.
- The app does not configure a CORS layer for a public API. Browser access is same-origin Inertia.
- `SESSION_ENCRYPT` is false in `.env.example`. Session payload lives in the `sessions` table.

#### Performance

- Dashboard loads one month of expenses with participants, not the full history.
- Indexes exist for house membership lookups, `(house_id, year_month)` on expenses, `expenses.created_at`, `expense_participants.payment_status`, deposit status, and audit logs by house and expense.
- Split math is integer division. Percentage leftovers are assigned to the admin so displayed shares sum to the expense total.
- `Deposit::deductedSen()` uses `withSum` when the dashboard has already aggregated deductions.
- Vite prefetch concurrency is 3.
- The dashboard computes household and per-member totals in PHP over the month's collection. That is appropriate for a single house and a single month. It is the hot path if a house accumulates a very large number of expenses in one `year_month`.
- Signed URLs for documents are generated per participant on the expense page (a signing call each).

#### Scalability and operations

- One application process serves HTTP. Horizontal scaling requires a shared database, a shared session store (already the database), and a shared S3-compatible bucket. SQLite, the default, is single-node.
- Cache and queue tables are migrated. Payment notifications are synchronous database inserts, so a queue worker is not required for the payment flow.
- Recurring billing depends on the `scheduler` cron service. Without it, recurring expenses are not created.
- Soft-deleted expenses remain in the database. Left members remain. Audit logs are append-only from the application code.
- There is no Dockerfile, Compose file, or platform manifest in the repository. Deployment is a standard Laravel + Vite build.
- Logging defaults to the `stack` / `single` channel at `debug` in `.env.example`.

---

## 4. Runbook and Deployment

### 4.1 Prerequisites

- PHP 8.4.1 or newer, with extensions Laravel 13 expects (ctype, curl, dom, fileinfo, mbstring, openssl, pdo, sqlite, tokenizer, xml).
- Composer 2.
- Node.js and npm, new enough for Vite 8 and the lockfile.
- SQLite for local development; PostgreSQL for production.
- Optional locally: a Google OAuth client, and an S3-compatible bucket (the `documents` disk) for receipt upload. Both the bucket and a working mailer are required in production.

Environment variables in `.env.example`:

| Variable | Local default | Purpose |
| --- | --- | --- |
| `APP_NAME` | `Rumah` | Shown in mail and `VITE_APP_NAME` |
| `APP_ENV` | `local` | `production` enables forced HTTPS |
| `APP_KEY` | empty | `php artisan key:generate` |
| `APP_DEBUG` | `true` | |
| `APP_URL` | `http://localhost:8000` | Used in storage URLs and the Google redirect default |
| `APP_TIMEZONE` | `Asia/Kuala_Lumpur` | Application timezone. Recurring generation also hardcodes this timezone. |
| `BCRYPT_ROUNDS` | `12` | |
| `LOG_CHANNEL` / `LOG_STACK` / `LOG_LEVEL` | `stack` / `single` / `debug` | |
| `DB_CONNECTION` | `sqlite` | Use `pgsql` in production (MySQL is not supported) |
| `DB_PERSISTENT` | `false` | `true` in production adds `PDO::ATTR_PERSISTENT` to the `pgsql` connection, so each FrankenPHP thread reuses its database connection instead of a new TCP + TLS + auth handshake per request. Only with Supabase's **session** pooler (port 5432), never transaction mode (6543). Ignored by SQLite. |
| `SESSION_DRIVER` | `database` | Requires the `sessions` migration |
| `SESSION_LIFETIME` | `120` | Minutes |
| `BROADCAST_CONNECTION` | `log` | No broadcast feature is implemented |
| `FILESYSTEM_DISK` | `documents` | Default disk: the private documents disk (local storage when `DOCUMENTS_STORAGE=local`, the bucket in production). App code always names its disk explicitly, so this only affects framework defaults. |
| `AVATAR_DISK` | `public` | Profile picture disk. Must be `documents` in production. |
| `DOCUMENTS_STORAGE` | `local` | `local` keeps receipts and proofs in `storage/app/private/documents`, served through signed links, so local development never touches the bucket. Leave unset in production (S3-compatible bucket). |
| `QUEUE_CONNECTION` | `database` | |
| `CACHE_STORE` | `database` | |
| `MAIL_MAILER` | `log` | Verification, email-change and password-reset mail is written to the log locally. `brevo` in production. |
| `BREVO_API_KEY` | empty | Brevo API key (`services.brevo.key`), production only. Leave empty locally so development can never send real mail. |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_URL`, `AWS_USE_PATH_STYLE_ENDPOINT` | region `ap-southeast-1`, path-style `true` | The private `documents` bucket |
| `SESSION_SECURE_COOKIE` | unset | Set `true` in production |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | redirect `${APP_URL}/auth/google/callback` | Socialite |

Do not commit `.env`.

### 4.2 Local setup

From a clone of this repository:

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install
npm run build
```

`composer setup` does the same sequence: copy `.env` if missing, generate the key, migrate, `npm install --ignore-scripts`, and `npm run build`.

Seed a login (email `test@example.com`, password `password`, from `UserFactory`):

```sh
php artisan db:seed
```

The seeder creates that user only. It does not create a house.

Run the app. `composer run dev` executes `php artisan dev` with Composer's process timeout disabled. That is the intended one-command development loop (HTTP server, Vite, and the framework's dev companions).

Two-process equivalent:

```sh
php artisan serve
npm run dev
```

Open `APP_URL` (`http://localhost:8000` by default).

Google sign-in needs the three `GOOGLE_*` variables and a matching authorized redirect URI. Receipt and proof upload needs the `AWS_*` variables pointing at a reachable S3-compatible endpoint. With `AVATAR_DISK=public`, profile pictures stay on local disk and need no bucket.

To generate recurring expenses while developing:

```sh
php artisan expenses:generate-recurring
php artisan expenses:generate-recurring --date=2026-10-18
```

### 4.3 Production deployment (Railway)

Production runs on Railway with **PostgreSQL** (required) and an S3-compatible private bucket. The `.env.example` file ends with a commented production section to copy from.

1. **Services.** Create three Railway services from this repository plus a PostgreSQL database:
   - **web:** serves HTTP. Build: `composer install --no-dev --optimize-autoloader && npm ci && npm run build`. Pre-deploy/release command: `php artisan migrate --force`.
   - **scheduler:** a **cron service** from the same repository and variables. Cron schedule **`5 * * * *`** (minute 5 of every hour, UTC), start command **`php artisan expenses:generate-recurring`**. Railway starts the container, the command runs and exits, and the container stops (restart policy NEVER).
     - *Why not `schedule:work`:* Railway's Free plan requires `sleepApplication` (Serverless) on every service without a cron schedule, and a sleeping service never runs an always-on scheduler.
     - *Why not `schedule:run`:* a cron container can start a minute or two late, and `schedule:run` only runs tasks due in the current minute, so it could silently skip the hourly task. Calling the command directly avoids that; missed runs are caught up within the month.
     - *On a paid plan* you can instead run `php artisan schedule:work` as an always-on service with Serverless off. Run one or the other, never both.
     - A new scheduled task added to `routes/console.php` does not run in production on this setup until it gets its own cron service (or you switch to `schedule:work`).
   - **PostgreSQL:** set `DB_CONNECTION=pgsql` and `DB_URL=${{Postgres.DATABASE_URL}}` on both services.
2. **Variables** (both services): `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` (from `php artisan key:generate --show`), `APP_URL=https://<host>`, `APP_TIMEZONE=Asia/Kuala_Lumpur`, `SESSION_SECURE_COOKIE=true`, `LOG_STACK=stderr` (otherwise Laravel logs to a file inside the container, which Railway's logs never show and each deploy wipes), `FILESYSTEM_DISK=documents`, `AVATAR_DISK=documents`, all `AWS_*` bucket variables, `MAIL_MAILER=brevo` with `BREVO_API_KEY` and a Brevo-verified `MAIL_FROM_ADDRESS`, and `GOOGLE_*` with `GOOGLE_REDIRECT_URI=https://<host>/auth/google/callback`.
3. **Mail must work before launch.** Every app route requires a verified email, so unverified users are stuck until verification mail arrives. Email changes and password resets also need it.
   - Mail goes through **Brevo's HTTPS API** (port 443), not SMTP. Railway's Free plan blocks outbound SMTP, so a Gmail or other SMTP mailer can silently fail to send from production.
   - `AppServiceProvider` registers the `brevo` transport with `Mail::extend()`, building the DSN from its parts (`new Dsn('brevo+api', 'default', $key)`) so special characters in the key can't break URI parsing. If `MAIL_MAILER=brevo` is set without `BREVO_API_KEY`, sending fails with an explicit error instead of a vague transport one.
   - In Brevo: create an API key (SMTP & API → API keys) and verify the sender address or domain used as `MAIL_FROM_ADDRESS`; Brevo rejects mail from unverified senders.
   - Check it after deploying by triggering a password reset for a test account and watching `railway logs` for errors.
4. **Storage.** Railway's filesystem is wiped on every deploy, so nothing persistent may live on local disk. Receipts, proofs and profile pictures all go to the bucket; `storage:link` is not needed. Keep the bucket private.
5. **HTTPS and proxy.** Railway terminates TLS. `bootstrap/app.php` trusts the forwarded headers and `AppServiceProvider` forces https URLs in production.
   - **Security headers:** `App\Http\Middleware\SecurityHeaders` (web group) adds `X-Frame-Options: SAMEORIGIN`, `Content-Security-Policy: frame-ancestors 'self'` (appended to any existing policy), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` and `Permissions-Policy: camera=(), microphone=(), geolocation=()`. `Strict-Transport-Security: max-age=31536000; includeSubDomains` is only sent over HTTPS or in production, so local HTTP development is unaffected. It also strips `X-Powered-By`.
   - **`php.ini`:** Railpack replaces its default `php.ini` with a project-root `php.ini`, without merging. Ours is Railpack's full default with only `expose_php = Off`. Keep the rest, and re-copy Railpack's current default when upgrading.
   - **Runtime:** Railpack runs FrankenPHP in classic `php_server` mode (not Octane) with a few long-lived PHP threads, which is what lets `DB_PERSISTENT=true` reuse connections.
6. **Caches** on boot of the web service, after migrations:

```sh
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

7. A queue worker is optional: notifications are written in the request. If you queue mail later, add a worker service running `php artisan queue:work`.

The only scheduled command is `expenses:generate-recurring`, hourly. Check its runs and trigger one off-schedule with:

```sh
railway cron list --service scheduler
railway cron run --service scheduler --yes
railway logs -s scheduler
```

A healthy run logs `Generated N recurring expense(s).` and exits in a few seconds.

### 4.4 Maintenance

#### Tests

PHPUnit uses an in-memory SQLite database by default (`phpunit.xml`), array cache, array session, and the sync queue. CI also runs the whole suite on PostgreSQL 16, which matters: SQLite ignores row locks, and PostgreSQL rejects some locking queries SQLite accepts. To run it against PostgreSQL locally, export `DB_CONNECTION=pgsql` plus `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` and an empty `DB_URL` before `php artisan test`.

```sh
composer test
php artisan test
php artisan test --filter=SplitCalculatorTest
composer analyse          # Larastan, level 6
npm test                  # Vitest (frontend guards and error banner)
npx vue-tsc --noEmit
```

`.github/workflows/ci.yml` runs all of the above, Pint, `composer audit` and `npm audit` on every push to `main` and every pull request.

#### Payment ledger

`php artisan payments:reconcile` checks that every batch payment's `amount_sen` equals the sum of its allocations and that each allocation equals its share. It exits non-zero and lists the payments that do not reconcile.

Suites that cover the domain:

| Test | What it locks in |
| --- | --- |
| `tests/Unit/SplitCalculatorTest.php` | Equal, custom, and percentage sen math |
| `tests/Feature/CrossHouseAccessTest.php` | Every house-scoped route denied to another house's admin, with nothing changed |
| `tests/Feature/StateTransitionLockingTest.php` | Payment, deposit and expense transitions re-checked under row locks |
| `tests/Feature/HouseFlowTest.php` | Create, join, leave, archive |
| `tests/Feature/HouseTenantDetailsTest.php` | Tenant fields on members |
| `tests/Feature/ExpensePaymentTest.php` | Expense and single-share payment flow |
| `tests/Feature/BatchPaymentTest.php` | Multi-share settle-up |
| `tests/Feature/RecurringExpenseTest.php` | Month-end clamping, catch-up, departed members, archived houses, series uniqueness, schedule registration |
| `tests/Feature/DepositLedgerTest.php` | Held, deduction, refund, forfeit, receipt |
| `tests/Feature/DocumentUploadTest.php` | Receipt and proof storage |
| `tests/Feature/AuditLogTest.php` | Audit rows |
| `tests/Feature/PaymentNotificationTest.php` | Database notifications |
| `tests/Feature/Auth/GoogleAuthTest.php` | Google callback linking |
| `tests/Feature/Auth/*` | Breeze registration, login, verification, password |
| `tests/Feature/ProfileTest.php` | Profile update |

#### Database

```sh
php artisan migrate
php artisan migrate:status
php artisan db:seed
```

`DatabaseSeeder` inserts one verified user, `test@example.com` / `password`. Factories for houses, members, expenses, participants, and deposit deductions exist for tests and are not called by the seeder.

#### Logs and health

```sh
php artisan pail
tail -f storage/logs/laravel.log
```

`GET /up` is the health endpoint. Mail sent with `MAIL_MAILER=log` appears in the same log.

Failed queue jobs, if a worker is introduced later:

```sh
php artisan queue:failed
php artisan queue:retry all
```

#### Recurring bills

Missed runs inside the current month are caught up automatically on the next hourly cron run. To backfill an earlier month, run the command as of a date in that month (locally with production variables via `railway run`, or with `railway cron run` for the current date):

```sh
php artisan expenses:generate-recurring --date=YYYY-MM-DD
```

The unique `(recurring_source_id, year_month)` index guarantees at most one bill per series per month, however often the command runs.

#### Formatting

```sh
vendor/bin/pint
```
