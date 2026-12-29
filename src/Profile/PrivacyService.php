<?php
declare(strict_types=1);

namespace App\Profile;

use App\Support\Security;
use PDO;

/**
 * Manages user privacy preferences, follow request approvals, and block/restrict/report controls.
 */
final class PrivacyService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getPrivacyDashboard(int $userId): array
    {
        $st = $this->pdo->prepare(
            "SELECT p.profile_visibility, pr.*
             FROM user_profiles p
             JOIN user_privacy_settings pr ON pr.user_id = p.user_id
             WHERE p.user_id = ? LIMIT 1"
        );
        $st->execute([$userId]);
        $settings = $st->fetch() ?: [];

        $reqSt = $this->pdo->prepare(
            "SELECT f.id, f.follower_user_id, p.username, p.display_name, f.created_at
             FROM user_follows f
             JOIN user_profiles p ON p.user_id = f.follower_user_id
             WHERE f.target_user_id = ? AND f.status = 'pending'
             ORDER BY f.created_at DESC"
        );
        $reqSt->execute([$userId]);
        $followRequests = $reqSt->fetchAll();

        $folSt = $this->pdo->prepare(
            "SELECT f.follower_user_id, p.username, p.display_name
             FROM user_follows f
             JOIN user_profiles p ON p.user_id = f.follower_user_id
             WHERE f.target_user_id = ? AND f.status = 'approved'
             ORDER BY f.created_at DESC LIMIT 50"
        );
        $folSt->execute([$userId]);
        $followers = $folSt->fetchAll();

        $blkSt = $this->pdo->prepare(
            "SELECT b.blocked_user_id, b.relation_type, p.username, p.display_name, b.created_at
             FROM blocked_users b
             JOIN user_profiles p ON p.user_id = b.blocked_user_id
             WHERE b.blocker_user_id = ?
             ORDER BY b.created_at DESC"
        );
        $blkSt->execute([$userId]);
        $blocked = $blkSt->fetchAll();

        return [
            'settings' => $settings,
            'follow_requests' => $followRequests,
            'followers' => $followers,
            'blocked_users' => $blocked,
        ];
    }

    public function updatePrivacySettings(int $userId, array $in): array
    {
        $cur = $this->getPrivacyDashboard($userId)['settings'];
        if ($cur === []) {
            return ['ok' => false, 'status' => 404, 'error' => 'Privacy settings not found.'];
        }

        $vis = (string)($in['profile_visibility'] ?? $cur['profile_visibility']);
        if (!in_array($vis, ['public', 'private'], true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid profile visibility.'];
        }

        $followRule = (string)($in['who_can_follow'] ?? $cur['who_can_follow']);
        $msgRule = (string)($in['who_can_message'] ?? $cur['who_can_message']);
        $seeFollowers = (string)($in['who_can_see_followers'] ?? $cur['who_can_see_followers']);
        $seeFollowing = (string)($in['who_can_see_following'] ?? $cur['who_can_see_following']);
        $findEmail = (string)($in['who_can_find_by_email'] ?? $cur['who_can_find_by_email']);
        $findPhone = (string)($in['who_can_find_by_phone'] ?? $cur['who_can_find_by_phone']);

        $validAudience = ['everyone', 'followers', 'approved_users', 'only_me', 'nobody'];
        foreach ([$followRule, $msgRule, $seeFollowers, $seeFollowing, $findEmail, $findPhone] as $val) {
            if (!in_array($val, $validAudience, true)) {
                return ['ok' => false, 'status' => 422, 'error' => 'Invalid privacy audience option.'];
            }
        }

        $indexing = !empty($in['allow_search_indexing']) ? 1 : 0;
        $online = !empty($in['show_online_status']) ? 1 : 0;
        $activity = !empty($in['show_activity_status']) ? 1 : 0;

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE user_profiles SET profile_visibility = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?")
                ->execute([$vis, $userId]);
            $this->pdo->prepare(
                "UPDATE user_privacy_settings
                 SET who_can_follow = ?, who_can_message = ?, who_can_see_followers = ?, who_can_see_following = ?,
                     who_can_find_by_email = ?, who_can_find_by_phone = ?, allow_search_indexing = ?,
                     show_online_status = ?, show_activity_status = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE user_id = ?"
            )->execute([$followRule, $msgRule, $seeFollowers, $seeFollowing, $findEmail, $findPhone, $indexing, $online, $activity, $userId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'settings' => $this->getPrivacyDashboard($userId)['settings']];
    }

    public function handleFollowRequest(int $targetUserId, int $followerUserId, string $decision): array
    {
        if (!in_array($decision, ['approve', 'reject'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid decision.'];
        }
        $st = $this->pdo->prepare("SELECT id FROM user_follows WHERE target_user_id = ? AND follower_user_id = ? AND status = 'pending' LIMIT 1");
        $st->execute([$targetUserId, $followerUserId]);
        $rowId = $st->fetchColumn();
        if (!$rowId) {
            return ['ok' => false, 'status' => 404, 'error' => 'Follow request not found.'];
        }

        if ($decision === 'approve') {
            $this->pdo->prepare("UPDATE user_follows SET status = 'approved' WHERE id = ?")->execute([(int)$rowId]);
        } else {
            $this->pdo->prepare("DELETE FROM user_follows WHERE id = ?")->execute([(int)$rowId]);
        }
        return ['ok' => true, 'status' => 200, 'decision' => $decision];
    }

    public function removeFollower(int $targetUserId, int $followerUserId): array
    {
        $this->pdo->prepare("DELETE FROM user_follows WHERE target_user_id = ? AND follower_user_id = ?")
            ->execute([$targetUserId, $followerUserId]);
        return ['ok' => true, 'status' => 200];
    }

    public function blockOrRestrictUser(int $actorUserId, string $targetUsername, string $type = 'block'): array
    {
        if (!in_array($type, ['block', 'restrict'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid relation type.'];
        }
        $clean = strtolower(trim($targetUsername));
        $st = $this->pdo->prepare("SELECT user_id FROM user_profiles WHERE username = ? LIMIT 1");
        $st->execute([$clean]);
        $targetId = $st->fetchColumn();
        if (!$targetId) {
            return ['ok' => false, 'status' => 404, 'error' => 'User not found.'];
        }
        $targetId = (int)$targetId;
        if ($targetId === $actorUserId) {
            return ['ok' => false, 'status' => 400, 'error' => 'You cannot block yourself.'];
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT INTO blocked_users (blocker_user_id, blocked_user_id, relation_type) VALUES (?, ?, ?)
                 ON CONFLICT(blocker_user_id, blocked_user_id) DO UPDATE SET relation_type = excluded.relation_type"
            )->execute([$actorUserId, $targetId, $type]);

            if ($type === 'block') {
                $this->pdo->prepare(
                    "DELETE FROM user_follows WHERE (follower_user_id = ? AND target_user_id = ?) OR (follower_user_id = ? AND target_user_id = ?)"
                )->execute([$actorUserId, $targetId, $targetId, $actorUserId]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'status' => 200];
    }

    public function unblockUser(int $actorUserId, int $targetUserId): array
    {
        $this->pdo->prepare("DELETE FROM blocked_users WHERE blocker_user_id = ? AND blocked_user_id = ?")
            ->execute([$actorUserId, $targetUserId]);
        return ['ok' => true, 'status' => 200];
    }

    public function reportUser(int $actorUserId, string $targetUsername, string $reason, string $ip = '127.0.0.1'): array
    {
        $clean = strtolower(trim($targetUsername));
        $reason = mb_substr(trim($reason), 0, 500);
        if ($reason === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Please provide a reason for reporting.'];
        }
        $st = $this->pdo->prepare("SELECT user_id FROM user_profiles WHERE username = ? LIMIT 1");
        $st->execute([$clean]);
        $targetId = $st->fetchColumn();
        if (!$targetId) {
            return ['ok' => false, 'status' => 404, 'error' => 'User not found.'];
        }
        $this->pdo->prepare(
            "INSERT INTO security_events (user_id, event_type, severity, ip_hash, details_json) VALUES (?, 'user_reported', 'warning', ?, ?)"
        )->execute([(int)$targetId, Security::ipHash($ip), json_encode(['reporter_id' => $actorUserId, 'reason' => $reason])]);
        return ['ok' => true, 'status' => 200, 'message' => 'Report submitted for safety review.'];
    }
}
