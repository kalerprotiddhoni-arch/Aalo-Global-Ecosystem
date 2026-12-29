# FINAL REMAINING ISSUES & HONEST LIMITATIONS

- **Critical / High Defects:** `0` remaining.
- **Not Implemented (Deferred / Out of Scope for Phase 01–Step 05):**
  1. WebAuthn Passkey passwordless **sign-in** (`NOT IMPLEMENTED` — passkey registration/removal is implemented).
  2. End-to-End Encryption (E2EE) & dedicated WebSocket server (`NOT IMPLEMENTED` — DB-backed messaging with `realtime_event_outbox` polling is implemented).
  3. External SMTP / Push Notification delivery (`NOT TESTED` — in-app notifications active; `MAIL_MAILER=log` fallback configured).
- **Not Tested Locally:**
  4. Remote Linux hosting upload (`NOT TESTED` — Project Owner will upload later; local production-mode simulation `7/7` PASS).
