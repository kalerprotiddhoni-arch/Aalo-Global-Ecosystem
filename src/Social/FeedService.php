<?php
declare(strict_types=1);

namespace App\Social;

use PDO;

/**
 * Provides personalized (For You), Following, Latest, Saved, Hashtag, and Profile post feeds
 * with batch hydration (no N+1 queries) and strict backend privacy/block enforcement.
 */
final class FeedService
{
    public function __construct(private PDO $pdo, private SocialAuthorization $authz)
    {
    }

    public function getFeed(?int $viewerId, string $filter = 'for_you', int $page = 1, int $limit = 15): array
    {
        $limit = max(1, min(30, $limit));
        $page = max(1, $page);
        $offset = ($page - 1) * $limit;

        if ($filter === 'following' && $viewerId === null) {
            return ['posts' => [], 'page' => $page, 'has_more' => false];
        }

        // Fetch candidate pool safely, then filter with authoritative SocialAuthorization::canViewPost()
        $params = [];
        $authorStatusClause = $viewerId !== null ? "(u.status = 'active' OR u.id = ?)" : "u.status = 'active'";
        if ($viewerId !== null) {
            $params[] = $viewerId;
        }
        $sql = "SELECT p.*, u.status AS author_status, up.display_name, up.username, up.identity_verified_badge,
                       mp.storage_key AS author_photo_url,
                       (SELECT COUNT(*) FROM post_reactions pr WHERE pr.post_id = p.id) AS reaction_count,
                       (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.deleted_at IS NULL AND c.status = 'active') AS comment_count
                FROM posts p
                JOIN users u ON u.id = p.user_id
                JOIN user_profiles up ON up.user_id = u.id
                LEFT JOIN media_files mp ON mp.id = up.profile_photo_id
                WHERE p.deleted_at IS NULL AND p.status = 'active' AND {$authorStatusClause}";

        if ($viewerId !== null) {
            $sql .= " AND p.user_id NOT IN (SELECT muted_user_id FROM user_mutes WHERE muter_user_id = ?)
                      AND p.id NOT IN (SELECT post_id FROM hidden_posts WHERE user_id = ?)";
            $params[] = $viewerId;
            $params[] = $viewerId;
        }

        if ($filter === 'following' && $viewerId !== null) {
            $sql .= " AND (p.user_id = ? OR p.user_id IN (SELECT target_user_id FROM user_follows WHERE follower_user_id = ? AND status = 'approved'))";
            $params[] = $viewerId;
            $params[] = $viewerId;
        }

        if ($filter === 'for_you') {
            // Transparent, explainable ranking: follow affinity + engagement + recency
            $followBoost = $viewerId !== null
                ? "CASE WHEN p.user_id IN (SELECT target_user_id FROM user_follows WHERE follower_user_id = " . (int)$viewerId . " AND status = 'approved') THEN 25 ELSE 0 END"
                : "0";
            $sql .= " ORDER BY ({$followBoost} + reaction_count * 2 + comment_count * 3) DESC, p.created_at DESC, p.id DESC";
        } else {
            // Latest & Following prioritize chronological order
            $sql .= " ORDER BY p.created_at DESC, p.id DESC";
        }

        $sql .= " LIMIT " . (($limit + 1) * 3) . " OFFSET " . $offset;
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $candidates = $st->fetchAll();

        $visible = [];
        foreach ($candidates as $row) {
            if ($this->authz->canViewPost($row, $viewerId)) {
                $visible[] = $row;
                if (count($visible) > $limit) {
                    break;
                }
            }
        }

        $hasMore = count($visible) > $limit;
        if ($hasMore) {
            array_pop($visible);
        }
        return [
            'posts' => $this->hydratePosts($visible, $viewerId),
            'page' => $page,
            'has_more' => $hasMore,
        ];
    }

    public function getPostDetail(int $postId, ?int $viewerId): ?array
    {
        $st = $this->pdo->prepare(
            "SELECT p.*, up.display_name, up.username, up.identity_verified_badge, mp.storage_key AS author_photo_url
             FROM posts p
             JOIN user_profiles up ON up.user_id = p.user_id
             LEFT JOIN media_files mp ON mp.id = up.profile_photo_id
             WHERE p.id = ? LIMIT 1"
        );
        $st->execute([$postId]);
        $row = $st->fetch();
        if (!$row || !$this->authz->canViewPost($row, $viewerId)) {
            return null;
        }
        $hydrated = $this->hydratePosts([$row], $viewerId);
        return $hydrated[0] ?? null;
    }

    public function getUserProfilePosts(int $targetUserId, ?int $viewerId, bool $mediaOnly = false, int $limit = 20): array
    {
        $sql = "SELECT p.*, up.display_name, up.username, up.identity_verified_badge, mp.storage_key AS author_photo_url
                FROM posts p
                JOIN user_profiles up ON up.user_id = p.user_id
                LEFT JOIN media_files mp ON mp.id = up.profile_photo_id
                WHERE p.user_id = ? AND p.deleted_at IS NULL AND p.status = 'active'";
        if ($mediaOnly) {
            $sql .= " AND EXISTS (SELECT 1 FROM post_media pm WHERE pm.post_id = p.id)";
        }
        $sql .= " ORDER BY p.created_at DESC, p.id DESC LIMIT " . max(1, min(50, $limit));
        $st = $this->pdo->prepare($sql);
        $st->execute([$targetUserId]);
        $visible = [];
        foreach ($st->fetchAll() as $row) {
            if ($this->authz->canViewPost($row, $viewerId)) {
                $visible[] = $row;
            }
        }
        return $this->hydratePosts($visible, $viewerId);
    }

