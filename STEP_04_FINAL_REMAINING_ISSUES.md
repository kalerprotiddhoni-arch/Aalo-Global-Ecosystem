# STEP 04 — FINAL REMAINING ISSUES & LIMITATIONS

- **Critical / High / Medium Defects:** `0` remaining.
- **Remaining Environment / Deferred Items:**
  1. `NOT TESTED` (Environment): PostgreSQL runtime execution of `001`–`005` (`*_postgres.sql`) could not be executed locally because `psql`, PostgreSQL server, and PHP `pdo_pgsql` are not installed on this Windows host.
  2. `LOW` (Deferred): External email/push notification delivery remains deferred to external SMTP/push workers; in-app notifications (`notifications` table) are active and tested.
