# STEP 04 — API AUDIT

- **OpenAPI Spec Parity (`docs/openapi.yaml`):** `PASS` — Verified via `tests/phase01_security_audit.php` (`OpenAPI paths match implemented routes in public/index.php (missing: )`).
- **Implemented Step 04 Endpoints:**
  - `GET /api/v1/communities` (public/eligible list)
  - `GET /api/v1/communities/search` (communities + privacy-filtered discussions)
  - `POST /api/v1/communities` (create, `201`)
  - `POST /api/v1/communities/{id}/join` & `/leave` & `/invite`
  - `POST /api/v1/communities/{id}/members/moderate`
  - `POST /api/v1/communities/{id}/discussions` (`201`)
  - `POST /api/v1/communities/discussions/{id}/edit` & `/comment` & `/react` & `/moderate`
  - `POST /api/v1/communities/comments/{id}/edit` & `/delete`
  - `POST /api/v1/communities/polls/{id}/vote`
  - `POST /api/v1/communities/{id}/report`, `GET /api/v1/communities/{id}/reports`, `POST /api/v1/communities/{id}/reports/{rid}/resolve`
- **HTTP Status & Validation:** `PASS` — Unauthenticated `401`, CSRF `403`, validation `422`, forbidden `403`, invalid JSON `400`, oversized JSON `413`.
