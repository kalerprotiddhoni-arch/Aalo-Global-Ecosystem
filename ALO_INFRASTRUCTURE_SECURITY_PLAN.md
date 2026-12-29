# ALO GLOBAL ECOSYSTEM — INFRASTRUCTURE SECURITY PLAN

## 1. Shared PHP Hosting Tier (Current Phase 01–05 Compatible — **PASS**)
- **Works on Standard Linux Apache/LiteSpeed Hosting:** PHP `8.3+`, PostgreSQL `15/16` (or SQLite), `public/` DocumentRoot (or root `.htaccess` fallback), `storage/.htaccess` (`Require all denied`), pre-built `public/build/` Vite assets, `QUEUE_CONNECTION=sync`, `CACHE_STORE=file`.
- **Does NOT Work on Shared Hosting (Requires Dedicated VPS/Cloud):** Redis workers, persistent Node.js WebSockets, `coturn` TURN server, `mediasoup` SFU, FFmpeg video transcoding, OpenSearch, Prometheus/Grafana.

## 2. Key Security & Isolation Rules
- Never commit `.env` or `storage/app.key`. Rotate `APP_KEY` and `APP_SECRET_KEY` per environment.
- Restrict PostgreSQL to private VPC/localhost (`127.0.0.1` or SSL `sslmode=require`).
- Enforce TLS 1.2+/HTTPS with `X-Forwarded-Proto` proxy trust for `Secure` cookies.
- Take automated pre-migration backups (`pg_dump -Fc` / `VACUUM INTO`).
