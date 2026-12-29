# STEP 05 — DEPLOYMENT PACKAGE & HOSTING CHECKLIST REPORT

**Status:** **PASS**

## First-Time Hosting Upload Checklist (For Project Owner)
1. Upload project files (excluding local `storage/platform.sqlite`, `storage/logs/*.log`, `tests/`, and `.env`).
2. Point domain DocumentRoot to `public/` (or leave at root — root `.htaccess` forwards to `public/` and blocks `.env`, `vendor/`, `storage/`, `src/`).
3. Copy `.env.example` to `.env`, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://yourdomain.com`, `DB_CONNECTION=pgsql` (with DB credentials), and generate keys:
   `php artisan key:generate` and set `APP_SECRET_KEY` (64 hex chars).
4. Set directory permissions: `chmod -R 775 storage bootstrap/cache public/uploads` (and `750` on `storage/private`).
5. Run `composer install --no-dev --optimize-autoloader` (or upload `vendor/`), `php artisan config:cache`, `php artisan route:cache`.
6. Visit `/up` (returns `200 OK`) — `Migrator` automatically runs `001`–`007` safely on first boot.
- **Queue / Cron Fallbacks:** `QUEUE_CONNECTION=sync` and in-app notifications work on standard shared hosting without daemons; optional `php artisan schedule:run` cron can be added later for background media/email workers.
