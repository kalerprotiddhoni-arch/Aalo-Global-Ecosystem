<?php
declare(strict_types=1);

namespace App\Community;

require_once dirname(__DIR__) . '/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/Support/ErrorHandler.php';

use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;
use PDO;
use RuntimeException;

final class CommunityService
{
    private AuditLogger $audit;
    private string $correlationId = '';
    private string $clientIp = '127.0.0.1';

    public function __construct(
        private PDO $pdo,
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

    public function createCommunity(int $userId, array $in): array
    {
        if (!$this->limiter->allow("comm_create:{$userId}", 10, 3600)) {
            throw new RuntimeException('Community creation rate limit reached.', 429);
        }
        $name = trim((string)($in['name'] ?? ''));
        $description = mb_substr(trim((string)($in['description'] ?? '')), 0, 1000);
        $rules = mb_substr(trim((string)($in['rules_text'] ?? '')), 0, 2000);
        $privacy = (string)($in['privacy'] ?? 'public');

        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Community name must be 1 to 100 characters.', 422);
        }
        if (!in_array($privacy, ['public', 'private', 'invite_only'], true)) {
            throw new RuntimeException('Invalid community privacy.', 422);
        }

        $rawSlug = trim((string)($in['slug'] ?? ''));
        $slug = strtolower(preg_replace('/[^a-z0-9-]+/i', '-', $rawSlug !== '' ? $rawSlug : $name) ?? '');
        $slug = trim($slug, '-');
        if ($slug === '' || strlen($slug) < 3) {
            $slug = 'comm-' . bin2hex(random_bytes(3));
        }
        $slug = substr($slug, 0, 64);

        $chk = $this->pdo->prepare('SELECT id FROM communities WHERE slug = ? LIMIT 1');
        $chk->execute([$slug]);
        if ($chk->fetchColumn()) {
            $slug = substr($slug, 0, 56) . '-' . bin2hex(random_bytes(3));
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT INTO communities (slug, name, description, rules_text, privacy, created_by, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'active')"
            )->execute([$slug, $name, $description, $rules, $privacy, $userId]);
            $cid = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare(
                "INSERT INTO community_members (community_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')"
            )->execute([$cid, $userId]);
            $this->pdo->commit();
            $this->audit->record($userId, 'community.created', 'community', $cid, ['slug' => $slug, 'privacy' => $privacy], $this->correlationId, $this->clientIp);
            return $this->getCommunityBySlug($slug, $userId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function listCommunities(?int $viewerId, string $query = ''): array
    {
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($query)) . '%';
        $vid = $viewerId ?? 0;
        $sql = "SELECT c.*,
                       (SELECT COUNT(*) FROM community_members cm WHERE cm.community_id = c.id AND cm.status = 'active') AS member_count,
                       (SELECT COUNT(*) FROM community_discussions cd WHERE cd.community_id = c.id AND cd.status = 'active' AND cd.deleted_at IS NULL) AS discussion_count,
                       (SELECT cm2.role FROM community_members cm2 WHERE cm2.community_id = c.id AND cm2.user_id = ? LIMIT 1) AS viewer_role,
                       (SELECT cm3.status FROM community_members cm3 WHERE cm3.community_id = c.id AND cm3.user_id = ? LIMIT 1) AS viewer_status
                FROM communities c
                WHERE c.status = 'active'
                  AND (c.privacy IN ('public', 'private')
                       OR EXISTS (SELECT 1 FROM community_members cmv WHERE cmv.community_id = c.id AND cmv.user_id = ? AND cmv.status IN ('active', 'invited')))";
        $params = [$vid, $vid, $vid];
        if (trim($query) !== '') {
            $sql .= " AND (c.name LIKE ? ESCAPE '\\' OR c.description LIKE ? ESCAPE '\\')";
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= ' ORDER BY member_count DESC, c.id DESC LIMIT 50';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getCommunityBySlug(string $slug, ?int $viewerId): array
    {
        $st = $this->pdo->prepare("SELECT * FROM communities WHERE slug = ? AND status = 'active' LIMIT 1");
        $st->execute([strtolower(trim($slug))]);
        $comm = $st->fetch(PDO::FETCH_ASSOC);
        if (!$comm) {
            throw new RuntimeException('Community not found.', 404);
        }
        $cid = (int)$comm['id'];
        $membership = $viewerId ? $this->getMembership($cid, $viewerId) : null;

        if ($comm['privacy'] === 'invite_only') {
            if (!$membership || !in_array($membership['status'], ['active', 'invited'], true)) {
                throw new RuntimeException('Community not found or invite required.', 404);
            }
        }

        $comm['id'] = $cid;
        $comm['member_count'] = (int)$this->pdo->query("SELECT COUNT(*) FROM community_members WHERE community_id = {$cid} AND status = 'active'")->fetchColumn();
        $comm['viewer_membership'] = $membership;
        return $comm;
    }

    public function getMembership(int $communityId, int $userId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM community_members WHERE community_id = ? AND user_id = ? LIMIT 1');
        $st->execute([$communityId, $userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function requireActiveMember(int $communityId, int $userId): array
    {
        $m = $this->getMembership($communityId, $userId);
        if (!$m || $m['status'] !== 'active') {
            throw new RuntimeException('Active community membership required.', 403);
        }
        return $m;
    }

    public function requireModerator(int $communityId, int $userId): array
    {
        $m = $this->requireActiveMember($communityId, $userId);
        if (!in_array($m['role'], ['owner', 'moderator'], true)) {
            throw new RuntimeException('Community moderator or owner privileges required.', 403);
        }
        return $m;
    }

    public function requireOwner(int $communityId, int $userId): array
    {
        $m = $this->requireActiveMember($communityId, $userId);
        if ($m['role'] !== 'owner') {
            throw new RuntimeException('Community owner privileges required.', 403);
        }
        return $m;
    }

    public function editCommunity(int $actorId, int $communityId, array $in): array
    {
        $this->requireOwner($communityId, $actorId);
        $cSt = $this->pdo->prepare("SELECT * FROM communities WHERE id = ? AND status = 'active' LIMIT 1");
        $cSt->execute([$communityId]);
        $comm = $cSt->fetch(PDO::FETCH_ASSOC);
        if (!$comm) {
            throw new RuntimeException('Community not found.', 404);
        }

        $name = array_key_exists('name', $in) ? trim((string)$in['name']) : (string)$comm['name'];
        $description = array_key_exists('description', $in) ? mb_substr(trim((string)$in['description']), 0, 1000) : (string)$comm['description'];
        $rules = array_key_exists('rules_text', $in) ? mb_substr(trim((string)$in['rules_text']), 0, 2000) : (string)$comm['rules_text'];
        $privacy = array_key_exists('privacy', $in) ? (string)$in['privacy'] : (string)$comm['privacy'];

        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Community name must be 1 to 100 characters.', 422);
        }
        if (!in_array($privacy, ['public', 'private', 'invite_only'], true)) {
            throw new RuntimeException('Invalid community privacy.', 422);
        }

        $this->pdo->prepare(
            "UPDATE communities SET name = ?, description = ?, rules_text = ?, privacy = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
        )->execute([$name, $description, $rules, $privacy, $communityId]);

        $this->audit->record($actorId, 'community.updated', 'community', $communityId, ['privacy' => $privacy], $this->correlationId, $this->clientIp);
        if ($privacy !== (string)$comm['privacy'] || $rules !== (string)$comm['rules_text']) {
            $this->audit->record($actorId, 'community.settings_changed', 'community', $communityId, ['old_privacy' => $comm['privacy'], 'new_privacy' => $privacy], $this->correlationId, $this->clientIp);
        }

        return $this->getCommunityBySlug((string)$comm['slug'], $actorId);
    }

    public function updateCommunitySettings(int $actorId, int $communityId, array $in): array
    {
        return $this->editCommunity($actorId, $communityId, $in);
    }

    public function deleteCommunity(int $actorId, int $communityId): array
    {
        $this->requireOwner($communityId, $actorId);
        $cSt = $this->pdo->prepare("SELECT id FROM communities WHERE id = ? AND status = 'active' LIMIT 1");
        $cSt->execute([$communityId]);
        if (!$cSt->fetchColumn()) {
            throw new RuntimeException('Community not found.', 404);
        }

        $this->pdo->prepare(
            "UPDATE communities SET status = 'archived', updated_at = CURRENT_TIMESTAMP WHERE id = ?"
        )->execute([$communityId]);

        $this->audit->record($actorId, 'community.archived', 'community', $communityId, [], $this->correlationId, $this->clientIp);
        return ['deleted' => true, 'community_id' => $communityId, 'status' => 'archived'];
    }

    public function restoreCommunity(int $actorId, int $communityId): array
    {
        $this->requireOwner($communityId, $actorId);
        $cSt = $this->pdo->prepare("SELECT * FROM communities WHERE id = ? LIMIT 1");
        $cSt->execute([$communityId]);
        $comm = $cSt->fetch(PDO::FETCH_ASSOC);
        if (!$comm) {
            throw new RuntimeException('Community not found.', 404);
        }
        if ($comm['status'] !== 'archived') {
            throw new RuntimeException('Community is not archived.', 422);
        }
        $this->pdo->prepare("UPDATE communities SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$communityId]);
        $this->audit->record($actorId, 'community.restored', 'community', $communityId, ['slug' => $comm['slug']], $this->correlationId, $this->clientIp);
        return $this->getCommunityBySlug((string)$comm['slug'], $actorId);
    }

    public function joinCommunity(int $userId, int $communityId): array
    {
        $cSt = $this->pdo->prepare("SELECT * FROM communities WHERE id = ? AND status = 'active' LIMIT 1");
        $cSt->execute([$communityId]);
        $comm = $cSt->fetch(PDO::FETCH_ASSOC);
        if (!$comm) {
            throw new RuntimeException('Community not found.', 404);
        }

        $existing = $this->getMembership($communityId, $userId);
        if ($existing) {
            if ($existing['status'] === 'banned') {
                throw new RuntimeException('You are banned from this community.', 403);
            }
            if ($existing['status'] === 'active') {
                return ['status' => 'active'];
            }
            if ($existing['status'] === 'pending') {
                return ['status' => 'pending'];
            }
            if ($existing['status'] === 'invited') {
                $this->pdo->prepare("UPDATE community_members SET status = 'active', joined_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([(int)$existing['id']]);
                return ['status' => 'active'];
            }
        }

        if ($comm['privacy'] === 'invite_only') {
            throw new RuntimeException('This community is invite-only.', 403);
        }

        $newStatus = $comm['privacy'] === 'public' ? 'active' : 'pending';
        $this->pdo->prepare(
            "INSERT INTO community_members (community_id, user_id, role, status) VALUES (?, ?, 'member', ?)
             ON CONFLICT(community_id, user_id) DO UPDATE SET status = excluded.status, role = 'member', updated_at = CURRENT_TIMESTAMP"
        )->execute([$communityId, $userId, $newStatus]);

        if ($newStatus === 'pending') {
            $mods = $this->pdo->prepare("SELECT user_id FROM community_members WHERE community_id = ? AND status = 'active' AND role IN ('owner','moderator')");
            $mods->execute([$communityId]);
            foreach ($mods->fetchAll(PDO::FETCH_COLUMN) as $modId) {
                $this->notify((int)$modId, 'Join Request: ' . $comm['name'], 'A user requested to join your private community.', '/c/' . $comm['slug'] . '/moderation');
            }
        }
        return ['status' => $newStatus];
    }

    public function leaveCommunity(int $userId, int $communityId): array
    {
        $m = $this->requireActiveMember($communityId, $userId);
        if ($m['role'] === 'owner') {
            throw new RuntimeException('Community owner cannot leave without transferring ownership.', 422);
        }
        $this->pdo->prepare("UPDATE community_members SET status = 'left', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([(int)$m['id']]);
        return ['status' => 'left'];
    }

    public function inviteUser(int $actorId, int $communityId, int $targetUserId): array
    {
        $this->requireModerator($communityId, $actorId);
        if (!$this->limiter->allow("comm_invite:{$actorId}", 20, 600)) {
            throw new RuntimeException('Invitation rate limit reached.', 429);
        }
        if ($targetUserId <= 0 || $targetUserId === $actorId) {
            throw new RuntimeException('Invalid target user.', 422);
        }
        if ($this->auth->isBlockedBetween($actorId, $targetUserId)) {
            throw new RuntimeException('Cannot invite blocked user.', 403);
        }
        $cSt = $this->pdo->prepare('SELECT slug, name FROM communities WHERE id = ?');
        $cSt->execute([$communityId]);
        $comm = $cSt->fetch(PDO::FETCH_ASSOC);
        if (!$comm) {
            throw new RuntimeException('Community not found.', 404);
        }

        $existing = $this->getMembership($communityId, $targetUserId);
        if ($existing && $existing['status'] === 'banned') {
            throw new RuntimeException('Target user is banned from this community.', 403);
        }
        if ($existing && $existing['status'] === 'active') {
            return ['status' => 'already_active'];
        }
        if ($existing && $existing['status'] === 'invited') {
            return ['status' => 'invited'];
        }

        $this->pdo->prepare(
            "INSERT INTO community_members (community_id, user_id, role, status) VALUES (?, ?, 'member', 'invited')
             ON CONFLICT(community_id, user_id) DO UPDATE SET status = 'invited', updated_at = CURRENT_TIMESTAMP"
        )->execute([$communityId, $targetUserId]);

        $this->notify($targetUserId, 'Community Invite: ' . $comm['name'], 'You were invited to join ' . $comm['name'] . '.', '/c/' . $comm['slug']);
        return ['status' => 'invited'];
    }

    public function moderateMember(int $actorId, int $communityId, string $action, int $targetUserId, ?string $role = null): array
    {
        $actor = $this->requireModerator($communityId, $actorId);
        $target = $this->getMembership($communityId, $targetUserId);
        if (!$target) {
            throw new RuntimeException('Member record not found.', 404);
        }
        if ($target['role'] === 'owner') {
            throw new RuntimeException('Cannot moderate community owner.', 403);
        }

        $cSt = $this->pdo->prepare('SELECT slug, name FROM communities WHERE id = ?');
        $cSt->execute([$communityId]);
        $comm = $cSt->fetch(PDO::FETCH_ASSOC);

        if ($action === 'approve') {
            $this->pdo->prepare("UPDATE community_members SET status = 'active', joined_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$target['id']]);
            if ($comm) {
                $this->notify($targetUserId, 'Request Approved: ' . $comm['name'], 'Your request to join ' . $comm['name'] . ' was approved.', '/c/' . $comm['slug']);
            }
            $this->audit->record($actorId, 'member.approved', 'community_member', $targetUserId, ['community_id' => $communityId], $this->correlationId, $this->clientIp);
            return ['status' => 'active'];
        }
        if ($action === 'reject') {
            $this->pdo->prepare("UPDATE community_members SET status = 'left', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$target['id']]);
            $this->audit->record($actorId, 'member.removed', 'community_member', $targetUserId, ['community_id' => $communityId, 'reason' => 'rejected'], $this->correlationId, $this->clientIp);
            return ['status' => 'rejected'];
        }
        if ($action === 'ban') {
            if ($actor['role'] !== 'owner' && $target['role'] === 'moderator') {
                throw new RuntimeException('Only the owner can ban a moderator.', 403);
            }
            $this->pdo->prepare("UPDATE community_members SET status = 'banned', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$target['id']]);
            $this->audit->record($actorId, 'member.banned', 'community_member', $targetUserId, ['community_id' => $communityId], $this->correlationId, $this->clientIp);
            return ['status' => 'banned'];
        }
        if ($action === 'unban') {
            $this->pdo->prepare("UPDATE community_members SET status = 'left', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$target['id']]);
            $this->audit->record($actorId, 'member.unbanned', 'community_member', $targetUserId, ['community_id' => $communityId], $this->correlationId, $this->clientIp);
            return ['status' => 'unbanned'];
        }
        if ($action === 'set_role') {
            if ($actor['role'] !== 'owner') {
                throw new RuntimeException('Only community owner can assign roles.', 403);
            }
            if (!in_array($role, ['moderator', 'member'], true)) {
                throw new RuntimeException('Invalid role.', 422);
            }
            $this->pdo->prepare("UPDATE community_members SET role = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$role, (int)$target['id']]);
            $this->audit->record($actorId, 'member.role_changed', 'community_member', $targetUserId, ['community_id' => $communityId, 'role' => $role], $this->correlationId, $this->clientIp);
            return ['role' => $role];
        }
        throw new RuntimeException('Invalid moderation action.', 422);
    }

    public function listMembers(int $communityId, ?int $viewerId, ?string $statusFilter = 'active'): array
    {
        $cSt = $this->pdo->prepare('SELECT privacy FROM communities WHERE id = ?');
        $cSt->execute([$communityId]);
        $privacy = (string)$cSt->fetchColumn();
        if ($privacy !== 'public') {
            if (!$viewerId) {
                throw new RuntimeException('Membership required.', 403);
            }
            $this->requireActiveMember($communityId, $viewerId);
        }

        $sql = "SELECT cm.*, up.display_name, up.username
                FROM community_members cm
                JOIN users u ON u.id = cm.user_id
                LEFT JOIN user_profiles up ON up.user_id = u.id
                WHERE cm.community_id = ?";
        $params = [$communityId];
        if ($statusFilter !== null) {
            $sql .= ' AND cm.status = ?';
            $params[] = $statusFilter;
        }
        $sql .= " ORDER BY CASE cm.role WHEN 'owner' THEN 0 WHEN 'moderator' THEN 1 ELSE 2 END, cm.id ASC";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function notify(int $userId, string $title, string $message, string $actionUrl): void
    {
        $this->pdo->prepare(
            "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'social', ?, ?, ?)"
        )->execute([$userId, mb_substr($title, 0, 140), mb_substr($message, 0, 500), $actionUrl]);
    }
}
