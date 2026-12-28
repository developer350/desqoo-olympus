# Desqoo Olympus

**Desqoo Olympus** is a Production Management ERP web application (internal/repository project name: **Desqoo Sparta**, default database: `sparta_colt`) built with Laravel 12, Inertia.js, Vue 3, TypeScript, and Tailwind CSS.

---

## Tech Stack

- **Backend:** PHP 8.2+, Laravel 12, Inertia Laravel 2 (`inertiajs/inertia-laravel`)
- **Frontend:** Vue 3, TypeScript, Inertia.js (`@inertiajs/vue3`), Tailwind CSS 4, Lucide Icons (`lucide-vue-next`), SweetAlert2
- **Build & Tooling:** Vite 7, `vue-tsc`, Laravel Pint (`laravel/pint`)
- **Testing:** Pest 3, PHPUnit 11 (SQLite `:memory:` via `phpunit.xml`)

---

## Features

### Authentication & Account Security
- **Auth Flows:** Sign in, sign out, forgot password, and password reset flows.
- **Rate Limiting:** `throttle:20,1` on login (`POST /login`), `throttle:5,1` on password reset requests/updates (`POST /forgot-password`, `POST /reset-password`), plus `throttle:admin-bulk-users` and `throttle:admin-reset-link` (10 req/min) for admin user actions.
- **Active-User & Session Enforcement:** `EnsureUserIsActive` (`active`) middleware verifies `is_active`, non-deleted status, and `session_version` on every authenticated request, invalidating stale sessions on deactivation, deletion, email changes, password resets, and role downgrades/non-admin role changes.
- **Password & Session Policy:** Default password complexity requires at least 8 characters with mixed case and numbers; "Remember me" sessions last 30 days (`43200` minutes).
- **HTTP Security & Host Protection:** `SecurityHeaders` middleware applies `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Permissions-Policy`, `Referrer-Policy` (`no-referrer` on reset-password routes, `strict-origin-when-cross-origin` otherwise), `Strict-Transport-Security` (when HTTPS or in production), and `Cache-Control: no-store, private` on authenticated/sensitive auth routes. Password reset URLs are generated from `APP_URL` via `SpartaResetPasswordNotification`, and `trustHosts()` is configured in production using the host parsed from `APP_URL` (ensure `APP_URL` includes a valid scheme and host, e.g., `https://...`).

### Dashboard
- **Layout & Navigation:** Collapsible desktop sidebar, responsive mobile drawer, and notification dropdown.
- **Production Overview:** KPI cards, 7-Day / By-Shift SVG bar chart, order status breakdown, machine performance, recent production orders, and recent activities (currently backed by static demo data in `resources/js/data/dashboardDemo.ts`).

### User Management & RBAC
- **Directory:** Summary cards, search, role/status/per-page filters, sorting, and pagination.
- **Create & Edit:** Modal-based user creation and editing with server-side validation.
- **Roles & Permissions:** 6 roles (`super_admin`, `admin`, `production_manager`, `supervisor`, `operator`, `viewer`) governed by `UserPolicy`.
- **Single & Bulk Actions:** Activate, deactivate, send reset link, and soft delete — available individually or in bulk via `POST /users/bulk` (`activate`, `deactivate`, `send_reset_link`, `delete`, throttled with `throttle:admin-bulk-users`), plus admin-triggered reset links via `POST /users/{user}/send-reset-link` (`throttle:admin-reset-link`).
- **Safeguards & Notifications:** Soft deletes, last-active Super Admin and system user (`is_system`) protection, and automated emails via `UserActivatedMail`, `UserDeactivatedMail`, and `ResetPasswordMail`.

### Planned Modules (`resources/js/config/navigation.ts`)
- **Production:** Production Orders, Pre-Production, Cutting Optimisation, Off-Cut Management, Production Planning, Production Scheduling, Shop Floor
- **Quality & Packing:** Quality Control, Packing & Labelling
- **Inventory:** Production Inventory
- **Analytics:** Production Reports
- **Configuration:** Masters, Machine Maintenance

---

## Architecture & Routes Overview

### Key Directories
- **Backend (`app/`):**
  - `app/Http/Controllers/` — `Auth/*`, `DashboardController`, `UserController`
  - `app/Http/Middleware/` — `EnsureUserIsActive`, `HandleInertiaRequests`, `SecurityHeaders`
  - `app/Http/Requests/` — `Auth/*` (`LoginRequest`, `ForgotPasswordRequest`, `ResetPasswordRequest`) and `Users/*` (`StoreUserRequest`, `UpdateUserRequest`, `BulkUserActionRequest`)
  - `app/Policies/` — `UserPolicy`
  - `app/Services/` — `BulkUserActionService`, `UserSessionManager`
  - `app/Enums/` — `UserRole`, `UserBulkAction`
  - `app/Models/` — `User`
  - `app/Mail/` — `ResetPasswordMail`, `UserActivatedMail`, `UserDeactivatedMail`
  - `app/Notifications/` — `SpartaResetPasswordNotification`
- **Frontend (`resources/js/`):**
  - `Layouts/`, `Pages/`, `Components/`, `Composables/`, `config/`, `data/`, `lib/`, `types/`

### Key Routes (`routes/web.php` & `bootstrap/app.php`)
- `GET /` — Redirects authenticated users to `/dashboard` and guests to `/login`.
- `GET /up` — Laravel health check endpoint.
- **Guest (`guest`):** `/login`, `/forgot-password`, `/reset-password/{token}`, `/reset-password`.
- **Authenticated & Active (`auth`, `active`):** `/dashboard`, `/users` (resource index/store/update/destroy), `POST /users/bulk`, `POST /users/{user}/send-reset-link`, `POST /logout`.

---

## Requirements & Local Setup

### Requirements
- PHP `>= 8.2`
- Composer
- Node.js & npm
- MySQL, PostgreSQL, or SQLite

### Setup Steps
Run the automated setup script (note: `composer run setup` runs `migrate --force` without seeding; run `php artisan db:seed` afterward for local development):
```bash
composer run setup
php artisan db:seed
```

Or set up manually:
```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
```

### Environment & Seeding Notes
- **`.env.example` defaults:** `APP_NAME="Desqoo Olympus"`, `DB_DATABASE=sparta_colt`, `MAIL_MAILER=log`. Update `DB_*` and `APP_URL` in `.env` for your local environment.
- **`DatabaseSeeder`:** Only runs in `local` and `testing` environments. It seeds the initial Super Admin using `SEED_ADMIN_EMAIL` (default `admin@desqoosparta.local`) and `SEED_ADMIN_PASSWORD` environment variables.

### Running Development Servers
```bash
composer run dev
```
Or run the backend and Vite dev server separately:
```bash
php artisan serve
npm run dev
```

---

## Scripts, Testing & Code Quality

- **Build production assets & typecheck:**
  ```bash
  npm run build
  ```
  *(Runs `vue-tsc --noEmit && vite build`)*
- **Typecheck only:**
  ```bash
  npm run typecheck
  ```
  *(Runs `vue-tsc --noEmit`)*
- **Run test suite (Pest / PHPUnit under `tests/Unit` and `tests/Feature`):**
  ```bash
  php artisan test
  # or
  composer run test
  ```
- **Format PHP code (Laravel Pint):**
  ```bash
  ./vendor/bin/pint
  ```

---

## Ongoing Threads

All ongoing development threads, architectural decisions, security/QA follow-ups, and verification updates are tracked chronologically in [THREADS.md](THREADS.md).

---

## License

This project is licensed under the [MIT License](https://opensource.org/licenses/MIT).
