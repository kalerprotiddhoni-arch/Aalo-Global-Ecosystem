# STEP 05 — STAGING DEPLOYMENT VERIFICATION

**Status:** **BLOCKED — OWNER ACCESS REQUIRED** (Local production-like build & runtime verified; remote staging server credentials not provided)

## 1. Local Production-Like Verification (PASS)
- Composer lockfile (`composer.lock`) generated and validated (`composer validate` + `composer audit` = 0 vulnerabilities).
- Production Vite assets built (`npm run build` -> `public/build/manifest.json`).
- Laravel 13 booted on PHP `8.3.38` with SQLite and PostgreSQL `16.6`.

## 2. Exact Access / Credentials Required for Remote Staging Deployment
1. Staging server SSH / hosting panel access (and target webroot path).
2. Staging PostgreSQL/database host, port, database name, username, and password.
3. Staging domain + TLS/HTTPS certificate configuration and `.env` secrets (`APP_KEY`, `APP_SECRET`, `APP_DEBUG=false`).

## 3. Staging Deployment Runbook
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan config:cache && php artisan route:cache
# Backup DB before running Migrator (001..007)
```
