<?php
declare(strict_types=1);

namespace App\Social;

use PDO;

/**
 * Centralized backend authorization & privacy guard for all social posts, media, comments, and profiles.
 */
final class SocialAuthorization
{
    public function __construct(private PDO $pdo)
    {
    }

    public function isBlockedBetween(int $userA, int $userB): bool
    {
        if ($userA <= 0 || $userB <= 0 || $userA === $userB) {
            return false;
        }
        $st = $this->pdo->prepare(
            "SELECT 1 FROM blocked_users
             WHERE (blocker_user_id = ? AND blocked_user_id = ?)
                OR (blocker_user_id = ? AND blocked_user_id = ?) LIMIT 1"
        );
        $st->execute([$userA, $userB, $userB, $userA]);
        return (bool)$st->fetchColumn();
    }

    public function isFollowingApproved(int $followerId, int $targetId): bool
    {
        if ($followerId <= 0 || $targetId <= 0 || $followerId === $targetId) {
            return false;
        }
        $st = $this->pdo->prepare(
            "SELECT 1 FROM user_follows WHERE follower_user_id = ? AND target_user_id = ? AND status = 'approved' LIMIT 1"
        );
        $st->execute([$followerId, $targetId]);
        return (bool)$st->fetchColumn();
    }

    public function isMuted(int $muterId, int $targetId): bool
    {
        if ($muterId <= 0 || $targetId <= 0 || $muterId === $targetId) {
            return false;
        }
        $st = $this->pdo->prepare("SELECT 1 FROM user_mutes WHERE muter_user_id = ? AND muted_user_id = ? LIMIT 1");
        $st->execute([$muterId, $targetId]);
        return (bool)$st->fetchColumn();
    }

    /**
     * Authoritative check for whether $viewerId can view $postRow.
     * Checks deleted_at, status, author account status, blocks, account privacy, and post visibility.
     */
    public function canViewPost(array $postRow, ?int $viewerId): bool
    {
        if (!empty($postRow['deleted_at']) || ($postRow['status'] ?? 'active') !== 'active') {
            return false;
        }

        $authorId = (int)$postRow['user_id'];
        $isOwner = $viewerId !== null && $viewerId === $authorId;

        // Check author account status
        $uSt = $this->pdo->prepare(
            "SELECT u.status, p.profile_visibility FROM users u JOIN user_profiles p ON p.user_id = u.id WHERE u.id = ? LIMIT 1"
        );
        $uSt->execute([$authorId]);
        $authorMeta = $uSt->fetch();
        if (!$authorMeta || in_array($authorMeta['status'], ['suspended', 'deactivated', 'deleted', 'deletion_pending'], true)) {
            return false;
        }

        if ($isOwner) {
            return true;
        }

        if ($viewerId !== null && $this->isBlockedBetween($viewerId, $authorId)) {
            return false;
        }

        $vis = (string)($postRow['visibility'] ?? 'public');
        if ($vis === 'only_me') {
            return false;
        }

        $isPrivateProfile = ($authorMeta['profile_visibility'] ?? 'public') === 'private';
        $isFollower = $viewerId !== null && $this->isFollowingApproved($viewerId, $authorId);

        if ($isPrivateProfile && !$isFollower) {
            return false;
        }
        if ($vis === 'followers' && !$isFollower) {
            return false;
        }

        // If this post is a repost, viewer must also be authorized to view the original post if still linked
        if (!empty($postRow['repost_of_post_id'])) {
            $origSt = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? LIMIT 1");
            $origSt->execute([(int)$postRow['repost_of_post_id']]);
            $orig = $origSt->fetch();
            if (!$orig || !$this->canViewPost($orig, $viewerId)) {
                return false;
            }
        }

        return true;
    }

    public function canViewMedia(int $mediaId, ?int $viewerId): ?array
    {
        $st = $this->pdo->prepare(
            "SELECT m.*, p.user_id AS post_owner_id, p.visibility, p.status AS post_status, p.deleted_at, p.repost_of_post_id
             FROM post_media m
             JOIN posts p ON p.id = m.post_id
             WHERE m.id = ? LIMIT 1"
        );
        $st->execute([$mediaId]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }
        $postRow = [
            'id' => $row['post_id'],
            'user_id' => $row['post_owner_id'],
            'visibility' => $row['visibility'],
            'status' => $row['post_status'],
            'deleted_at' => $row['deleted_at'],
            'repost_of_post_id' => $row['repost_of_post_id'],
        ];
        if (!$this->canViewPost($postRow, $viewerId)) {
            return null;
        }
        return $row;
    }
}
