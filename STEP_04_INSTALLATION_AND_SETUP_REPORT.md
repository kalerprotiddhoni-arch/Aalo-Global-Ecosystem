# STEP 04 — INSTALLATION AND SETUP REPORT

1. **PostgreSQL `16.6` (Windows x64 Official Binaries):** Extracted to isolated `scratch/pg16/pgsql/bin` (`postgres.exe`, `pg_ctl.exe`, `psql.exe`, `pg_dump.exe`, `pg_restore.exe`, `createdb.exe`, `dropdb.exe`, `initdb.exe`). Initialized isolated cluster `scratch/pg16_data` on `127.0.0.1:55432` with `alo_step04_test` (production SQLite data untouched).
2. **PHP `8.3.38` Extensions:** Enabled `extension=pdo_pgsql` and `extension=pgsql` in `C:\Users\Dibos\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.ini`; verified via `php -m`.
