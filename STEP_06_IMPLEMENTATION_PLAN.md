# STEP 06 — DETAILED IMPLEMENTATION PLAN
## Alo Global Ecosystem — Marketplace & Seller Ecosystem (`global-platform`)

**Date:** 2026-12-29  
**Baseline:** `ALO_FINAL_MULTI_TECHNOLOGY_ARCHITECTURE_APPROVAL.md`, `ALO_FINAL_TECHNOLOGY_IMPLEMENTATION_MATRIX.md`, `ALO_FINAL_SECURITY_GAP_REGISTER.md`, `ALO_FINAL_INFRASTRUCTURE_DEPENDENCY_MAP.md`  
**Hosting Strategy:** Phased Hybrid Infrastructure (Laravel 13 + PHP 8.3 + SQLite/PostgreSQL 16.6 + Vite/JS on current hosting, keeping modular adapters for Redis, Node.js/TypeScript, S3, FFmpeg, OpenSearch, and coturn/mediasoup)  
**Scope:** Marketplace & Seller Ecosystem only (Step 07 excluded; development and local testing only)

---

## 1. Architectural & Technology Alignment

- **Primary Application Layer:** Laravel 13 / PHP 8.3 (`Step06MarketplaceController`, `routes/web.php`) integrated with existing `MarketplaceService` and `MarketplaceViews` (`src/Marketplace/`).
- **Database Layer:** Dual-engine parity across SQLite (`008_step06_marketplace.sql`) and PostgreSQL 16.6 (`008_step06_marketplace_postgres.sql`) using prepared PDO statements and transaction-safe stock/order updates.
- **Security & Phase 01–05 Protection:**
  - Reuse existing session authentication, CSRF protection, RBAC, and `Layout.php` navigation (`Markets` -> `/marketplace`).
  - Enforce server-side store ownership (`seller_stores.owner_id`) and verified-purchase review checks (`marketplace_orders` / `marketplace_order_items`).
  - Preserve all Phase 01–05 tables, routes, and services without modification.
- **Security CI:** `.github/workflows/security-sast-sbom.yml` configured with Gitleaks, Semgrep, Trivy (blocking Critical/High), `composer audit`, `npm audit`, `npm run build`, `scripts/security_scan.php`, `php artisan test`, and Step 04–06 suites.

---

## 2. Step 06 Data Model (`008_step06_marketplace*.sql`)

1. `seller_stores` — Storefront identity (`slug`, `name`, `description`, `owner_id`, status/visibility).
2. `marketplace_products` — Store-scoped catalog items (`store_id`, `title`, `price_cents`, `stock`, `status`).
3. `marketplace_orders` — Buyer order headers (`buyer_id`, `store_id`, `total_cents`, `status`).
4. `marketplace_order_items` — Line items linking orders to products (`order_id`, `product_id`, `quantity`, `unit_price_cents`).
5. `marketplace_reviews` — Verified-purchase product reviews (`product_id`, `user_id`, `rating`, `comment`).

---

## 3. Staged Execution & Verification Plan

| Stage | Scope | Verification Gate |
|---|---|---|
| **Stage 1: Backup & Schema** | Create `storage/backups/pre_step06_platform.sqlite`; apply `008_step06_marketplace.sql` (SQLite) and `008_step06_marketplace_postgres.sql` (PostgreSQL 16.6). | Schema parity + migration idempotency + `17/17` DB tests on both engines. |
| **Stage 2: Core Marketplace Service & Views** | Implement `MarketplaceService.php` & `MarketplaceViews.php` for storefronts, products, orders, and verified reviews. | Ownership checks, stock decrement safety, XSS escaping. |
| **Stage 3: Laravel Routing & Navigation** | Wire `Step06MarketplaceController.php`, `routes/web.php` (`/marketplace`, `/m/{slug}*`, `/orders`, `/api/v1/marketplace/*`), and `Layout.php` (`Markets` link). | `php artisan test`, HTTP security audit (`5/5`), PHP lint (`97/97`). |
| **Stage 4: Real Browser & Responsive E2E** | Run Playwright Chromium (`tests/step06_playwright_browser_test.mjs`) across `1440x900`, `1280x800`, `768x1024`, `375x812`. | `ALL_PASS` across all 4 viewports + cross-user `403` isolation. |
| **Stage 5: Security CI & Full Regression** | Update `.github/workflows/security-sast-sbom.yml`; run `security_scan.php` and all 20 PHP regression suites. | `SAST FINDINGS=0`; `20/20` suites (`330/330` assertions); honest CI status reporting. |
