<?php
declare(strict_types=1);

namespace App\Social;

use App\Support\RateLimiter;
use PDO;

/**
 * Handles post creation, editing (with audit history), safe deletion, reposts,
 * hashtag extraction, mention resolution, hiding, and reporting.
 */
final class PostService
{
    public const MAX_CONTENT_LEN = 5000;
    public const VALID_VISIBILITIES = ['public', 'followers', 'only_me'];

    public function __construct(
        private PDO $pdo,
        private SocialAuthorization $authz,
        private MediaService $media,
        private RateLimiter $limiter
    ) {
    }

    public function createPost(int $userId, array $in, array $files = []): array
    {
        if (!$this->limiter->allow("post_create:{$userId}", 20, 600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Posting rate limit reached. Please wait a few minutes.'];
        }

        $content = trim((string)($in['content'] ?? ''));
        $visibility = trim((string)($in['visibility'] ?? 'public'));
        $repostOfId = !empty($in['repost_of_post_id']) ? (int)$in['repost_of_post_id'] : null;

        if (!in_array($visibility, self::VALID_VISIBILITIES, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid post audience visibility.'];
        }
        if (mb_strlen($content) > self::MAX_CONTENT_LEN) {
            return ['ok' => false, 'status' => 422, 'error' => 'Post content must not exceed 5000 characters.'];
        }

        $staged = $this->media->stageUploadedFiles($files['media'] ?? []);
        if (!$staged['ok']) {
            return $staged;
        }
        $stagedFiles = $staged['files'];

        if ($content === '' && $stagedFiles === [] && $repostOfId === null) {
            return ['ok' => false, 'status' => 422, 'error' => 'Post must contain text, media, or a repost reference.'];
        }

        if ($repostOfId !== null) {
            $origSt = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? LIMIT 1");
            $origSt->execute([$repostOfId]);
            $orig = $origSt->fetch();
            if (!$orig || !$this->authz->canViewPost($orig, $userId)) {
                foreach ($stagedFiles as $sf) { @unlink($sf['abs_path']); }
                return ['ok' => false, 'status' => 403, 'error' => 'Original post cannot be reposted.'];
            }
            if ((string)$orig['visibility'] === 'only_me') {
                foreach ($stagedFiles as $sf) { @unlink($sf['abs_path']); }
                return ['ok' => false, 'status' => 403, 'error' => 'Private (Only Me) posts cannot be reposted.'];
            }
        }

        $this->pdo->beginTransaction();
        try {
            $ins = $this->pdo->prepare(
                "INSERT INTO posts (user_id, content, visibility, status, repost_of_post_id) VALUES (?, ?, ?, 'active', ?)"
            );
            $ins->execute([$userId, $content, $visibility, $repostOfId]);
            $postId = (int)$this->pdo->lastInsertId();

            if ($stagedFiles !== []) {
                $this->media->attachStagedMedia($postId, $userId, $stagedFiles);
            }
            $this->syncHashtags($postId, $content);
            $this->syncMentionsAndNotify($postId, $userId, $content, $visibility);

            if ($repostOfId !== null) {
                $this->notifyRepost($repostOfId, $userId, $postId);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            foreach ($stagedFiles as $sf) { @unlink($sf['abs_path']); }
            throw $e;
        }

        return ['ok' => true, 'status' => 201, 'post_id' => $postId];
    }

    public function editPost(int $userId, int $postId, array $in): array
    {
        $st = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$postId]);
        $post = $st->fetch();
        if (!$post) {
            return ['ok' => false, 'status' => 404, 'error' => 'Post not found.'];
        }
        if ((int)$post['user_id'] !== $userId) {
            return ['ok' => false, 'status' => 403, 'error' => 'You do not have permission to edit this post.'];
        }

        $content = array_key_exists('content', $in) ? trim((string)$in['content']) : (string)$post['content'];
        $visibility = array_key_exists('visibility', $in) ? trim((string)$in['visibility']) : (string)$post['visibility'];

        if (!in_array($visibility, self::VALID_VISIBILITIES, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid post visibility.'];
        }
        if (mb_strlen($content) > self::MAX_CONTENT_LEN) {
            return ['ok' => false, 'status' => 422, 'error' => 'Post content must not exceed 5000 characters.'];
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO post_edits (post_id, user_id, previous_content) VALUES (?, ?, ?)")
                ->execute([$postId, $userId, (string)$post['content']]);
            $this->pdo->prepare(
                "UPDATE posts SET content = ?, visibility = ?, edited_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            )->execute([$content, $visibility, $postId]);
            $this->pdo->prepare("DELETE FROM post_hashtags WHERE post_id = ?")->execute([$postId]);
            $this->syncHashtags($postId, $content);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'post_id' => $postId];
    }

    public function deletePost(int $userId, int $postId, bool $isAdmin = false): array
    {
        $st = $this->pdo->prepare("SELECT * FROM posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$postId]);
        $post = $st->fetch();
        if (!$post) {
            return ['ok' => false, 'status' => 404, 'error' => 'Post not found.'];
        }
        if ((int)$post['user_id'] !== $userId && !$isAdmin) {
            return ['ok' => false, 'status' => 403, 'error' => 'You do not have permission to delete this post.'];
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE posts SET status = 'removed', deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$postId]);
            $this->pdo->prepare("UPDATE comments SET status = 'removed', deleted_at = CURRENT_TIMESTAMP WHERE post_id = ? AND deleted_at IS NULL")
                ->execute([$postId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }

        return ['ok' => true, 'status' => 200];
    }

    public function removeRepost(int $userId, int $originalPostId): array
    {
        $st = $this->pdo->prepare(
            "UPDATE posts SET status = 'removed', deleted_at = CURRENT_TIMESTAMP WHERE user_id = ? AND repost_of_post_id = ? AND deleted_at IS NULL"
        );
        $st->execute([$userId, $originalPostId]);
        if ($st->rowCount() === 0) {
            return ['ok' => false, 'status' => 404, 'error' => 'Repost not found.'];
        }
        return ['ok' => true, 'status' => 200];
    }

    public function hidePost(int $userId, int $postId, bool $unhide = false): array
    {
        if ($unhide) {
            $this->pdo->prepare("DELETE FROM hidden_posts WHERE user_id = ? AND post_id = ?")->execute([$userId, $postId]);
            return ['ok' => true, 'status' => 200, 'hidden' => false];
        }
        $this->pdo->prepare("INSERT OR IGNORE INTO hidden_posts (user_id, post_id) VALUES (?, ?)")->execute([$userId, $postId]);
        return ['ok' => true, 'status' => 200, 'hidden' => true];
    }

    public function reportTarget(int $reporterId, string $targetType, int $targetId, string $reason): array
    {
        if (!in_array($targetType, ['post', 'comment'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid report target.'];
        }
        $reason = mb_substr(trim($reason), 0, 500);
        if ($reason === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Please provide a reason for this report.'];
        }
        $this->pdo->prepare(
            "INSERT INTO social_reports (reporter_user_id, target_type, target_id, reason, status) VALUES (?, ?, ?, ?, 'open')"
        )->execute([$reporterId, $targetType, $targetId, $reason]);
        return ['ok' => true, 'status' => 201, 'message' => 'Report submitted for moderation review.'];
    }

    private function syncHashtags(int $postId, string $content): void
    {
        if (!preg_match_all('/#([a-zA-Z0-9_\p{Bengali}]{2,50})/u', $content, $m)) {
            return;
        }
        $tags = array_unique(array_map(static fn(string $t): string => mb_strtolower($t), $m[1]));
        $insTag = $this->pdo->prepare("INSERT OR IGNORE INTO hashtags (normalized_tag) VALUES (?)");
        $selTag = $this->pdo->prepare("SELECT id FROM hashtags WHERE normalized_tag = ? LIMIT 1");
        $link = $this->pdo->prepare("INSERT OR IGNORE INTO post_hashtags (post_id, hashtag_id) VALUES (?, ?)");
        foreach (array_slice($tags, 0, 15) as $tag) {
            $insTag->execute([$tag]);
            $selTag->execute([$tag]);
            $tid = (int)$selTag->fetchColumn();
            if ($tid > 0) {
                $link->execute([$postId, $tid]);
            }
        }
    }

    private function syncMentionsAndNotify(int $postId, int $authorId, string $content, string $visibility): void
    {
        if (!preg_match_all('/@([a-z0-9_.]{3,30})/i', $content, $m)) {
            return;
        }
        $usernames = array_unique(array_map('strtolower', $m[1]));
        $uSel = $this->pdo->prepare("SELECT user_id FROM user_profiles WHERE username = ? LIMIT 1");
        $insM = $this->pdo->prepare("INSERT OR IGNORE INTO post_mentions (post_id, mentioned_user_id) VALUES (?, ?)");

        foreach (array_slice($usernames, 0, 10) as $uname) {
            $uSel->execute([$uname]);
            $targetId = (int)$uSel->fetchColumn();
            if ($targetId <= 0 || $targetId === $authorId) {
                continue;
            }
            if ($this->authz->isBlockedBetween($authorId, $targetId)) {
                continue;
            }
            if ($visibility === 'only_me') {
                continue;
            }
            if ($visibility === 'followers' && !$this->authz->isFollowingApproved($targetId, $authorId)) {
                continue;
            }
            $insM->execute([$postId, $targetId]);
            $this->pdo->prepare(
                "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'account', 'New Mention', 'You were mentioned in a post.', ?)"
            )->execute([$targetId, "/post/{$postId}"]);
        }
    }

    private function notifyRepost(int $originalPostId, int $reposterId, int $newPostId): void
    {
        $st = $this->pdo->prepare("SELECT user_id FROM posts WHERE id = ? LIMIT 1");
        $st->execute([$originalPostId]);
        $origAuthor = (int)$st->fetchColumn();
        if ($origAuthor > 0 && $origAuthor !== $reposterId && !$this->authz->isBlockedBetween($origAuthor, $reposterId)) {
            $this->pdo->prepare(
                "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'account', 'Post Reposted', 'Someone reposted your post.', ?)"
            )->execute([$origAuthor, "/post/{$newPostId}"]);
        }
    }
}
