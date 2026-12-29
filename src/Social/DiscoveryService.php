<?php
declare(strict_types=1);

namespace App\Social;

use App\Support\RateLimiter;
use App\Support\Security;
use PDO;

/**
 * Handles Search (People, Posts, Hashtags), Explore, Hashtag feeds,
 * Mention autocomplete, Mute/Unmute, and Follow lists.
 */
final class DiscoveryService
{
    public function __construct(
        private PDO $pdo,
        private SocialAuthorization $authz,
        private FeedService $feed,
        private RateLimiter $limiter
    ) {
    }

    public function search(string $query, ?int $viewerId, string $type = 'all', int $limit = 20, string $ip = '127.0.0.1'): array
    {
        $bucket = $viewerId ? "search:u:{$viewerId}" : 'search:ip:' . Security::ipHash($ip);
        if (!$this->limiter->allow($bucket, 40, 300)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Search rate limit reached. Please wait.'];
        }

        $q = trim($query);
        if ($q === '') {
            return ['ok' => true, 'status' => 200, 'users' => [], 'posts' => [], 'hashtags' => []];
        }
        $like = '%' . $q . '%';
        $users = [];
        $posts = [];
        $hashtags = [];

        if ($type === 'all' || $type === 'users') {
            $uSt = $this->pdo->prepare(
                "SELECT u.id, up.display_name, up.username, up.bio, up.profile_visibility, up.identity_verified_badge
                 FROM users u
                 JOIN user_profiles up ON up.user_id = u.id
                 WHERE u.status = 'active' AND up.username IS NOT NULL
                   AND (up.display_name LIKE ? OR up.username LIKE ?)
                 ORDER BY up.identity_verified_badge DESC, up.display_name ASC LIMIT ?"
            );
            $uSt->execute([$like, $like, $limit]);
            foreach ($uSt->fetchAll() as $u) {
                if ($viewerId !== null && $this->authz->isBlockedBetween($viewerId, (int)$u['id'])) {
                    continue;
                }
                if ($u['profile_visibility'] === 'private') {
                    $u['bio'] = null;
                }
                $users[] = $u;
            }
        }

        if ($type === 'all' || $type === 'posts') {
            $pSt = $this->pdo->prepare(
                "SELECT p.*, up.display_name, up.username, up.identity_verified_badge, mp.storage_key AS author_photo_url
                 FROM posts p
                 JOIN user_profiles up ON up.user_id = p.user_id
                 LEFT JOIN media_files mp ON mp.id = up.profile_photo_id
                 WHERE p.deleted_at IS NULL AND p.status = 'active' AND p.visibility = 'public' AND p.content LIKE ?
                 ORDER BY p.created_at DESC LIMIT ?"
            );
            $pSt->execute([$like, $limit * 2]);
            $visPosts = [];
            foreach ($pSt->fetchAll() as $p) {
                if ($this->authz->canViewPost($p, $viewerId)) {
                    $visPosts[] = $p;
                    if (count($visPosts) >= $limit) { break; }
                }
            }
            $posts = $this->feed->hydratePosts($visPosts, $viewerId);
        }

        if ($type === 'all' || $type === 'hashtags') {
            $hLike = '%' . ltrim(mb_strtolower($q), '#') . '%';
            $hSt = $this->pdo->prepare(
                "SELECT h.normalized_tag, COUNT(ph.post_id) AS post_count
                 FROM hashtags h
                 JOIN post_hashtags ph ON ph.hashtag_id = h.id
                 JOIN posts p ON p.id = ph.post_id
                 WHERE p.deleted_at IS NULL AND p.status = 'active' AND p.visibility = 'public' AND h.normalized_tag LIKE ?
                 GROUP BY h.id ORDER BY post_count DESC LIMIT ?"
            );
            $hSt->execute([$hLike, $limit]);
            $hashtags = $hSt->fetchAll();
        }

        return ['ok' => true, 'status' => 200, 'users' => $users, 'posts' => $posts, 'hashtags' => $hashtags];
    }

    public function getExplore(?int $viewerId, int $limit = 15): array
    {
        // Trending real hashtags from public active posts
        $tags = $this->pdo->query(
            "SELECT h.normalized_tag, COUNT(DISTINCT p.user_id) AS unique_authors, COUNT(ph.post_id) AS post_count
             FROM hashtags h
             JOIN post_hashtags ph ON ph.hashtag_id = h.id
             JOIN posts p ON p.id = ph.post_id
             WHERE p.deleted_at IS NULL AND p.status = 'active' AND p.visibility = 'public'
             GROUP BY h.id ORDER BY unique_authors DESC, post_count DESC LIMIT 10"
        )->fetchAll();

        // Popular & recent public posts
        $pSt = $this->pdo->query(
            "SELECT p.*, up.display_name, up.username, up.identity_verified_badge, mp.storage_key AS author_photo_url,
                    (SELECT COUNT(*) FROM post_reactions pr WHERE pr.post_id = p.id) AS reaction_count
             FROM posts p
             JOIN user_profiles up ON up.user_id = p.user_id
             LEFT JOIN media_files mp ON mp.id = up.profile_photo_id
             WHERE p.deleted_at IS NULL AND p.status = 'active' AND p.visibility = 'public'
             ORDER BY reaction_count DESC, p.created_at DESC LIMIT " . ($limit * 2)
        );
        $visPosts = [];
        foreach ($pSt->fetchAll() as $p) {
            if ($this->authz->canViewPost($p, $viewerId)) {
                $visPosts[] = $p;
                if (count($visPosts) >= $limit) { break; }
            }
        }

        // Suggested public profiles
        $uSt = $this->pdo->query(
            "SELECT u.id, up.display_name, up.username, up.bio, up.identity_verified_badge
             FROM users u JOIN user_profiles up ON up.user_id = u.id
             WHERE u.status = 'active' AND up.profile_visibility = 'public' AND up.username IS NOT NULL
             ORDER BY up.identity_verified_badge DESC, u.id DESC LIMIT 10"
        );
        $suggested = [];
        foreach ($uSt->fetchAll() as $u) {
            if ($viewerId !== null && ((int)$u['id'] === $viewerId || $this->authz->isBlockedBetween($viewerId, (int)$u['id']))) {
                continue;
            }
            $suggested[] = $u;
        }

        return [
            'trending_hashtags' => $tags,
            'posts' => $this->feed->hydratePosts($visPosts, $viewerId),
            'suggested_users' => array_slice($suggested, 0, 6),
        ];
    }

