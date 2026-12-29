<?php
declare(strict_types=1);

namespace App\Social;

use App\Support\RateLimiter;
use PDO;

/**
 * Handles post reactions (6 types), threaded comments (max depth 3), comment likes, and saved bookmarks.
 */
final class EngagementService
{
    public const VALID_REACTIONS = ['like', 'love', 'haha', 'wow', 'sad', 'angry'];
    public const MAX_COMMENT_DEPTH = 3;

    public function __construct(
        private PDO $pdo,
        private SocialAuthorization $authz,
        private RateLimiter $limiter
    ) {
    }

    public function setReaction(int $userId, int $postId, string $reactionType): array
    {
        if (!in_array($reactionType, self::VALID_REACTIONS, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid reaction type.'];
        }
        if (!$this->limiter->allow("react:{$userId}", 60, 300)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Reaction rate limit reached.'];
        }

        $pSt = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? LIMIT 1");
        $pSt->execute([$postId]);
        $post = $pSt->fetch();
        if (!$post || !$this->authz->canViewPost($post, $userId)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Cannot react to this post.'];
        }

        $this->pdo->prepare(
            "INSERT INTO post_reactions (post_id, user_id, reaction_type) VALUES (?, ?, ?)
             ON CONFLICT(post_id, user_id) DO UPDATE SET reaction_type = excluded.reaction_type, updated_at = CURRENT_TIMESTAMP"
        )->execute([$postId, $userId, $reactionType]);

        $authorId = (int)$post['user_id'];
        if ($authorId !== $userId && !$this->authz->isBlockedBetween($authorId, $userId)) {
            $this->createDedupNotification($authorId, 'account', 'New Reaction', "Someone reacted ({$reactionType}) to your post.", "/post/{$postId}");
        }

        return ['ok' => true, 'status' => 200, 'reaction' => $reactionType];
    }

    public function removeReaction(int $userId, int $postId): array
    {
        $this->pdo->prepare("DELETE FROM post_reactions WHERE post_id = ? AND user_id = ?")->execute([$postId, $userId]);
        return ['ok' => true, 'status' => 200];
    }

    public function listReactions(int $postId, ?int $viewerId): array
    {
        $pSt = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? LIMIT 1");
        $pSt->execute([$postId]);
        $post = $pSt->fetch();
        if (!$post || !$this->authz->canViewPost($post, $viewerId)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Post not accessible.'];
        }

        $st = $this->pdo->prepare(
            "SELECT pr.reaction_type, pr.created_at, up.display_name, up.username
             FROM post_reactions pr
             JOIN user_profiles up ON up.user_id = pr.user_id
             JOIN users u ON u.id = pr.user_id
             WHERE pr.post_id = ? AND u.status = 'active'
             ORDER BY pr.created_at DESC LIMIT 50"
        );
        $st->execute([$postId]);
        $rows = [];
        foreach ($st->fetchAll() as $r) {
            $rows[] = $r;
        }
        return ['ok' => true, 'status' => 200, 'reactions' => $rows];
    }

    public function addComment(int $userId, int $postId, string $content, ?int $parentId = null): array
    {
        if (!$this->limiter->allow("comment:{$userId}", 30, 300)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Comment rate limit reached. Please wait.'];
        }
        $content = trim($content);
        if ($content === '' || mb_strlen($content) > 2000) {
            return ['ok' => false, 'status' => 422, 'error' => 'Comment must be between 1 and 2000 characters.'];
        }

        $pSt = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? LIMIT 1");
        $pSt->execute([$postId]);
        $post = $pSt->fetch();
        if (!$post || !$this->authz->canViewPost($post, $userId)) {
            return ['ok' => false, 'status' => 403, 'error' => 'You cannot comment on this post.'];
        }

        if ($parentId !== null) {
            $depth = $this->getCommentDepth($parentId, $postId);
            if ($depth === null) {
                return ['ok' => false, 'status' => 404, 'error' => 'Parent comment not found.'];
            }
            if ($depth >= self::MAX_COMMENT_DEPTH) {
                return ['ok' => false, 'status' => 422, 'error' => 'Maximum reply nesting depth reached.'];
            }
        }

        $this->pdo->prepare(
            "INSERT INTO comments (post_id, user_id, parent_comment_id, content, status) VALUES (?, ?, ?, ?, 'active')"
        )->execute([$postId, $userId, $parentId, $content]);
        $commentId = (int)$this->pdo->lastInsertId();

        $postAuthor = (int)$post['user_id'];
        if ($postAuthor !== $userId && !$this->authz->isBlockedBetween($postAuthor, $userId)) {
            $this->createDedupNotification($postAuthor, 'account', 'New Comment', 'Someone commented on your post.', "/post/{$postId}");
        }

        return ['ok' => true, 'status' => 201, 'comment_id' => $commentId];
    }

    public function editComment(int $userId, int $commentId, string $content): array
    {
        $content = trim($content);
        if ($content === '' || mb_strlen($content) > 2000) {
            return ['ok' => false, 'status' => 422, 'error' => 'Comment must be between 1 and 2000 characters.'];
        }
        $st = $this->pdo->prepare("SELECT * FROM comments WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$commentId]);
        $c = $st->fetch();
        if (!$c) { return ['ok' => false, 'status' => 404, 'error' => 'Comment not found.']; }
        if ((int)$c['user_id'] !== $userId) { return ['ok' => false, 'status' => 403, 'error' => 'You can only edit your own comments.']; }

        $this->pdo->prepare("UPDATE comments SET content = ?, edited_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$content, $commentId]);
        return ['ok' => true, 'status' => 200];
    }

    public function deleteComment(int $userId, int $commentId, bool $isAdmin = false): array
    {
        $st = $this->pdo->prepare("SELECT * FROM comments WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$commentId]);
        $c = $st->fetch();
        if (!$c) { return ['ok' => false, 'status' => 404, 'error' => 'Comment not found.']; }
        if ((int)$c['user_id'] !== $userId && !$isAdmin) {
            return ['ok' => false, 'status' => 403, 'error' => 'You cannot delete this comment.'];
        }
        $this->pdo->prepare("UPDATE comments SET status = 'removed', deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$commentId]);
        return ['ok' => true, 'status' => 200];
    }

    public function toggleCommentLike(int $userId, int $commentId, bool $like): array
    {
        $st = $this->pdo->prepare("SELECT * FROM comments WHERE id = ? AND deleted_at IS NULL AND status = 'active' LIMIT 1");
        $st->execute([$commentId]);
        $c = $st->fetch();
        if (!$c) { return ['ok' => false, 'status' => 404, 'error' => 'Comment not found.']; }

        if ($like) {
            $this->pdo->prepare("INSERT OR IGNORE INTO comment_reactions (comment_id, user_id) VALUES (?, ?)")->execute([$commentId, $userId]);
        } else {
            $this->pdo->prepare("DELETE FROM comment_reactions WHERE comment_id = ? AND user_id = ?")->execute([$commentId, $userId]);
        }
        return ['ok' => true, 'status' => 200];
    }

    public function listComments(int $postId, ?int $viewerId, int $limit = 50): array
    {
        $pSt = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? LIMIT 1");
        $pSt->execute([$postId]);
        $post = $pSt->fetch();
        if (!$post || !$this->authz->canViewPost($post, $viewerId)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Post not accessible.'];
        }

        $st = $this->pdo->prepare(
            "SELECT c.*, up.display_name, up.username,
                    (SELECT COUNT(*) FROM comment_reactions cr WHERE cr.comment_id = c.id) AS like_count
             FROM comments c
             JOIN user_profiles up ON up.user_id = c.user_id
             WHERE c.post_id = ?
             ORDER BY c.created_at ASC, c.id ASC LIMIT " . max(1, min(100, $limit))
        );
        $st->execute([$postId]);
        $items = [];
        foreach ($st->fetchAll() as $row) {
            if ($viewerId !== null && $this->authz->isBlockedBetween($viewerId, (int)$row['user_id'])) {
                continue;
            }
            if (!empty($row['deleted_at']) || $row['status'] !== 'active') {
                // Graceful deleted parent handling
                $row['content'] = '[Comment removed]';
                $row['is_deleted'] = true;
            } else {
                $row['is_deleted'] = false;
            }
            $items[] = $row;
        }
        return ['ok' => true, 'status' => 200, 'comments' => $items];
    }

    public function toggleSave(int $userId, int $postId, bool $save): array
    {
        if ($save) {
            $pSt = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? LIMIT 1");
            $pSt->execute([$postId]);
            $post = $pSt->fetch();
            if (!$post || !$this->authz->canViewPost($post, $userId)) {
                return ['ok' => false, 'status' => 403, 'error' => 'Cannot save inaccessible post.'];
            }
            $this->pdo->prepare("INSERT OR IGNORE INTO saved_posts (user_id, post_id) VALUES (?, ?)")->execute([$userId, $postId]);
        } else {
            $this->pdo->prepare("DELETE FROM saved_posts WHERE user_id = ? AND post_id = ?")->execute([$userId, $postId]);
        }
        return ['ok' => true, 'status' => 200, 'saved' => $save];
    }

    private function getCommentDepth(int $commentId, int $expectedPostId): ?int
    {
        $depth = 1;
        $cur = $commentId;
        while ($cur !== null && $depth <= self::MAX_COMMENT_DEPTH + 1) {
            $st = $this->pdo->prepare("SELECT post_id, parent_comment_id FROM comments WHERE id = ? LIMIT 1");
            $st->execute([$cur]);
            $row = $st->fetch();
            if (!$row || (int)$row['post_id'] !== $expectedPostId) {
                return null;
            }
            if ($row['parent_comment_id'] === null) {
                return $depth;
            }
            $cur = (int)$row['parent_comment_id'];
            $depth++;
        }
        return $depth;
    }

    private function createDedupNotification(int $userId, string $cat, string $title, string $msg, string $url): void
    {
        $pref = $this->pdo->prepare("SELECT account_in_app FROM user_notification_settings WHERE user_id = ? LIMIT 1");
        $pref->execute([$userId]);
        $enabled = $pref->fetchColumn();
        if ($enabled !== false && (int)$enabled === 0) {
            return;
        }
        $dup = $this->pdo->prepare(
            "SELECT 1 FROM notifications WHERE user_id = ? AND title = ? AND action_url = ? AND is_read = 0 LIMIT 1"
        );
        $dup->execute([$userId, $title, $url]);
        if ($dup->fetchColumn()) {
            return;
        }
        $this->pdo->prepare(
            "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, ?, ?, ?, ?)"
        )->execute([$userId, $cat, $title, $msg, $url]);
    }
}
