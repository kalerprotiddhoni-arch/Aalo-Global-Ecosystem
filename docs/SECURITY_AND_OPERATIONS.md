# Security Architecture, Assumptions & Known Limitations (Phase 01)

## 1. Security Controls Implemented
- **Password Hashing:** `PASSWORD_ARGON2ID` (`memory_cost=65536`, `time_cost=4`, `threads=1`) + compromised-password blocklist + 5-entry password reuse history.
- **Session Management:** 256-bit random session tokens (`bin2hex(random_bytes(32))`) stored as SHA-256 hashes in `user_sessions`, `HttpOnly` + `SameSite=Lax` + `Secure` (HTTPS), rotation on `/api/v1/auth/refresh`, immediate revocation on logout/password reset/suspension.
- **Encryption at Rest:** Private identity documents (`storage/private_docs/*.enc`) and sensitive fields (`legal_full_name_encrypted`, `user_two_factor.secret_encrypted`) use **AES-256-GCM**.
- **2FA & Recovery:** RFC 6238 TOTP + 8 one-time recovery codes stored strictly as SHA-256 hashes; re-authentication required before disabling 2FA or removing passkeys.
- **RBAC & Auditability:** 6 distinct Admin roles (`super_admin`, `user_support`, `verification_reviewer`, `security_admin`, `privacy_officer`, `auditor`) enforced server-side with `admin_audit_logs` and `identity_verification_events`.

## 2. Security Assumptions & Remaining Risks
- **No Absolute Security Claim:** Security relies on HTTPS/TLS termination at the web server/CDN in production, secure `APP_SECRET_KEY` management, and encrypted database backups.
- **Email/SMS Delivery:** `Outbox` provides an integration boundary; live SMTP/SMS providers must be configured with SPF/DKIM/DMARC before production launch.
- **Malware Scanning & Liveness:** Server-side `finfo` MIME and magic-byte validation are enforced, but dedicated antivirus scanning (e.g., ClamAV) and biometric liveness checks require external provider integration in production.
- **Local vs. Production DB:** Automated tests ran against SQLite (`001_phase01_foundation.sql`); PostgreSQL parity (`001_phase01_foundation_postgres.sql`) should be verified against a live PostgreSQL instance prior to production deployment.


---

## 3. Phase 02 Social Network Core — Architecture & Limitations
- **Centralized Authorization (`SocialAuthorization`):** Every post, media file (`/media/social/{id}`), feed, search result, hashtag page, and comment list verifies post deletion/status, author status, mutual `blocked_users`, `profile_visibility`, and `post.visibility` (`public` / `followers` / `only_me`) on the backend.
- **Media Storage & Video Limitation:** Social uploads are stored in `storage/social_media/` (protected by `.htaccess Deny from all`) and served only through `/media/social/{id}` after authorization checks. JPEG/PNG/WebP images are validated via `finfo` + `getimagesize()`. MP4/WebM videos are validated via `finfo` + magic bytes and stored in original playable format (`processing_status = 'original_stored'`) because `ffmpeg` transcoding and ClamAV malware scanning are not installed locally.
- **Feed Ranking:** `For You` uses an explainable SQL score combining approved follow affinity, reaction count, comment count, and recency; `Following` and `Latest` are strictly chronological. Paid promotion and hidden overrides are not used.
- **Real-Time Delivery:** Social notifications are stored in `notifications` and delivered on page load/API polling; WebSocket/push providers are abstracted for future configuration.


## Phase 03 — Messaging, Resumable Media, Cloud Storage, Copyright & Self-Hosted WebRTC Calling
- **Private Media Delivery:** Uploaded media objects are stored outside `public/` (in `storage/media_objects` with `.htaccess` Deny-All or S3-compatible private bucket) and served exclusively via `/media/object/{id}` after verifying ownership, public visibility, or active conversation membership.
- **S3-Compatible Cloud Storage:** Credentials are encrypted at rest with AES-256-GCM. Switching default upload destination to `s3_compatible` is blocked until a live connection test (`HEAD` bucket via AWS SigV4) passes.
- **External Infrastructure Requirements (Not Installed Locally):**
  - `FFmpeg` / `ffprobe`: Required for production video transcoding (`360p`/`480p`/`720p`/`1080p`), thumbnail extraction, and audio waveform/bitrate normalization via `scripts/media_worker.php`. Without FFmpeg locally, uploads preserve the exact original file with `processing_status = original_stored`.
  - `Redis` + Dedicated WebSocket Server: Recommended for sub-second push fan-out in production; local runtime uses `realtime_event_outbox` with authenticated HTTP polling (`/api/v1/messages/events`).
  - `coturn` (STUN/TURN) + Optional SFU: Required for NAT traversal across strict firewalls and multi-party group video calls. Configure via `ALO_STUN_URL`, `ALO_TURN_URL`, `ALO_TURN_USER`, `ALO_TURN_PASS`, `ALO_SFU_URL`.
  - `ClamAV` (`clamscan`): Recommended for production malware scanning of uploaded files.
