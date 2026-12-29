# STEP 04 — BACKUP & RESTORE RUNBOOK

**Status:** **PASS** (Verified on isolated temporary SQLite databases)

## 1. Backup Creation & Validation Procedure
- **SQLite Online Backup:** `VACUUM INTO '<backup_dir>/platform_YYYYMMDD_HHMMSS.sqlite';`
- **Backup Integrity Validation:** `PRAGMA integrity_check;` (must return `ok`; reject any file that fails or throws `PDOException`).
- **Pre-Migration Rule:** Always capture and validate a backup immediately before running `Migrator::migrate()`.

## 2. Restore & Recovery Procedure
1. **Permissions & Safety:** Only infrastructure/database administrators may execute restores; never overwrite `storage/platform.sqlite` without first backing up the current file.
2. **Restore Steps:** Stop PHP/web workers → copy validated backup to target path → run `PRAGMA integrity_check;` and `PRAGMA foreign_key_check;` (must return 0 rows) → start workers.
3. **Failure Recovery:** If restore fails validation, revert to the pre-restore snapshot and inspect `storage/logs/app_errors.log`.
4. **Community Soft-Restore:** Community owners can restore archived communities via `POST /api/v1/communities/{id}/restore` (`403` for non-owners).

## 3. Isolated Verification Evidence (`scratch/verify_backup_restore.php`)
- **Output:** `BACKUP_INTEGRITY=ok RESTORE_INTEGRITY=ok FK_ERRORS=0 COMM=1 DISC=1 AUDIT=1 BAD_BACKUP_REJECTED=true` (**PASS**).