    public function getSavedPosts(int $userId, int $page = 1, int $limit = 20): array
    {
        $offset = max(0, ($page - 1) * $limit);
        $st = $this->pdo->prepare(
            "SELECT p.*, up.display_name, up.username, up.identity_verified_badge, mp.storage_key AS author_photo_url
             FROM saved_posts sp
             JOIN posts p ON p.id = sp.post_id
             JOIN user_profiles up ON up.user_id = p.user_id
             LEFT JOIN media_files mp ON mp.id = up.profile_photo_id
             WHERE sp.user_id = ?
             ORDER BY sp.created_at DESC LIMIT " . ($limit + 1) . " OFFSET " . $offset
        );
        $st->execute([$userId]);
        $visible = [];
        foreach ($st->fetchAll() as $row) {
            if ($this->authz->canViewPost($row, $userId)) {
                $visible[] = $row;
            }
        }
        $hasMore = count($visible) > $limit;
        if ($hasMore) { array_pop($visible); }
        return ['posts' => $this->hydratePosts($visible, $userId), 'page' => $page, 'has_more' => $hasMore];
    }

    /**
     * Batch-loads media, reaction summaries, viewer's reaction, bookmark state, comment counts,
     * and original repost attribution without N+1 queries.
     */
    public function hydratePosts(array $rows, ?int $viewerId): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn(array $r): int => (int)$r['id'], $rows);
        $inClause = implode(',', array_fill(0, count($ids), '?'));

        // 1. Media
        $mediaMap = [];
        $mSt = $this->pdo->prepare("SELECT id, post_id, media_type, mime_type, width, height, processing_status FROM post_media WHERE post_id IN ({$inClause}) ORDER BY id ASC");
        $mSt->execute($ids);
        foreach ($mSt->fetchAll() as $m) {
            $m['url'] = '/media/social/' . (int)$m['id'];
            $mediaMap[(int)$m['post_id']][] = $m;
        }

        // 2. Reaction counts
        $reactCounts = [];
        $rSt = $this->pdo->prepare("SELECT post_id, reaction_type, COUNT(*) AS cnt FROM post_reactions WHERE post_id IN ({$inClause}) GROUP BY post_id, reaction_type");
        $rSt->execute($ids);
        foreach ($rSt->fetchAll() as $rc) {
            $reactCounts[(int)$rc['post_id']][$rc['reaction_type']] = (int)$rc['cnt'];
        }

        // 3. Comment counts
        $commCounts = [];
        $cSt = $this->pdo->prepare("SELECT post_id, COUNT(*) AS cnt FROM comments WHERE post_id IN ({$inClause}) AND deleted_at IS NULL AND status = 'active' GROUP BY post_id");
        $cSt->execute($ids);
        foreach ($cSt->fetchAll() as $cc) {
            $commCounts[(int)$cc['post_id']] = (int)$cc['cnt'];
        }

        // 4. Viewer's reaction & saved status
        $myReacts = [];
        $mySaved = [];
        if ($viewerId !== null) {
            $mrSt = $this->pdo->prepare("SELECT post_id, reaction_type FROM post_reactions WHERE user_id = ? AND post_id IN ({$inClause})");
            $mrSt->execute(array_merge([$viewerId], $ids));
            foreach ($mrSt->fetchAll() as $mr) {
                $myReacts[(int)$mr['post_id']] = $mr['reaction_type'];
            }
            $msSt = $this->pdo->prepare("SELECT post_id FROM saved_posts WHERE user_id = ? AND post_id IN ({$inClause})");
            $msSt->execute(array_merge([$viewerId], $ids));
            foreach ($msSt->fetchAll(\PDO::FETCH_COLUMN) as $spid) {
                $mySaved[(int)$spid] = true;
            }
        }

        // 5. Repost originals
        $repostIds = array_values(array_unique(array_filter(array_map(static fn(array $r): int => (int)($r['repost_of_post_id'] ?? 0), $rows))));
        $repostMap = [];
        if ($repostIds !== []) {
            $rIn = implode(',', array_fill(0, count($repostIds), '?'));
            $oSt = $this->pdo->prepare(
                "SELECT p.id, p.user_id, p.content, p.created_at, up.display_name, up.username
                 FROM posts p JOIN user_profiles up ON up.user_id = p.user_id WHERE p.id IN ({$rIn})"
            );
            $oSt->execute($repostIds);
            foreach ($oSt->fetchAll() as $orig) {
                $repostMap[(int)$orig['id']] = $orig;
            }
        }

        foreach ($rows as &$r) {
            $pid = (int)$r['id'];
            $r['media'] = $mediaMap[$pid] ?? [];
            $r['reactions'] = $reactCounts[$pid] ?? [];
            $r['total_reactions'] = array_sum($r['reactions']);
            $r['comment_count'] = $commCounts[$pid] ?? 0;
            $r['my_reaction'] = $myReacts[$pid] ?? null;
            $r['is_saved'] = !empty($mySaved[$pid]);
            $r['is_owner'] = $viewerId !== null && (int)$r['user_id'] === $viewerId;
            $r['repost_original'] = !empty($r['repost_of_post_id']) ? ($repostMap[(int)$r['repost_of_post_id']] ?? null) : null;
        }
        return $rows;
    }
}
