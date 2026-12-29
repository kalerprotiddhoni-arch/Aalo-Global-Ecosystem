# STEP 04 — REMAINING ISSUES & LIMITATIONS

- **Critical / High Defects:** `0` remaining.
- **Medium Defects:** `0` remaining (`editCommunity`, `updateCommunitySettings`, `deleteCommunity`, `removeReaction`, and `removeVote` are now implemented, wired in API + Web UI, and verified in `step04_communities_test.php` `41/41`).
- **Remaining Environment / Deferred Items:**
  1. `NOT TESTED` (Environment): PostgreSQL runtime execution of `004_step04_communities_discussions_postgres.sql` could not be executed locally because `psql` is not installed on this Windows host.
  2. `LOW` (Deferred to External Workers): Notification delivery uses the in-app `notifications` table; external email/push notifications remain deferred to SMTP/push workers.
