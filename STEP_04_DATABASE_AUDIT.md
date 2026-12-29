# STEP 04 — DATABASE & MIGRATION AUDIT

## 1. SQLite Schema & Idempotency
- **Executed Check:** Fresh temporary SQLite DB migrated sequentially (`001` -> `002` -> `003` -> `004`) plus idempotent re-run of `004_step04_communities_discussions.sql` with `PRAGMA foreign_keys = ON`.
- **Verified Output:** `SQLITE_TABLES=9/9 FK_COUNT=17 INDEX_COUNT=9`.
- **9 Tables Verified:** `communities`, `community_members`, `community_discussions`, `community_discussion_comments`, `community_discussion_reactions`, `community_polls`, `community_poll_options`, `community_poll_votes`, `community_reports`.
- **Archive & Deletion Behavior:**
  - `deleteCommunity()` soft-archives (`communities.status = 'archived'`) while preserving existing `community_discussions` and `community_polls` rows in the database (`step04_communities_test.php` assertion passed).
  - `removeReaction()` and `removeVote()` delete only the acting user's rows (`WHERE ... AND user_id = ?`).

## 2. PostgreSQL Migration Parity & Runtime Status
- **Static Parity Inspection (`004_step04_communities_discussions_postgres.sql`):** All 9 tables, `BIGSERIAL`/`BIGINT`/`TIMESTAMPTZ` types, foreign keys, unique constraints, and 4 parity indexes (`idx_communities_privacy_status`, `idx_community_members_user`, `idx_comm_disc_list`, `idx_comm_comments_disc`) match SQLite semantics.
- **PostgreSQL Runtime Execution:** **NOT TESTED** (`PSQL=NOT_INSTALLED` on this Windows host). Must be executed against a staging PostgreSQL server before production cutover.
