# ALO GLOBAL ECOSYSTEM — PERFORMANCE & SCALABILITY PLAN

## 1. Measured Local Performance (**PASS**)
- **Poll Batch Loading (`DiscussionService::listDiscussions`):** `O(1)` **`4` queries** across `1`, `5`, `10`, `20`, and `50` discussions (`0.496–1.057 ms` SQLite; `1.520–2.468 ms` PostgreSQL 16.6).
- **Frontend Assets:** Vite production bundle (`app.css` `12.88 kB` gzipped), lazy-loaded post images.
- **Note:** Local single-node measurements do not prove high-concurrency production capacity.

## 2. Target Scalability Upgrades (When Traffic Justifies — **NOT IMPLEMENTED**)
1. **Caching:** Move `CACHE_STORE` and `SESSION_DRIVER` from `file` to **Redis** on VPS/Cloud.
2. **Search:** Offload `LIKE` search on posts/communities/business pages to **OpenSearch** with Bangla + English analyzers.
3. **Media & Messaging:** Move `scripts/media_worker.php` to Redis-backed **FFmpeg** workers and `realtime_event_outbox` polling to **Node.js WebSockets**.
4. **CDN & Object Storage:** Move `public/uploads/` to S3-compatible object storage + CDN.
