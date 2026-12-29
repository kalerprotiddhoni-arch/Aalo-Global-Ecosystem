# STEP 04 — SECURITY AUDIT

## 1. Community Settings & Archive RBAC (Verified in `step04_communities_test.php` 48/48)
- **Owner-Only Actions:** Only the community `owner` can call `editCommunity()`, `updateCommunitySettings()`, and `deleteCommunity()`.
- **Moderator & Member Isolation:** Promoted moderators (`403`) and regular members (`403`) are blocked from editing community details, changing privacy, or archiving the community.
- **Stale Route & Archive Isolation:** Archived communities (`status = 'archived'`) return `404` on `getCommunityBySlug()`, `editCommunity()`, `createDiscussion()`, `getDiscussionDetail()`, `votePoll()`, and `removeVote()`, and are excluded from `listCommunities()` and `searchDiscussions()`.

## 2. Vote & Reaction Removal Isolation
- **User Isolation:** `removeReaction()` and `removeVote()` scope deletions strictly to `user_id = $userId`; another user cannot delete someone else's reaction or vote.
- **Rule Enforcement:** `removeVote()` enforces active membership (`403`), discussion lock (`403`), and poll expiration (`403`).

## 3. HTTP Security Audit (`step04_http_security_audit.php` — 13/13 PASS)
- Anonymous `GET /c/alo-tech-community/settings` blocked (`302` redirect to `/login`).
- Unauthenticated `POST` to `/api/v1/communities`, `/api/v1/communities/1/edit`, `/settings`, `/delete`, `/api/v1/communities/1/discussions`, `/api/v1/communities/discussions/1/edit`, `/unreact`, and `/api/v1/communities/polls/1/unvote` all return `401`.
- SQLi payload on `/api/v1/communities/search` handled safely (`200`).
- Phase 01 (`22/22`), Phase 02 (`22/22`), and Phase 03 (`7/7`) HTTP/security regressions all passed.
