<?php
declare(strict_types=1);

namespace App\Community;

use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;
use PDO;
use RuntimeException;

final class DiscussionService
{
    private AuditLogger $audit;
    private string $correlationId = '';
    private string $clientIp = '127.0.0.1';

    public function __construct(
        private PDO $pdo,
        private CommunityService $communities,
        private SocialAuthorization $auth,
        private RateLimiter $limiter,
        ?AuditLogger $audit = null
    ) {
        $this->audit = $audit ?? new AuditLogger($pdo);
    }

    public function setRequestContext(string $correlationId, string $ip): void
    {
        $this->correlationId = $correlationId;
        $this->clientIp = $ip;
    }

    public function canViewDiscussions(array $community, ?int $viewerId): bool
    {
        if (($community['privacy'] ?? 'public') === 'public') {
            return true;
        }
        if ($viewerId === null) {
            return false;
        }
        $m = $this->communities->getMembership((int)$community['id'], $viewerId);
        return $m !== null && $m['status'] === 'active';
    }

    public function listDiscussions(array $community, ?int $viewerId, ?string $category = null, int $page = 1, int $limit = 20): array
    {
        if (!$this->canViewDiscussions($community, $viewerId)) {
            throw new RuntimeException('Join this private community to view discussions.', 403);
        }
        $cid = (int)$community['id'];
        $limit = max(1, min(50, $limit));
        $offset = max(0, ($page - 1) * $limit);
        $sql = "SELECT d.*, COALESCE(up.display_name, up.username, 'Member') AS author_name, up.username AS author_username,
                       (SELECT COUNT(*) FROM community_discussion_comments cc WHERE cc.discussion_id = d.id AND cc.status = 'active' AND cc.deleted_at IS NULL) AS comment_count,
                       (SELECT COUNT(*) FROM community_discussion_reactions cr WHERE cr.discussion_id = d.id) AS reaction_count
                FROM community_discussions d
                JOIN users u ON u.id = d.author_user_id
                LEFT JOIN user_profiles up ON up.user_id = u.id
                WHERE d.community_id = ? AND d.status = 'active' AND d.deleted_at IS NULL";
        $params = [$cid];
        if ($category !== null && $category !== '' && in_array($category, ['general', 'question', 'announcement', 'debate', 'poll'], true)) {
            $sql .= ' AND d.category = ?';
            $params[] = $category;
        }
        $sql .= ' ORDER BY d.is_pinned DESC, d.id DESC LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = $offset;
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        $discIds = [];
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['comment_count'] = (int)$r['comment_count'];
            $r['reaction_count'] = (int)$r['reaction_count'];
            $discIds[] = $r['id'];
        }
        $pollsByDisc = $this->getPollsForDiscussions($discIds, $viewerId);
        foreach ($rows as &$r) {
            $r['poll'] = $pollsByDisc[$r['id']] ?? null;
        }
        return $rows;
    }

    public function createDiscussion(int $userId, int $communityId, array $in): array
    {
        $cSt = $this->pdo->prepare("SELECT id FROM communities WHERE id = ? AND status = 'active' LIMIT 1");
        $cSt->execute([$communityId]);
        if (!$cSt->fetchColumn()) {
            throw new RuntimeException('Community not found.', 404);
        }
        $this->communities->requireActiveMember($communityId, $userId);
        if (!$this->limiter->allow("comm_post:{$userId}", 20, 600)) {
            throw new RuntimeException('Discussion posting rate limit reached.', 429);
        }

        $title = trim((string)($in['title'] ?? ''));
        $body = mb_substr(trim((string)($in['body'] ?? '')), 0, 8000);
        $category = (string)($in['category'] ?? 'general');
        if ($title === '' || mb_strlen($title) > 200) {
            throw new RuntimeException('Discussion title must be 1 to 200 characters.', 422);
        }
        if (!in_array($category, ['general', 'question', 'announcement', 'debate', 'poll'], true)) {
            $category = 'general';
        }

        $pollQuestion = trim((string)($in['poll_question'] ?? ''));
        $pollOptions = [];
        if (is_array($in['poll_options'] ?? null)) {
            foreach ($in['poll_options'] as $opt) {
                $t = trim((string)$opt);
                if ($t !== '') {
                    $pollOptions[] = mb_substr($t, 0, 180);
                }
            }
        }
        if ($pollQuestion !== '' && count($pollOptions) < 2) {
            throw new RuntimeException('Polls require at least 2 options.', 422);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT INTO community_discussions (community_id, author_user_id, title, body, category)
                 VALUES (?, ?, ?, ?, ?)"
            )->execute([$communityId, $userId, $title, $body, $pollQuestion !== '' ? 'poll' : $category]);
            $did = (int)$this->pdo->lastInsertId();

            if ($pollQuestion !== '') {
                $multi = !empty($in['allows_multiple']) ? 1 : 0;
                $closesAt = !empty($in['closes_at']) ? trim((string)$in['closes_at']) : null;
                $this->pdo->prepare('INSERT INTO community_polls (discussion_id, question, allows_multiple, closes_at) VALUES (?, ?, ?, ?)')
                    ->execute([$did, mb_substr($pollQuestion, 0, 250), $multi, $closesAt]);
                $pid = (int)$this->pdo->lastInsertId();
                $oSt = $this->pdo->prepare('INSERT INTO community_poll_options (poll_id, option_text, sort_order) VALUES (?, ?, ?)');
                foreach (array_slice($pollOptions, 0, 8) as $i => $optText) {
                    $oSt->execute([$pid, $optText, $i]);
                }
            }
            $this->pdo->commit();
            return $this->getDiscussionDetail($did, $userId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getDiscussionDetail(int $discussionId, ?int $viewerId): array
    {
        $st = $this->pdo->prepare(
            "SELECT d.*, c.slug AS community_slug, c.name AS community_name, c.privacy AS community_privacy,
                    COALESCE(up.display_name, up.username, 'Member') AS author_name, up.username AS author_username
             FROM community_discussions d
             JOIN communities c ON c.id = d.community_id
             JOIN users u ON u.id = d.author_user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE d.id = ? AND d.status = 'active' AND d.deleted_at IS NULL AND c.status = 'active' LIMIT 1"
        );
        $st->execute([$discussionId]);
        $disc = $st->fetch(PDO::FETCH_ASSOC);
        if (!$disc) {
            throw new RuntimeException('Discussion not found.', 404);
        }
        $comm = ['id' => (int)$disc['community_id'], 'privacy' => $disc['community_privacy']];
        if (!$this->canViewDiscussions($comm, $viewerId)) {
            throw new RuntimeException('Active membership required to view this private discussion.', 403);
        }

        $disc['id'] = (int)$disc['id'];
        $disc['community_id'] = (int)$disc['community_id'];
        $disc['poll'] = $this->getPollForDiscussion($disc['id'], $viewerId);

        $rSt = $this->pdo->prepare('SELECT reaction_type, COUNT(*) AS cnt FROM community_discussion_reactions WHERE discussion_id = ? GROUP BY reaction_type');
        $rSt->execute([$disc['id']]);
        $disc['reactions'] = $rSt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $disc['my_reaction'] = null;
        if ($viewerId) {
            $mrSt = $this->pdo->prepare('SELECT reaction_type FROM community_discussion_reactions WHERE discussion_id = ? AND user_id = ? LIMIT 1');
            $mrSt->execute([$disc['id'], $viewerId]);
            $mr = $mrSt->fetchColumn();
            $disc['my_reaction'] = $mr !== false ? (string)$mr : null;
        }

        $cSt = $this->pdo->prepare(
            "SELECT cc.*, COALESCE(up.display_name, up.username, 'Member') AS author_name, up.username AS author_username
             FROM community_discussion_comments cc
             JOIN users u ON u.id = cc.author_user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE cc.discussion_id = ? AND cc.status = 'active' AND cc.deleted_at IS NULL
             ORDER BY cc.id ASC"
        );
        $cSt->execute([$disc['id']]);
        $disc['comments'] = $cSt->fetchAll(PDO::FETCH_ASSOC);
        return $disc;
    }

    public function editDiscussion(int $userId, int $discussionId, array $in): array
    {
        $disc = $this->getDiscussionDetail($discussionId, $userId);
        $m = $this->communities->requireActiveMember((int)$disc['community_id'], $userId);
        if ((int)$disc['author_user_id'] !== $userId) {
            throw new RuntimeException('Only the discussion author can edit it.', 403);
        }
        if ((int)$disc['is_locked'] === 1 && !in_array($m['role'], ['owner', 'moderator'], true)) {
            throw new RuntimeException('Cannot edit a locked discussion.', 403);
        }
        $title = trim((string)($in['title'] ?? $disc['title']));
        $body = mb_substr(trim((string)($in['body'] ?? $disc['body'])), 0, 8000);
        if ($title === '' || mb_strlen($title) > 200) {
            throw new RuntimeException('Discussion title must be 1 to 200 characters.', 422);
        }
        $this->pdo->prepare('UPDATE community_discussions SET title = ?, body = ?, edited_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$title, $body, $discussionId]);
        return $this->getDiscussionDetail($discussionId, $userId);
    }

    public function addComment(int $userId, int $discussionId, string $body, ?int $parentCommentId = null): array
    {
        $disc = $this->getDiscussionDetail($discussionId, $userId);
        $m = $this->communities->requireActiveMember((int)$disc['community_id'], $userId);
        if (!$this->limiter->allow("comm_comment:{$userId}", 30, 600)) {
            throw new RuntimeException('Comment rate limit reached.', 429);
        }
        if ((int)$disc['is_locked'] === 1 && !in_array($m['role'], ['owner', 'moderator'], true)) {
            throw new RuntimeException('This discussion is locked.', 403);
        }
        if ($this->auth->isBlockedBetween($userId, (int)$disc['author_user_id'])) {
            throw new RuntimeException('Cannot comment due to account block.', 403);
        }

        $body = mb_substr(trim($body), 0, 4000);
        if ($body === '') {
            throw new RuntimeException('Comment body is required.', 422);
        }

        $depth = 1;
        if ($parentCommentId !== null && $parentCommentId > 0) {
            $curId = $parentCommentId;
            while ($curId !== null) {
                $pSt = $this->pdo->prepare('SELECT parent_comment_id FROM community_discussion_comments WHERE id = ? AND discussion_id = ?');
                $pSt->execute([$curId, $discussionId]);
                $row = $pSt->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    $parentCommentId = null;
                    break;
                }
                $depth++;
                if ($depth > 3) {
                    throw new RuntimeException('Maximum comment nesting depth (3) reached.', 422);
                }
                $curId = $row['parent_comment_id'] !== null ? (int)$row['parent_comment_id'] : null;
            }
        } else {
            $parentCommentId = null;
        }

        $this->pdo->prepare('INSERT INTO community_discussion_comments (discussion_id, author_user_id, parent_comment_id, body) VALUES (?, ?, ?, ?)')
            ->execute([$discussionId, $userId, $parentCommentId, $body]);
        $cid = (int)$this->pdo->lastInsertId();

        if ((int)$disc['author_user_id'] !== $userId) {
            $this->communities->notify((int)$disc['author_user_id'], 'New Reply in ' . $disc['community_name'], mb_substr($body, 0, 120), '/c/' . $disc['community_slug'] . '/d/' . $discussionId);
        }
        return ['comment_id' => $cid];
    }

    public function editComment(int $userId, int $commentId, string $body): array
    {
        $cSt = $this->pdo->prepare("SELECT * FROM community_discussion_comments WHERE id = ? AND status = 'active' AND deleted_at IS NULL LIMIT 1");
        $cSt->execute([$commentId]);
        $cm = $cSt->fetch(PDO::FETCH_ASSOC);
        if (!$cm) {
            throw new RuntimeException('Comment not found.', 404);
        }
        if ((int)$cm['author_user_id'] !== $userId) {
            throw new RuntimeException('Only the comment author can edit it.', 403);
        }
        $disc = $this->getDiscussionDetail((int)$cm['discussion_id'], $userId);
        $m = $this->communities->requireActiveMember((int)$disc['community_id'], $userId);
        if ((int)$disc['is_locked'] === 1 && !in_array($m['role'], ['owner', 'moderator'], true)) {
            throw new RuntimeException('Discussion is locked.', 403);
        }
        $body = mb_substr(trim($body), 0, 4000);
        if ($body === '') {
            throw new RuntimeException('Comment body is required.', 422);
        }
        $this->pdo->prepare('UPDATE community_discussion_comments SET body = ?, edited_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$body, $commentId]);
        return ['edited' => true, 'comment_id' => $commentId];
    }

    public function deleteComment(int $userId, int $commentId): array
    {
        $cSt = $this->pdo->prepare("SELECT * FROM community_discussion_comments WHERE id = ? AND status = 'active' AND deleted_at IS NULL LIMIT 1");
        $cSt->execute([$commentId]);
        $cm = $cSt->fetch(PDO::FETCH_ASSOC);
        if (!$cm) {
            throw new RuntimeException('Comment not found.', 404);
        }
        $disc = $this->getDiscussionDetail((int)$cm['discussion_id'], $userId);
        if ((int)$cm['author_user_id'] !== $userId) {
            $this->communities->requireModerator((int)$disc['community_id'], $userId);
        }
        $this->pdo->prepare("UPDATE community_discussion_comments SET status = 'removed', deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$commentId]);
        return ['deleted' => true, 'comment_id' => $commentId];
    }

    public function reactToDiscussion(int $userId, int $discussionId, string $reactionType = 'upvote'): array
    {
        if (!in_array($reactionType, ['upvote', 'like', 'helpful'], true)) {
            throw new RuntimeException('Invalid reaction type.', 422);
        }
        if (!$this->limiter->allow("comm_react:{$userId}", 60, 600)) {
            throw new RuntimeException('Reaction rate limit reached.', 429);
        }
        $disc = $this->getDiscussionDetail($discussionId, $userId);
        $this->communities->requireActiveMember((int)$disc['community_id'], $userId);
        if ($this->auth->isBlockedBetween($userId, (int)$disc['author_user_id'])) {
            throw new RuntimeException('Cannot react due to account block.', 403);
        }

        $this->pdo->prepare(
            'INSERT INTO community_discussion_reactions (discussion_id, user_id, reaction_type) VALUES (?, ?, ?)
             ON CONFLICT(discussion_id, user_id) DO UPDATE SET reaction_type = excluded.reaction_type'
        )->execute([$discussionId, $userId, $reactionType]);
        return ['reacted' => true, 'reaction_type' => $reactionType];
    }

    public function removeReaction(int $userId, int $discussionId): array
    {
        $disc = $this->getDiscussionDetail($discussionId, $userId);
        $this->communities->requireActiveMember((int)$disc['community_id'], $userId);
        $this->pdo->prepare('DELETE FROM community_discussion_reactions WHERE discussion_id = ? AND user_id = ?')
            ->execute([$discussionId, $userId]);
        return ['removed' => true, 'discussion_id' => $discussionId];
    }

    public function votePoll(int $userId, int $pollId, array $optionIds): array
    {
        $pSt = $this->pdo->prepare(
            "SELECT p.*, d.community_id, d.is_locked
             FROM community_polls p
             JOIN community_discussions d ON d.id = p.discussion_id
             JOIN communities c ON c.id = d.community_id
             WHERE p.id = ? AND d.status = 'active' AND d.deleted_at IS NULL AND c.status = 'active'"
        );
        $pSt->execute([$pollId]);
        $poll = $pSt->fetch(PDO::FETCH_ASSOC);
        if (!$poll) {
            throw new RuntimeException('Poll not found.', 404);
        }
        $this->communities->requireActiveMember((int)$poll['community_id'], $userId);
        if ((int)$poll['is_locked'] === 1) {
            throw new RuntimeException('Poll is locked.', 403);
        }
        if (!empty($poll['closes_at']) && strtotime((string)$poll['closes_at']) < time()) {
            throw new RuntimeException('Poll has expired.', 403);
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $optionIds), fn (int $x): bool => $x > 0)));
        if (!$cleanIds) {
            throw new RuntimeException('Select at least one poll option.', 422);
        }
        if ((int)$poll['allows_multiple'] === 0 && count($cleanIds) > 1) {
            $cleanIds = [$cleanIds[0]];
        }

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $validStmt = $this->pdo->prepare("SELECT id FROM community_poll_options WHERE poll_id = ? AND id IN ({$placeholders})");
        $validStmt->execute(array_merge([$pollId], $cleanIds));
        $validIds = array_map('intval', $validStmt->fetchAll(PDO::FETCH_COLUMN));
        if (!$validIds) {
            throw new RuntimeException('Invalid poll option selected.', 422);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM community_poll_votes WHERE poll_id = ? AND user_id = ?')->execute([$pollId, $userId]);
            $vSt = $this->pdo->prepare('INSERT INTO community_poll_votes (poll_id, option_id, user_id) VALUES (?, ?, ?)');
            foreach ($validIds as $oid) {
                $vSt->execute([$pollId, $oid, $userId]);
            }
            $this->pdo->commit();
            return ['voted' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function removeVote(int $userId, int $pollId): array
    {
        $pSt = $this->pdo->prepare(
            "SELECT p.*, d.community_id, d.is_locked
             FROM community_polls p
             JOIN community_discussions d ON d.id = p.discussion_id
             JOIN communities c ON c.id = d.community_id
             WHERE p.id = ? AND d.status = 'active' AND d.deleted_at IS NULL AND c.status = 'active'"
        );
        $pSt->execute([$pollId]);
        $poll = $pSt->fetch(PDO::FETCH_ASSOC);
        if (!$poll) {
            throw new RuntimeException('Poll not found.', 404);
        }
        $this->communities->requireActiveMember((int)$poll['community_id'], $userId);
        if ((int)$poll['is_locked'] === 1) {
            throw new RuntimeException('Poll is locked.', 403);
        }
        if (!empty($poll['closes_at']) && strtotime((string)$poll['closes_at']) < time()) {
            throw new RuntimeException('Poll has expired.', 403);
        }

        $this->pdo->prepare('DELETE FROM community_poll_votes WHERE poll_id = ? AND user_id = ?')
            ->execute([$pollId, $userId]);
        return ['removed' => true, 'poll_id' => $pollId];
    }

    public function moderateDiscussion(int $actorId, int $discussionId, string $action): array
    {
        $disc = $this->getDiscussionDetail($discussionId, $actorId);
        $cid = (int)$disc['community_id'];
        if ($action === 'remove' && (int)$disc['author_user_id'] === $actorId) {
            $this->pdo->prepare("UPDATE community_discussions SET status = 'removed', deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$discussionId]);
            $this->audit->record($actorId, 'discussion.removed', 'discussion', $discussionId, ['community_id' => $cid, 'by_author' => true], $this->correlationId, $this->clientIp);
            return ['status' => 'removed'];
        }
        $this->communities->requireModerator($cid, $actorId);
        match ($action) {
            'pin' => $this->pdo->prepare('UPDATE community_discussions SET is_pinned = 1 WHERE id = ?')->execute([$discussionId]),
            'unpin' => $this->pdo->prepare('UPDATE community_discussions SET is_pinned = 0 WHERE id = ?')->execute([$discussionId]),
            'lock' => $this->pdo->prepare('UPDATE community_discussions SET is_locked = 1 WHERE id = ?')->execute([$discussionId]),
            'unlock' => $this->pdo->prepare('UPDATE community_discussions SET is_locked = 0 WHERE id = ?')->execute([$discussionId]),
            'remove' => $this->pdo->prepare("UPDATE community_discussions SET status = 'removed', deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$discussionId]),
            default => throw new RuntimeException('Invalid moderation action.', 422),
        };
        $auditAction = match ($action) {
            'pin' => 'discussion.pinned',
            'unpin' => 'discussion.unpinned',
            'lock' => 'discussion.locked',
            'unlock' => 'discussion.unlocked',
            'remove' => 'discussion.removed',
        };
        $this->audit->record($actorId, $auditAction, 'discussion', $discussionId, ['community_id' => $cid], $this->correlationId, $this->clientIp);
        return ['action' => $action];
    }

    public function reportTarget(int $userId, int $communityId, string $targetType, int $targetId, string $reason): array
    {
        $this->communities->requireActiveMember($communityId, $userId);
        if (!$this->limiter->allow("comm_report:{$userId}", 15, 600)) {
            throw new RuntimeException('Report rate limit reached.', 429);
        }
        if (!in_array($targetType, ['discussion', 'comment', 'member'], true)) {
            throw new RuntimeException('Invalid report target.', 422);
        }
        $reason = mb_substr(trim($reason), 0, 1000);
        if ($reason === '') {
            throw new RuntimeException('Report reason is required.', 422);
        }
        $this->pdo->prepare("INSERT INTO community_reports (community_id, reporter_user_id, target_type, target_id, reason, status) VALUES (?, ?, ?, ?, ?, 'open')")
            ->execute([$communityId, $userId, $targetType, $targetId, $reason]);
        return ['report_id' => (int)$this->pdo->lastInsertId()];
    }

    public function listReports(int $actorId, int $communityId): array
    {
        $this->communities->requireModerator($communityId, $actorId);
        $st = $this->pdo->prepare('SELECT * FROM community_reports WHERE community_id = ? ORDER BY id DESC LIMIT 50');
        $st->execute([$communityId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function resolveReport(int $actorId, int $communityId, int $reportId, string $decision, string $notes = ''): array
    {
        $this->communities->requireModerator($communityId, $actorId);
        if (!in_array($decision, ['resolved', 'dismissed'], true)) {
            throw new RuntimeException('Invalid resolution decision.', 422);
        }
        $chk = $this->pdo->prepare('SELECT id FROM community_reports WHERE id = ? AND community_id = ?');
        $chk->execute([$reportId, $communityId]);
        if (!$chk->fetchColumn()) {
            throw new RuntimeException('Report not found.', 404);
        }
        $this->pdo->prepare('UPDATE community_reports SET status = ?, resolved_by = ?, resolution_notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND community_id = ?')
            ->execute([$decision, $actorId, mb_substr(trim($notes), 0, 500), $reportId, $communityId]);
        $this->audit->record($actorId, 'report.reviewed', 'report', $reportId, ['community_id' => $communityId, 'decision' => $decision], $this->correlationId, $this->clientIp);
        return ['status' => $decision];
    }

    public function searchDiscussions(string $query, ?int $viewerId, int $limit = 20): array
    {
        $q = trim($query);
        if ($q === '') {
            return [];
        }
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $vid = $viewerId ?? 0;
        $limit = max(1, min(50, $limit));
        $st = $this->pdo->prepare(
            "SELECT d.id, d.title, d.category, d.created_at, c.slug AS community_slug, c.name AS community_name, c.privacy
             FROM community_discussions d
             JOIN communities c ON c.id = d.community_id
             WHERE d.status = 'active' AND d.deleted_at IS NULL AND c.status = 'active'
               AND (c.privacy = 'public' OR EXISTS (SELECT 1 FROM community_members cm WHERE cm.community_id = c.id AND cm.user_id = ? AND cm.status = 'active'))
               AND (d.title LIKE ? ESCAPE '\\' OR d.body LIKE ? ESCAPE '\\')
             ORDER BY d.id DESC
             LIMIT ?"
        );
        $st->execute([$vid, $like, $like, $limit]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getPollForDiscussion(int $discussionId, ?int $viewerId): ?array
    {
        $map = $this->getPollsForDiscussions([$discussionId], $viewerId);
        return $map[$discussionId] ?? null;
    }

    /**
     * Batch-loads polls, options with vote counts, and viewer votes in O(1) queries.
     *
     * @param int[] $discussionIds
     * @return array<int, array>
     */
    private function getPollsForDiscussions(array $discussionIds, ?int $viewerId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $discussionIds), fn (int $x): bool => $x > 0)));
        if (!$ids) {
            return [];
        }
        $dPh = implode(',', array_fill(0, count($ids), '?'));
        $pSt = $this->pdo->prepare("SELECT * FROM community_polls WHERE discussion_id IN ({$dPh})");
        $pSt->execute($ids);
        $polls = $pSt->fetchAll(PDO::FETCH_ASSOC);
        if (!$polls) {
            return [];
        }

        $pollMap = [];
        $pollIds = [];
        foreach ($polls as $p) {
            $pid = (int)$p['id'];
            $p['id'] = $pid;
            $p['discussion_id'] = (int)$p['discussion_id'];
            $p['options'] = [];
            $p['my_votes'] = [];
            $pollMap[$pid] = $p;
            $pollIds[] = $pid;
        }

        $pPh = implode(',', array_fill(0, count($pollIds), '?'));
        $oSt = $this->pdo->prepare(
            "SELECT o.*, COALESCE(vc.cnt, 0) AS vote_count
             FROM community_poll_options o
             LEFT JOIN (SELECT option_id, COUNT(*) AS cnt FROM community_poll_votes WHERE poll_id IN ({$pPh}) GROUP BY option_id) vc
               ON vc.option_id = o.id
             WHERE o.poll_id IN ({$pPh})
             ORDER BY o.sort_order ASC, o.id ASC"
        );
        $oSt->execute(array_merge($pollIds, $pollIds));
        foreach ($oSt->fetchAll(PDO::FETCH_ASSOC) as $opt) {
            $pid = (int)$opt['poll_id'];
            $opt['vote_count'] = (int)$opt['vote_count'];
            if (isset($pollMap[$pid])) {
                $pollMap[$pid]['options'][] = $opt;
            }
        }

        if ($viewerId !== null && $viewerId > 0) {
            $vSt = $this->pdo->prepare("SELECT poll_id, option_id FROM community_poll_votes WHERE poll_id IN ({$pPh}) AND user_id = ?");
            $vSt->execute(array_merge($pollIds, [$viewerId]));
            foreach ($vSt->fetchAll(PDO::FETCH_ASSOC) as $v) {
                $pid = (int)$v['poll_id'];
                if (isset($pollMap[$pid])) {
                    $pollMap[$pid]['my_votes'][] = (int)$v['option_id'];
                }
            }
        }

        $byDisc = [];
        foreach ($pollMap as $p) {
            $byDisc[$p['discussion_id']] = $p;
        }
        return $byDisc;
    }
}
