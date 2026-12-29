# ALO GLOBAL ECOSYSTEM — TARGET MULTI-TECHNOLOGY ARCHITECTURE

## Architectural Principle: Modular Monolith First, Specialized Services Where Justified
Alo Global Ecosystem is **not** a Laravel-only monolith and avoids premature microservice sprawl. Laravel 13 serves as the HTTP/API gateway and web orchestration layer, while heavy real-time, media, search, and AI workloads belong in bounded, independently deployable services:

1. **Core Web & Business API Tier (Laravel 13 + PHP 8.3 Modular Monolith):** Auth, Profiles, RBAC, Privacy, Business Pages, Communities, Billing/Admin, and Audit Logging backed by **PostgreSQL 16**.
2. **Interactive Frontend Tier (Progressive Adoption — `NOT IMPLEMENTED`):** Retain server-rendered HTML + Vite for SEO/fast pages; introduce **React + TypeScript + Tailwind CSS** selectively for rich workspaces (Live Messaging, Business Analytics, Marketplace Seller Studio) without breaking Phase 01–05.
3. **Real-Time & WebRTC Tier (Node.js / TypeScript + coturn + mediasoup SFU — `NOT IMPLEMENTED`):** Replace DB `realtime_event_outbox` polling with a stateless **Node.js/TypeScript WebSocket gateway** (backed by Redis Pub/Sub) and **coturn** + **mediasoup** for audio/video calls.
4. **Media & AI Worker Tier (Python / Go + FFmpeg + ImageMagick — `NOT IMPLEMENTED`):** Asynchronous workers consuming Redis/PostgreSQL job queues for video transcoding, image optimization, and document/copyright scanning.
5. **Search & Observability Tier (`NOT IMPLEMENTED`):** **OpenSearch** for multi-language (Bangla + English) full-text discovery; **OpenTelemetry + Prometheus + Grafana + Sentry** for distributed tracing and alerting.
