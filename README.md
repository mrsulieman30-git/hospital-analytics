# Hospital Analytics

A Laravel application for hospital department reporting and governance.

## Features

- Daily department reports with approval, return-for-revision and update-approval workflows
- Laboratory QC register, weekly inventory checkup (expiry and restock alerts), and lab search
- Executive dashboard and analytics charts
- SOP portal
- Audit trail
- Form builder, hospital branding settings, and role-based user management
- English / Somali interface

## Local setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run dev
php artisan serve
```

Run tests with `php artisan test`.

## Production notes

- Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_ENCRYPT=true`.
- Use a real database (see `.env.example`), never commit `.env`.
- The passwordless `/quick-switch` login only works when `APP_ENV=local`.
- Run `php artisan migrate --force` on deploy so schema changes are applied by migrations.
