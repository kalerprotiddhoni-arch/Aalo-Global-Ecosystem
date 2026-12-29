# ALO GLOBAL ECOSYSTEM — FINAL INFRASTRUCTURE DEPENDENCY MAP

| Tier | Services / Modules | Infrastructure Required | Shared Hosting Compatible? |
| --- | --- | --- | --- |
| **Tier 1 (Current Phase 01–05)** | Laravel 13, Legacy Compat, SQLite/PostgreSQL, File Cache, Sync Queue, `storage/private/` | PHP `8.3+`, PostgreSQL `15/16` (or SQLite), Apache/LiteSpeed `.htaccess` or Nginx | **YES** (Verified locally) |
| **Tier 2 (Media & Queues)** | Redis Cache/Queue, FFmpeg Transcoding, S3 Object Storage, CDN | Linux VPS / Managed Cloud + Workers | **NO** (Requires VPS/Cloud) |
| **Tier 3 (Real-Time & Search)** | Node.js WebSocket Gateway, `coturn` TURN, `mediasoup` SFU, OpenSearch | Dedicated Containers / Cloud VPC | **NO** (Requires VPS/Cloud) |
| **Tier 4 (AI & Observability)** | Python AI/Research Service, OpenTelemetry, Prometheus, Grafana, Sentry | Dedicated Compute + Monitoring Stack | **NO** (Requires VPS/Cloud) |
