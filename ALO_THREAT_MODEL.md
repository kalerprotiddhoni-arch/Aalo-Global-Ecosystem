# ALO GLOBAL ECOSYSTEM — THREAT MODEL

| Threat Category (STRIDE) | Target Assets | Mitigations Implemented | Residual Risk / Status |
| --- | --- | --- | --- |
| **Spoofing** | User & Admin accounts, sessions | Hashed session tokens (`SHA-256`), `HttpOnly` + `SameSite=Lax` + `Secure` (HTTPS), TOTP 2FA, `RateLimiter` | `PASS` (Passkey login `NOT IMPLEMENTED`) |
| **Tampering** | Community/Business settings, Polls, Audit Logs | CSRF tokens, server-side RBAC (`403`), DB unique constraints, append-only `platform_audit_logs` | `PASS` |
| **Repudiation** | Admin & Owner/Moderator actions | `AuditLogger` records `actor_user_id`, `action_type`, `target_entity_id`, `correlation_id`, `ip_hash`, `created_at` | `PASS` |
| **Information Disclosure** | Private verification PDFs, private communities, unlisted pages, `.env` | AES-256-GCM encryption in `storage/private/`, `storage/.htaccess`, root `.htaccess`, `APP_DEBUG=false`, `403`/`404` isolation | `PASS` (Msg E2EE `NOT IMPLEMENTED`) |
| **Denial of Service** | Auth, Posts, Polls, Uploads | `RateLimiter` buckets, `LIMIT`/`OFFSET` pagination, `O(1)` 4-query poll batching, 5MB/10MB upload caps | `PASS` (WAF/CDN rate-limiting deferred to edge) |
| **Elevation of Privilege** | `/admin`, Owner-only archive/restore, Role assignment | Granular `AdminService::hasPermission()`, Owner-only guards in `CommunityService` & `BusinessPageService` | `PASS` |
