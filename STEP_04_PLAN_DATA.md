# STEP 04 — IMPLEMENTATION PLAN & DATA MODEL
## Communities & Discussions Module (`global-platform`)

---

## 1. Community vs. Existing Social Posts (Exact Boundary)

| Dimension | Existing Phase 02 Social Posts (`posts`) | Step 04 Community Discussions (`community_discussions`) |
|---|---|---|
| **Scope** | User-centric personal timeline (`For You`, `Following`, profile wall). | Group/topic-centric persistent space (`/communities`, `/c/{slug}`). |
| **Visibility Model** | Author-controlled (`public`, `followers`, `only_me`). | Community-controlled (`public`, `private`, `invite_only` membership). |
| **Structure** | Short-form updates, media, hashtags, mentions, reposts. | Titled discussion threads (`title` + `body`), categories/tags, optional attached **Polls**, `is_pinned`, `is_locked`. |
| **Moderation** | Author edits/deletes; global admin handles `social_reports`. | Community `owner` & `moderator` can pin, lock, remove discussions/comments, approve/ban members, and resolve `community_reports`. |
| **Messaging (`conversations`)** | N/A | Synchronous private/group chat remains strictly in Phase 03 `MessagingService`. |

---

## 2. Data Model (`004_step04_communities_discussions.sql` + `_postgres.sql`)

1. **`communities`**
   - `id` (PK), `slug` (UNIQUE), `name`, `description`, `rules_text`, `privacy` (`public` | `private` | `invite_only`), `created_by` (FK `users.id`), `status` (`active` | `archived` | `suspended`), `created_at`, `updated_at`.
2. **`community_members`**
   - `id` (PK), `community_id` (FK), `user_id` (FK `users.id`), `role` (`owner` | `moderator` | `member`), `status` (`active` | `pending` | `invited` | `banned` | `left`), `joined_at`, `updated_at`. `UNIQUE(community_id, user_id)`.
3. **`community_discussions`**
   - `id` (PK), `community_id` (FK), `author_user_id` (FK `users.id`), `title`, `body`, `category` (`general` | `question` | `announcement` | `debate` | `poll`), `is_pinned` (0/1), `is_locked` (0/1), `status` (`active` | `removed`), `edited_at`, `deleted_at`, `created_at`, `updated_at`.
4. **`community_discussion_comments`**
   - `id` (PK), `discussion_id` (FK), `author_user_id` (FK `users.id`), `parent_comment_id` (nullable self-FK, max depth 3), `body`, `status` (`active` | `removed`), `edited_at`, `deleted_at`, `created_at`.
5. **`community_discussion_reactions`**
   - `id` (PK), `discussion_id` (FK), `user_id` (FK `users.id`), `reaction_type` (`upvote` | `like` | `helpful`), `created_at`. `UNIQUE(discussion_id, user_id)`.
6. **`community_polls` & `community_poll_options` & `community_poll_votes`**
   - `community_polls`: `id`, `discussion_id` (UNIQUE FK), `question`, `allows_multiple` (0/1), `closes_at` (nullable), `created_at`.
   - `community_poll_options`: `id`, `poll_id` (FK), `option_text`, `sort_order`.
   - `community_poll_votes`: `id`, `poll_id` (FK), `option_id` (FK), `user_id` (FK), `created_at`. `UNIQUE(poll_id, option_id, user_id)` (enforcing single-choice in service when `allows_multiple = 0`).
7. **`community_reports`**
   - `id` (PK), `community_id` (FK), `reporter_user_id` (FK), `target_type` (`discussion` | `comment` | `member`), `target_id`, `reason`, `status` (`open` | `resolved` | `dismissed`), `resolved_by` (nullable FK), `resolution_notes`, `created_at`, `updated_at`.

---

## 3. Permissions & Moderation Matrix (Server-Side Enforced)

| Action | Non-Member | `member` | `moderator` | `owner` |
|---|---|---|---|---|
| View `public` community & discussions | Allow | Allow | Allow | Allow |
| View `private` community metadata | Allow | Allow | Allow | Allow |
| View `private` / `invite_only` discussions & polls | **Deny (403)** | Allow | Allow | Allow |
| Post discussion / comment / vote in poll | **Deny (403)** | Allow (unless locked/banned) | Allow | Allow |
| Edit/delete own discussion or comment | **Deny (403)** | Allow | Allow | Allow |
| Pin / Lock / Remove any discussion or comment | **Deny (403)** | **Deny (403)** | Allow | Allow |
| Approve pending join / Ban or Unban member / Resolve reports | **Deny (403)** | **Deny (403)** | Allow (cannot ban owner) | Allow |
| Promote/demote `moderator`, archive community, update settings | **Deny (403)** | **Deny (403)** | **Deny (403)** | Allow |

- **Block enforcement:** `SocialAuthorization::isBlockedBetween()` is checked on invites and comments.
- **Notifications:** Reuses `NotificationService` (`community_invite`, `community_join_approved`, `community_reply`, `community_moderation`).

---

## 4. Phased Implementation Plan

1. **Stage A — Additive Migration:** Create `004_step04_communities_discussions.sql` and `004_step04_communities_discussions_postgres.sql`; verify `step2_schema_test.php` passes.
2. **Stage B — Core Services (`src/Community/`):**
   - `CommunityService.php`: CRUD, slug validation, join/leave/invite/approve/ban, role management.
   - `DiscussionService.php`: threaded discussions, nested comments (depth <= 3), reactions, polls & single/multi-choice voting, pin/lock/remove, community reports & moderation queue.
3. **Stage C — Views & Routes (`src/Community/CommunityViews.php`, `public/index.php`):**
   - Web routes: `/communities`, `/c/{slug}`, `/c/{slug}/d/{id}`, `/c/{slug}/moderation`.
   - API routes: `/api/v1/communities*` with CSRF & auth checks.
4. **Stage D — Tests & Final Audit:**
   - `tests/step04_communities_test.php` & `tests/step04_http_security_audit.php`
   - Full regression across all 14 Phase 01–03 suites + browser screenshots + `STEP_04_FINAL_AUDIT.md`.
