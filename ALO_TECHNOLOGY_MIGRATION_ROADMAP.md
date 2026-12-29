# ALO GLOBAL ECOSYSTEM — TECHNOLOGY MIGRATION ROADMAP

| Stage | Scope | Target Technologies | Trigger / Justification | Status |
| --- | --- | --- | --- | --- |
| **Current (Phase 01–05)** | Modular Monolith | Laravel 13, PHP 8.3, PostgreSQL 16 / SQLite, Vite | Shared-hosting & VPS ready; zero regressions | **PASS (Live)** |
| **Stage A (Next)** | Cloud Workers & Cache | Linux VPS/Docker, Nginx, Redis, S3 Object Storage, FFmpeg | Needed before heavy video transcoding & high traffic | Planned (`NOT IMPLEMENTED`) |
| **Stage B** | Real-Time & Search | Node.js/TypeScript WebSocket Gateway, `coturn` + `mediasoup`, OpenSearch | Needed for sub-second chat, SFU calls, & Bangla/English full-text search | Planned (`NOT IMPLEMENTED`) |
| **Stage C** | Interactive Frontend & Observability | React + TypeScript + Tailwind (selective SPAs), OpenTelemetry, Prometheus, Grafana, Sentry | Needed for Marketplace/Analytics/Admin dashboards at scale | Planned (`NOT IMPLEMENTED`) |
