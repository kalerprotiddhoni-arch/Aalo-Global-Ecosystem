# STEP 07 — DATABASE INTEGRITY REPORT
## Alo Global Ecosystem (`global-platform`)

**Date:** 2026-12-29  
**Status:** **PASS** (SQLite + PostgreSQL 16.6)

---

## 1. Schema Parity (`009_step07_jobs.sql` & `009_step07_jobs_postgres.sql`)

- `job_postings`: Foreign keys to `business_pages(id)` (`ON DELETE SET NULL`) and `users(id)` (`ON DELETE CASCADE`), unique `slug`, indexed `(status, work_mode, id)`, `(employer_user_id, status)`, `(business_page_id, status)`.
- `job_applications`: Foreign keys to `job_postings(id)` and `users(id)` (`ON DELETE CASCADE`), `UNIQUE(job_id, applicant_user_id)` preventing duplicate applications at the database layer.
- `job_saved`: Foreign keys to `job_postings(id)` and `users(id)` (`ON DELETE CASCADE`), `UNIQUE(job_id, user_id)` preventing duplicate bookmarks.

## 2. Runtime Verification

- **SQLite (`tests/step07_jobs_test.php`):** `17/17` PASS.
- **PostgreSQL 16.6 (`alo_step06_test`, `tests/step07_jobs_test.php`):** `PG_STEP07_EXIT=0 => SUMMARY: PASS=17 FAIL=0`.
