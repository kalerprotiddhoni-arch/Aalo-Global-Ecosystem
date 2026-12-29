# STEP 04 — BACKUP & RESTORE FINAL REPORT

**Status:** **PASS** (Verified independently on both SQLite and PostgreSQL 16.6)

| Engine | Test | Actual Output | Result |
| --- | --- | --- | --- |
| SQLite | Online `VACUUM INTO` + `PRAGMA integrity_check` + `PRAGMA foreign_key_check` + corrupted file rejection | `BACKUP_INTEGRITY=ok RESTORE_INTEGRITY=ok FK_ERRORS=0 COMM=1 DISC=1 AUDIT=1 BAD_BACKUP_REJECTED=true` | PASS |
| PostgreSQL 16.6 | `pg_dump -Fc` -> `createdb alo_step04_restore_test` -> `pg_restore` + corrupted dump `pg_restore -l` | `PG_RESTORED COMM=3 DISC=51 MEMB=5 VOTES=50 AUDIT=8`, `PG_BAD_BACKUP_EXIT=1` | PASS |
