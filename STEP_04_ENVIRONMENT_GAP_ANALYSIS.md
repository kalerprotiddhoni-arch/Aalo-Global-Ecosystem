# STEP 04 — ENVIRONMENT GAP ANALYSIS

| Component | Initial Status | Required Status | Resolution | Verification Result |
| --- | --- | --- | --- | --- |
| PostgreSQL 16 Server & Client (`psql`, `pg_dump`, `pg_restore`, `createdb`, `dropdb`) | Missing on host | Installed & running on isolated port `55432` | Official PostgreSQL `16.6` Windows x64 binaries extracted to `scratch/pg16` + `initdb` + `postgres.exe` daemon | PASS (`PostgreSQL 16.6`) |
| PHP `pdo_pgsql` & `pgsql` | Commented out in `php.ini` | Enabled in PHP `8.3.38` | Enabled `extension=pdo_pgsql` & `extension=pgsql` in `php.ini` | PASS (`php -m` verified) |
| SQLite `platform.sqlite` & `Migrator.php` | `INSERT OR IGNORE` failed on PG | Dual SQLite/PostgreSQL compatible | Updated `Migrator.php` (`ON CONFLICT ... DO NOTHING`) & `AdminService.php` (`is_active = TRUE`) | PASS (`16/16` SQLite + `17/17` PG) |
