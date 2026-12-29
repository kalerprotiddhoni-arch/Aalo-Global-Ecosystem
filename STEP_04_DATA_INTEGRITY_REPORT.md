# STEP 04 — DATA INTEGRITY REPORT

**Status:** **PASS**

## 1. Soft-Archive & Safe Restore Behavior
- **Soft-Archive (`CommunityService::deleteCommunity`):** Sets `communities.status = 'archived'` without deleting discussions, comments, polls, votes, or reports.
- **Access & Mutation Blocking:**
  - `getCommunityBySlug`, `listCommunities`, `editCommunity`, `createDiscussion`, `getDiscussionDetail`, `votePoll`, `removeVote`, and `searchDiscussions` all enforce `communities.status = 'active'` and return `404` (or exclude from results) for archived communities.
- **Safe Owner-Only Restore (`CommunityService::restoreCommunity` + `POST /api/v1/communities/{id}/restore`):**
  - Restricted strictly to community `owner` (`403` for moderators/members).
  - Restores `communities.status = 'active'`, preserves all historical discussions/polls, and logs `community.restored` in `platform_audit_logs`.

## 2. Notification, Blocking & Search Consistency
- **Blocking:** Blocked users cannot react (`403`), comment (`403`), or be invited (`403`).
- **Search Privacy:** Private, invite-only, and archived communities are excluded from unauthorized `listCommunities()` and `searchDiscussions()`, while English and Bangla Unicode searches work cleanly.
- **Evidence:** Verified in `step04_communities_test.php` (`55/55` PASS).
