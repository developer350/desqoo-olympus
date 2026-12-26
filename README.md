# Desqoo Olympus

**Desqoo Olympus** is a Production Management ERP application built with Laravel 12, Inertia.js, Vue 3, TypeScript, and Tailwind CSS.

## Tech Stack

- **Backend:** PHP 8.2+, Laravel 12, Inertia Laravel 2
- **Frontend:** Vue 3, TypeScript, Inertia.js, Tailwind CSS 4, Lucide Icons, SweetAlert2
- **Build & Tooling:** Vite 7, `vue-tsc`
- **Testing:** Pest 3, PHPUnit 11

## Features

### Currently Implemented
- **Authentication & Account Security:** Sign in, sign out, forgot password, and password reset flows with rate limiting and active-user middleware.
- **Dashboard:** Production management overview shell with collapsible desktop navigation and responsive mobile drawer.
- **User Management:** User directory, create/edit user modal, role permissions, account status management, and admin-triggered password reset links.

### Planned Modules (Navigation & Route Scaffolding)
- **Production:** Orders, Pre-Production, Cutting Optimisation, Off-Cut Management, Planning, Scheduling, Shop Floor
- **Quality & Packing:** Quality Control, Packing & Labelling
- **Inventory & Analytics:** Production Inventory, Production Reports
- **Configuration:** Masters, Machine Maintenance

## Requirements

- PHP `>= 8.2`
- Composer
- Node.js & npm
- MySQL / PostgreSQL / SQLite

## Local Setup

1. **Install PHP & JS dependencies:**
   ```bash
   composer install
   npm install
   ```

2. **Configure environment:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Update `DB_*` and `APP_URL` in `.env` as needed for your local environment.

3. **Run database migrations & seeders:**
   ```bash
   php artisan migrate --seed
   ```

4. **Start development servers:**
   ```bash
   composer run dev
   ```
   Or run backend and frontend separately:
   ```bash
   php artisan serve
   npm run dev
   ```

## Scripts & Verification

- **Build production assets & typecheck:**
  ```bash
  npm run build
  ```
- **Typecheck only:**
  ```bash
  npm run typecheck
  ```
- **Run test suite:**
  ```bash
  php artisan test
  ```

## License

This project is licensed under the [MIT License](https://opensource.org/licenses/MIT).
