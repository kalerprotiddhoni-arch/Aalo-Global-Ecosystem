# STEP 04 — PRE-DEVELOPMENT AUDIT
## Communities & Discussions Module (`global-platform`)

**Date:** 2026-12-29  
**Scope:** Read-only inventory of Phase 01, Phase 02, and Phase 03 capabilities before designing or coding Step 04 (Communities & Discussions).  
**Frozen Boundary:** Phase 01–03, Homepage (`/`), `/login`, and `/signup` remain frozen.

---

## 1. Existing Inventory

| Domain | Existing Tables / Files | Current Capabilities | Gaps for Step 04 (Communities & Discussions) |
|---|---|---|---|
| **Posts** | `posts`, `post_media`, `post_edits`, `post_hashtags`, `post_mentions` (`src/Social/PostService.php`) | Personal posts (`public`, `followers`, `only_me`), media attachments, edit history, reposts, hashtag/mention parsing. | No `community_id` scoping; personal visibility rules (`followers`, `only_me`) do not map to community membership (`public`, `private`, `invite_only`). |
| **Comments** | `comments`, `comment_reactions`, `comment_mentions` (`src/Social/EngagementService.php`) | Nested comments up to depth 3, edit, delete, comment likes. | Tied strictly to `posts(id)` (`post_id NOT NULL`). Cannot attach directly to standalone community discussions unless discussions either bridge to `posts` or have `community_comments`. |
| **Reactions** | `post_reactions`, `comment_reactions` (`src/Social/EngagementService.php`) | 6 reaction types (`like`, `love`, `haha`, `wow`, `sad`, `angry`) on posts + likes on comments. | No reaction/upvote table for community discussions or poll votes. |
| **Discussions** | None (`conversations` is chat-only) | No dedicated threaded topic/forum discussion entity exists. | Requires `communities`, `community_discussions`, `community_discussion_comments`, and `community_polls` / `community_poll_votes`. |
| **Feeds** | `FeedService` (`src/Social/FeedService.php`), `DiscoveryService` (`src/Social/DiscoveryService.php`) | `for_you`, `following`, `latest` feeds; `explore`, `search`, `saved_posts`, `hidden_posts`. | `FeedService::getFeed()` queries `posts` directly; can optionally surface public community discussions or keep `/communities` + `/explore#community` cleanly linked without altering personal feed privacy. |
| **Privacy & Blocks** | `SocialAuthorization` (`src/Social/SocialAuthorization.php`), `blocked_users`, `user_follows`, `user_mutes` | `isBlockedBetween()`, `isFollowingApproved()`, `isMuted()`, `canViewPost()`, `canViewMedia()`. | Reused directly for block checks between members/authors; private/invite-only communities require an explicit `isCommunityMember()` server-side gate. |
| **Roles & Permissions** | `admin_roles`, `admin_permissions`, `admin_users` (`AdminService.php`); `conversation_participants.role` (`MessagingService.php`) | Global 6-role Admin RBAC; group chat roles (`owner`, `admin`, `member`). | Communities need scoped community-level RBAC (`owner`, `moderator`, `member`) enforced server-side on every moderation, pin, lock, and membership action. |
| **Reporting & Moderation** | `social_reports`, `admin_audit_logs` | `PostService::reportTarget()` logs `post`, `comment`, `user` reports into `social_reports`. | Needs community-level moderation queue (`community_reports`, pin/lock/remove discussion, member mute/ban) plus escalation to platform `AdminService`. |
| **Notifications** | `notifications` (`NotificationService.php`) | `NotificationService` delivers in-app notifications (`like`, `comment`, `follow`, etc.) respecting `user_notification_preferences`. | Reused directly for community invites, join approvals, discussion replies, and moderation actions—no duplicate notification table needed. |
| **Messaging Overlap** | `conversations` (`type = 'group'`), `conversation_participants`, `messages` (`MessagingService.php`) | Real-time/polling group chat with `owner`/`admin`/`member`. | **Distinct boundary:** Group chat (`conversations`) is synchronous private messaging; Communities (`communities`) are persistent topic-based spaces with structured discussions, polls, rules, and discovery. They must NOT be merged into `conversations`. |

---

## 2. Critical Architectural Checks

1. **Reuse Phase 02 Social Feed & Helpers:**
   - Reuse `SocialAuthorization::isBlockedBetween()` and `isMuted()` so blocked users cannot interact in discussions and muted authors are respected.
   - Reuse `NotificationService` for in-app notifications and `RateLimiter` for anti-spam on community creation, discussion posting, and voting.
   - Keep `FeedService` untouched (zero risk of breaking Phase 02 feed tests). Community feeds live cleanly under `/communities` and `/c/{slug}`, while `/explore#community` links directly to `/communities`.
2. **Privacy Boundaries for Private Communities:**
   - `public` community: Anyone can view discussions; active members can post/comment/vote.
   - `private` community: Visible in directory (name, description, member count), but **discussions, comments, polls, and member lists return 403/hidden** unless the viewer is an `active` member. Joining requires moderator/owner approval (`pending` -> `active`).
   - `invite_only` (secret) community: Hidden from public directory & search; accessible only to invited or `active` members.
3. **Server-Side Role Enforcement:**
   - Every write/moderation endpoint (`approve_member`, `ban_member`, `set_role`, `pin_discussion`, `lock_discussion`, `delete_discussion`, `resolve_report`) must verify the actor's row in `community_members` (`status = 'active'` and `role IN ('owner', 'moderator')`) on the backend—never trusting frontend state.
4. **Zero Impact on Phase 01–03:**
   - All Step 04 tables live in a new additive migration (`004_step04_communities_discussions.sql` + PostgreSQL parity), new services in `src/Community/`, and new routes in `public/index.php` (`/communities*`, `/api/v1/communities*`) without modifying Phase 01–03 services, Homepage, Login, or Signup.
