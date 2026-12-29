# ALO GLOBAL ECOSYSTEM — DEPENDENCY & SUPPLY CHAIN SECURITY

## 1. Local Verified Security & SBOM Checks (**PASS**)
- **`composer audit --format=plain`:** `No security vulnerability advisories found.` (`78` runtime PHP packages, `32` dev packages locked in `composer.lock`).
- **`npm audit --omit=dev`:** `found 0 vulnerabilities` (`143` npm packages locked in `package-lock.json`).
- **Local SAST & SBOM (`php scripts/security_scan.php`):** Scanned `56` PHP source files (`src/`, `app/`, `routes/`, `public/`) — **`FINDINGS=0`** (no unsafe `eval`/`exec`/`shell_exec`/`unserialize`, no hardcoded keys, no raw `$_GET`/`$_POST` SQL interpolation). Generated `storage/sbom/sbom_summary.json`.

## 2. CI/CD Pipeline Tools Configured (`.github/workflows/security-sast-sbom.yml` — **NOT TESTED** locally)
- **Gitleaks**, **Semgrep (`p/owasp-top-ten`)**, and **Trivy (CycloneDX SBOM)** are wired into GitHub Actions CI; binaries are not installed on this Windows host.
- **PHPStan / Larastan & OWASP ZAP:** Recommended for Phase 06+ CI enforcement (`NOT IMPLEMENTED`).
