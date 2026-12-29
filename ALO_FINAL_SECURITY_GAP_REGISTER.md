# ALO GLOBAL ECOSYSTEM — FINAL SECURITY GAP REGISTER

| Gap ID | Area | Severity | Current State | Remediation / Owner Action |
| --- | --- | --- | --- | --- |
| SEC-01 | Passkey Passwordless Sign-In | Low | `NOT IMPLEMENTED` (Passkey register/remove implemented; login uses password + TOTP 2FA) | Implement WebAuthn assertion verification if passwordless login is desired |
| SEC-02 | Messaging E2EE | Low | `NOT IMPLEMENTED` (DB-backed messaging + TLS transport) | Add client-side key exchange if E2EE is required |
| SEC-03 | CI SAST/Secret/Container Scanners | Medium | `CONFIGURED, NOT TESTED` locally (Gitleaks, Semgrep, Trivy in `.github/workflows/security-sast-sbom.yml`) | Push to GitHub to run CI scanners; local `security_scan.php` + `composer/npm audit` = `0` findings |
| SEC-04 | Service-to-Service Auth (mTLS / JWT) | Medium (Future) | `PLANNED` (Single modular monolith currently) | Required before deploying separate Node.js WS or Python AI services |
| SEC-05 | Remote Hosting TLS & Firewall | Operational | `NOT TESTED` remotely (`APP_DEBUG=false` & `.htaccess` verified locally) | Owner configures HTTPS + `.env` secrets on hosting upload |
