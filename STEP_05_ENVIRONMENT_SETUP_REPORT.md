# STEP 05 — ENVIRONMENT SETUP REPORT

- **PHP:** `8.3.38` (`pdo_sqlite` + `pdo_pgsql` + `pgsql` enabled).
- **Database Engines:** SQLite 3 (`storage/platform.sqlite`) and isolated **PostgreSQL 16.6** (`127.0.0.1:55432`).
- **Migrations Applied:** `001`–`007` (both SQLite `.sql` and PostgreSQL `_postgres.sql`).
- **Private Storage:** `storage/private/business_verifications/` (encrypted with `Security::encrypt()` AES-256-GCM, outside `public/`).
- **Public Upload Storage:** `public/uploads/business/` (MIME-validated `image/jpeg`, `image/png`, `image/webp` via `finfo`).
- **Missing Tools:** `composer`, `node`, `npm`, and Chrome remote debugging (`DevToolsActivePort`) are not configured on this host.
