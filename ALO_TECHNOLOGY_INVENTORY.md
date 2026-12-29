# ALO GLOBAL ECOSYSTEM — COMPLETE TECHNOLOGY INVENTORY

*(Only technologies genuinely active or verified in the repository are marked `PASS`; unused or planned technologies are marked `NOT IMPLEMENTED` or `NOT TESTED`.)*

| Layer | Technology | Version / Status | Actual Usage in Repo | Hosting / Maintenance |
| --- | --- | --- | --- | --- |
| Backend Runtime | PHP (ZTS x64) | `8.3.38` (**PASS**) | Core services (`src/`), Laravel 13 entry (`public/index.php`), legacy router (`public/legacy_app.php`) | Standard Linux PHP 8.3+ hosting |
| Backend Framework | Laravel Framework | `v13.49.0` (**PASS**) | Boots app (`bootstrap/app.php`), Step 05 routes (`routes/web.php`, `Step05BusinessController.php`), PHPUnit | Requires `vendor/`, `storage/`, `bootstrap/cache/` |
| Frontend Build | Vite + Node.js / NPM | `vite v8.4.6` / `Node v26.15.1` (**PASS**) | Builds `public/build/manifest.json` + CSS/JS assets (`resources/css/app.css`) | Pre-built `public/build/` uploaded to shared hosting |
| Frontend UI | Server-Rendered HTML + Design System CSS + Vanilla JS | Custom (**PASS**) | Responsive UI (`src/*/Views.php`, `public/assets/css/design-system.css`) | Zero runtime Node dependency |
| React / Next.js / TypeScript / Tailwind | — | `NOT IMPLEMENTED` | Not used in runtime UI (`playwright` `.mjs` used for E2E testing only) | Planned for future interactive SPAs |
| Primary RDBMS | PostgreSQL | `16.6` (**PASS**) | Verified with `001`–`007` `_postgres.sql` migrations & Step 04/05 suites | Managed PostgreSQL 15/16+ |
| Dev/Test RDBMS | SQLite 3 | `3.x` (**PASS**) | Local `storage/platform.sqlite` + isolated test suites | Built into PHP `pdo_sqlite` |
| Caching & Queues | File Cache / Sync Queue | Built-in (**PASS**) | Shared-hosting safe `.env.example` defaults (`CACHE_STORE=file`, `QUEUE_CONNECTION=sync`) | Zero daemon required |
| Redis / OpenSearch / RabbitMQ | — | `NOT IMPLEMENTED` | Not deployed (`NOT IMPLEMENTED`); SQL `LIKE` + indexed queries used | Requires VPS/Cloud containers |
| Real-time & Calling | DB Outbox Polling + WebRTC Signaling | Custom (**PASS**) | `realtime_event_outbox` (`MessagingService::pollEvents`) + `CallService` signaling | True WebSockets/TURN/SFU `NOT IMPLEMENTED` |
| Media Processing | `finfo` MIME + `ffmpeg` | `finfo` (**PASS**), `ffmpeg` (`NOT INSTALLED`) | `finfo` validates uploads; `scripts/media_worker.php` exists, `ffmpeg` binary not on host | Dedicated media worker required for transcoding |
| Auth & Crypto | Argon2id / Bcrypt + TOTP + AES-256-GCM | PHP `openssl` / `password_hash` (**PASS**) | `Security.php`, `AuthService.php`, `SecurityCenterService.php` | Native PHP extensions |
| Security & Testing | PHPUnit + Playwright + Custom SAST/SBOM | `PHPUnit 12.5.52`, `Playwright 161`, `security_scan.php` (**PASS**) | `18/18` suites (`308/308`), `49/49` browser E2E, `0` SAST findings | CI workflows in `.github/workflows/` |
| PHPStan / Semgrep / Gitleaks / Trivy / ZAP | — | `NOT TESTED` locally | Configured in `.github/workflows/security-sast-sbom.yml`; binaries not installed locally | Run in GitHub Actions CI |
