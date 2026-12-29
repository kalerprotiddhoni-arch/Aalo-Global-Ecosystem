# STEP 04 — BACKUP & RESTORE READINESS

**Status:** **PASS** (Verified on isolated SQLite fixture; production `storage/platform.sqlite` untouched)

## 1. SQLite Online Backup & Restore Procedure
- **Backup Command (Online-Safe):**
  ```sql
  VACUUM INTO '/path/to/backups/platform_YYYYMMDD_HHMMSS.sqlite';
  ```
- **Integrity Verification:**
  ```sql
  PRAGMA integrity_check; -- must return 'ok'
  ```
- **Restore Procedure:** Stop PHP/web workers, copy verified backup over target SQLite path, run `PRAGMA integrity_check;`, and run `Migrator::migrate()` if deploying a schema upgrade.
- **Migration Backup Rule:** Always execute `VACUUM INTO` (SQLite) or `pg_dump -Fc` (PostgreSQL) immediately before applying any new migration (`005+`).
- **Retention Recommendation:** Daily backups retained 14 days, weekly backups retained 8 weeks, pre-migration snapshots retained 30 days.

## 2. Isolated Verification Evidence
- **Command:** `php scratch/verify_backup_restore.php` (isolated temp DB migrated `001`–`005`).
- **Actual Output:** `BACKUP_INTEGRITY=ok RESTORE_INTEGRITY=ok RESTORED_COMMUNITIES=1`.