    public function getHashtagPosts(string $tag, ?int $viewerId, int $limit = 20): array
    {
        $norm = ltrim(mb_strtolower(trim($tag)), '#');
        $st = $this->pdo->prepare(
            "SELECT p.*, up.display_name, up.username, up.identity_verified_badge, mp.storage_key AS author_photo_url
             FROM hashtags h
             JOIN post_hashtags ph ON ph.hashtag_id = h.id
             JOIN posts p ON p.id = ph.post_id
             JOIN user_profiles up ON up.user_id = p.user_id
             LEFT JOIN media_files mp ON mp.id = up.profile_photo_id
             WHERE h.normalized_tag = ? AND p.deleted_at IS NULL AND p.status = 'active'
             ORDER BY p.created_at DESC LIMIT ?"
        );
        $st->execute([$norm, $limit * 2]);
        $vis = [];
        foreach ($st->fetchAll() as $p) {
            if ($this->authz->canViewPost($p, $viewerId)) {
                $vis[] = $p;
                if (count($vis) >= $limit) { break; }
            }
        }
        return ['tag' => $norm, 'posts' => $this->feed->hydratePosts($vis, $viewerId)];
    }

    public function mentionSuggestions(string $prefix, ?int $viewerId): array
    {
        $clean = ltrim(strtolower(trim($prefix)), '@');
        if ($clean === '') {
            return [];
        }
        $st = $this->pdo->prepare(
            "SELECT u.id, up.username, up.display_name FROM users u
             JOIN user_profiles up ON up.user_id = u.id
             WHERE u.status = 'active' AND up.username LIKE ? LIMIT 10"
        );
        $st->execute([$clean . '%']);
        $out = [];
        foreach ($st->fetchAll() as $row) {
            if ($viewerId !== null && $this->authz->isBlockedBetween($viewerId, (int)$row['id'])) {
                continue;
            }
            $out[] = ['username' => $row['username'], 'display_name' => $row['display_name']];
        }
        return $out;
    }

    public function setMute(int $actorId, int $targetUserId, bool $mute): array
    {
        if ($actorId === $targetUserId) {
            return ['ok' => false, 'status' => 400, 'error' => 'Cannot mute yourself.'];
        }
        if ($mute) {
            $this->pdo->prepare("INSERT OR IGNORE INTO user_mutes (muter_user_id, muted_user_id) VALUES (?, ?)")
                ->execute([$actorId, $targetUserId]);
        } else {
            $this->pdo->prepare("DELETE FROM user_mutes WHERE muter_user_id = ? AND muted_user_id = ?")
                ->execute([$actorId, $targetUserId]);
        }
        return ['ok' => true, 'status' => 200, 'muted' => $mute];
    }

    public function getFollowList(string $username, string $kind, ?int $viewerId): array
    {
        $clean = strtolower(trim($username));
        $uSt = $this->pdo->prepare(
            "SELECT p.user_id, p.display_name, p.username, p.profile_visibility, pr.who_can_see_followers, pr.who_can_see_following
             FROM user_profiles p LEFT JOIN user_privacy_settings pr ON pr.user_id = p.user_id
             WHERE p.username = ? LIMIT 1"
        );
        $uSt->execute([$clean]);
        $target = $uSt->fetch();
        if (!$target) {
            return ['ok' => false, 'status' => 404, 'error' => 'User not found.'];
        }
        $tid = (int)$target['user_id'];
        $isSelf = $viewerId !== null && $viewerId === $tid;
        if ($viewerId !== null && !$isSelf && $this->authz->isBlockedBetween($viewerId, $tid)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Not accessible.'];
        }

        $isFollower = $viewerId !== null && $this->authz->isFollowingApproved($viewerId, $tid);
        $rule = $kind === 'followers' ? ($target['who_can_see_followers'] ?? 'everyone') : ($target['who_can_see_following'] ?? 'everyone');
        $allowed = $isSelf || $rule === 'everyone' || ($rule === 'followers' && $isFollower);
        if (!$allowed) {
            return ['ok' => false, 'status' => 403, 'error' => 'This list is private.'];
        }

        $sql = $kind === 'followers'
            ? "SELECT up.display_name, up.username, up.identity_verified_badge FROM user_follows f JOIN user_profiles up ON up.user_id = f.follower_user_id WHERE f.target_user_id = ? AND f.status = 'approved' ORDER BY f.created_at DESC LIMIT 100"
            : "SELECT up.display_name, up.username, up.identity_verified_badge FROM user_follows f JOIN user_profiles up ON up.user_id = f.target_user_id WHERE f.follower_user_id = ? AND f.status = 'approved' ORDER BY f.created_at DESC LIMIT 100";
        $st = $this->pdo->prepare($sql);
        $st->execute([$tid]);
        return ['ok' => true, 'status' => 200, 'target' => $target, 'users' => $st->fetchAll()];
    }
}
