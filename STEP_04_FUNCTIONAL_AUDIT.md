# STEP 04 — FUNCTIONAL AUDIT

All Step 04 functional requirements passed in automated tests (`48/48`) and live browser verification:
- **Communities:** Create (`public`, `private`, `invite_only`), search (English + Bangla Unicode), join/leave, invite, approve/reject/ban/unban, role assignment, owner-only edit/settings/privacy update, and owner-only soft-archive with `confirm_archive` confirmation checkbox.
- **Discussions & Comments:** Create, edit, pin/unpin, lock/unlock, remove, pagination, and nested comments up to max depth 3.
- **Polls:** Single-choice and multiple-choice polls, vote replacement, `Clear Vote` (`removeVote`), multi-user vote totals, expired poll rejection, and locked poll rejection.
- **Reactions & Reporting:** `Upvote` toggle (`reactToDiscussion` / `removeReaction`) with repeated toggle idempotency, block enforcement, and moderation report submission/resolution.
