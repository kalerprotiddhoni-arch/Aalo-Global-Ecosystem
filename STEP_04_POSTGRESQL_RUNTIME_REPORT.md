# STEP 04 — POSTGRESQL RUNTIME REPORT

**Status:** **NOT TESTED** (Environment dependency unavailable)

## 1. Missing Dependencies Observed
- `Get-Command psql, pg_ctl, docker`: None installed on this Windows host.
- `php -m`: Loaded PDO drivers are `PDO`, `pdo_mysql`, `pdo_sqlite`, `sqlite3` (`pdo_pgsql` is NOT enabled).
- **Compliance:** Per Objective 01, PostgreSQL runtime is marked **NOT TESTED** and no production database was modified.

## 2. Schema Parity & SQL Compatibility Inspection
- **Migrations Inspected:** `001`–`005` (`*_postgres.sql` vs SQLite `.sql`):
  - All 9 Step 04 tables (`communities`, `community_members`, `community_discussions`, `community_discussion_comments`, `community_discussion_reactions`, `community_polls`, `community_poll_options`, `community_poll_votes`, `community_reports`) + `platform_audit_logs` (`005_step04_readiness_audit_logs_postgres.sql`) have matching columns, foreign keys, unique constraints, and indexes.
- **SQL Query Audit (`src/Community/*.php`):**
  - `ON CONFLICT (...) DO UPDATE SET ... = excluded....`: Compatible with PostgreSQL 9.5+ and SQLite 3.24+.
  - `CURRENT_TIMESTAMP` and `LIKE ? ESCAPE '\'`: Compatible with PostgreSQL (`LIKE` is case-sensitive in PG; `ILIKE` is optional for case-insensitive search).
  - `PDO::lastInsertId()`: In `pdo_pgsql`, `lastInsertId()` without a sequence name may require `<table>_id_seq` or `INSERT ... RETURNING id` depending on driver configuration; test this explicitly during staging cutover.

## 3. Reproducible Staging Setup Instructions
```bash
# 1. Enable pdo_pgsql in php.ini and start PostgreSQL 15+
createdb alo_global_staging_test
# 2. Run sequential migrations 001..005 via Migrator with driver => 'pgsql'
# 3. Execute tests/step04_communities_test.php against the staging pgsql PDO config
```
