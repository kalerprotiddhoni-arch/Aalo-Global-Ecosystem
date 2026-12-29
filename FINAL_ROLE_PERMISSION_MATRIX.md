# FINAL ROLE PERMISSION MATRIX

| Role | Allowed Actions (Verified) | Denied Actions (Verified `403`/`302`/`404`) | Result |
| --- | --- | --- | --- |
| Visitor | View public `/`, `/pages`, `/b/{slug}`, `/communities`, `/c/{slug}` | `/feed`, `/messages`, `/settings/*`, `/admin*`, mutating APIs (`302`/`401`) | PASS |
| Normal User | Feed, posts, messages, follow pages, join communities | `/admin*`, `/b/{slug}/settings`, `/b/{slug}/dashboard`, `/admin/business-docs/*` (`403`) | PASS |
| Business Owner | Full page CRUD, team management, archive/restore, verification submit | `/admin/business-docs/*` if not platform admin (`403`) | PASS |
| Business Admin | Edit page, manage editors/analysts, pin/remove posts, submit verification | Archive/restore page (`403` owner-only) | PASS |
| Business Editor | Create/edit own page posts | Edit page settings (`403`), archive (`403`) | PASS |
| Business Analyst | View `/b/{slug}/dashboard` analytics | Create posts (`403`), edit settings (`403`) | PASS |
| Community Owner | Full community settings, roles, archive/restore, moderation | — | PASS |
| Community Moderator | Approve/reject/ban members, pin/lock/remove discussions, resolve reports | Edit community settings (`403`), archive (`403`), assign moderator (`403`) | PASS |
| Community Member | Create discussions/comments, vote/clear vote, react/unreact | Community moderation (`403`), settings (`403`) | PASS |
| Super Admin | `/admin`, `platform_audit_logs` (`audit.read`), decrypt verification docs (`verification.docs.read`) | — | PASS |
