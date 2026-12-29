# STEP 07 — IMPLEMENTATION PLAN
## Alo Global Ecosystem — Job Portal & Career Ecosystem (`global-platform`)

**Date:** 2026-12-29  
**Baseline:** Step 06 Formally Closed (`STEP_06_FINAL_CLOSURE_REPORT.md`)  
**Architecture:** Modular Monolith (Laravel 13 + PHP 8.3 + SQLite & PostgreSQL 16.6 + Vite/CSS + Playwright E2E)

---

## 1. Business Objectives & Functional Scope

1. **Job Directory & Search (`/jobs`):** Public searchable/filterable job board (`work_mode`, `employment_type`, Bangla/English Unicode keyword search).
2. **Employer Job Publishing (`/jobs` POST & `/jobs/{slug}/applicants`):** Employers can publish jobs, optionally link to an owned/admin `business_pages` record, edit job details/status (`open`, `paused`, `closed`, `archived`), and review applicants.
3. **Applicant Flow (`/jobs/{slug}`, `/jobs/{slug}/apply`, `/jobs/{slug}/save`, `/applications`):** Authenticated users can save/unsave jobs, submit applications (with cover note and validated portfolio/resume URL), track status (`submitted`, `shortlisted`, `interview`, `offered`, `rejected`, `withdrawn`), and withdraw applications.
4. **API Endpoints (`/api/v1/jobs`):** Public `GET /api/v1/jobs` listing and authenticated `POST /api/v1/jobs` creation.
5. **Navigation Integration (`src/View/Layout.php`):** Route `Jobs` navigation link directly to `/jobs`.

---

## 2. Dependencies on Steps 01–06

- `users`, `user_profiles` (Phase 01) — Authentication, sessions (`SessionManager`), and applicant/employer identity.
- `notifications` (Phase 02) — Real-time/in-app notifications on application submission and status updates.
- `platform_audit_logs` (`AuditLogger`), `RateLimiter`, `Validator`, `Security` — Security, CSRF, rate limiting, and audit trail.
- `business_pages`, `business_page_members` (Step 05) — Optional verified organization link on job postings.

---

## 3. Security Controls & Acceptance Criteria

- Server-side `business_page_id` ownership/admin verification (`403` on unauthorized link).
- Employer-only applicant dashboard & status transition enforcement (`403` IDOR protection).
- Block employers from applying to their own job (`422`) and block duplicate applications (`UNIQUE(job_id, applicant_user_id)` + `409`).
- Strict `http://` / `https://` URL validation for `portfolio_url` (blocks `javascript:` / XSS payloads).
- Full SQLite + PostgreSQL 16.6 parity, `step07_jobs_test.php`, `step07_http_security_audit.php`, Playwright 4-viewport E2E, and Phase 01–07 regression.
