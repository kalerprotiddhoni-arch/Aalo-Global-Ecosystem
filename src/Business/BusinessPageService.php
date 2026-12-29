<?php
declare(strict_types=1);

namespace App\Business;

require_once dirname(__DIR__) . '/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/Support/ErrorHandler.php';

use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;
use App\Support\Security;
use App\Support\Validator;
use PDO;
use RuntimeException;

final class BusinessPageService
{
    private const PAGE_TYPES = ['business', 'organization', 'nonprofit', 'institution', 'media', 'community_org'];
    private const TEAM_ROLES = ['admin', 'editor', 'analyst'];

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

    public function createPage(int $userId, array $in): array
    {
        if (!$this->limiter->allow("bp_create:{$userId}", 10, 3600)) {
            throw new RuntimeException('Page creation rate limit reached.', 429);
        }

        $name = trim((string)($in['name'] ?? ''));
        $pageType = (string)($in['page_type'] ?? 'business');
        $category = mb_substr(trim((string)($in['category'] ?? 'general')), 0, 64) ?: 'general';
        $tagline = mb_substr(trim((string)($in['tagline'] ?? '')), 0, 160);
        $about = mb_substr(trim((string)($in['about'] ?? '')), 0, 2000);
        $website = $this->sanitizeUrl((string)($in['website_url'] ?? ''));
        $email = trim((string)($in['contact_email'] ?? ''));
        $location = mb_substr(trim((string)($in['location_text'] ?? '')), 0, 120);
        $visibility = (string)($in['visibility'] ?? 'public');

        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Page name must be 1 to 100 characters.', 422);
        }
        if (!in_array($pageType, self::PAGE_TYPES, true)) {
            throw new RuntimeException('Invalid page type.', 422);
        }
        if (!in_array($visibility, ['public', 'unlisted'], true)) {
            throw new RuntimeException('Invalid page visibility.', 422);
        }
        if ($email !== '' && !Validator::isValidEmail($email)) {
            throw new RuntimeException('Invalid contact email address.', 422);
        }

        $rawSlug = trim((string)($in['slug'] ?? ''));
        $slug = strtolower(preg_replace('/[^a-z0-9-]+/i', '-', $rawSlug !== '' ? $rawSlug : $name) ?? '');
        $slug = trim($slug, '-');
        if ($slug === '' || strlen($slug) < 3) {
            $slug = 'page-' . bin2hex(random_bytes(3));
        }
        $slug = substr($slug, 0, 64);
        $chk = $this->pdo->prepare('SELECT id FROM business_pages WHERE slug = ? LIMIT 1');
        $chk->execute([$slug]);
        if ($chk->fetchColumn()) {
            $slug = substr($slug, 0, 56) . '-' . bin2hex(random_bytes(3));
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT INTO business_pages (slug, name, page_type, category, tagline, about, website_url, contact_email, location_text, visibility, created_by, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')"
            )->execute([$slug, $name, $pageType, $category, $tagline, $about, $website, $email, $location, $visibility, $userId]);
            $pageId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare(
                "INSERT INTO business_page_members (page_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')"
            )->execute([$pageId, $userId]);
            $this->pdo->commit();

            $this->audit->record($userId, 'business.created', 'business_page', $pageId, ['slug' => $slug, 'page_type' => $pageType], $this->correlationId, $this->clientIp);
            return $this->getPageBySlug($slug, $userId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function listPages(?int $viewerId, string $query = '', ?string $pageType = null): array
    {
        $vid = $viewerId ?? 0;
        $sql = "SELECT bp.*,
                       (SELECT COUNT(*) FROM business_page_followers bpf WHERE bpf.page_id = bp.id) AS follower_count,
                       (SELECT bpm.role FROM business_page_members bpm WHERE bpm.page_id = bp.id AND bpm.user_id = ? AND bpm.status = 'active' LIMIT 1) AS viewer_role
                FROM business_pages bp
                WHERE bp.status = 'active'
                  AND (bp.visibility = 'public'
                       OR EXISTS (SELECT 1 FROM business_page_members bpm2 WHERE bpm2.page_id = bp.id AND bpm2.user_id = ? AND bpm2.status = 'active'))";
        $params = [$vid, $vid];
        if (trim($query) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($query));
            $like = '%' . $escaped . '%';
            $sql .= " AND (bp.name LIKE ? ESCAPE '!' OR bp.tagline LIKE ? ESCAPE '!' OR bp.category LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($pageType !== null && in_array($pageType, self::PAGE_TYPES, true)) {
            $sql .= ' AND bp.page_type = ?';
            $params[] = $pageType;
        }
        $sql .= ' ORDER BY follower_count DESC, bp.id DESC LIMIT 50';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPageBySlug(string $slug, ?int $viewerId): array
    {
        $st = $this->pdo->prepare("SELECT * FROM business_pages WHERE slug = ? AND status = 'active' LIMIT 1");
        $st->execute([strtolower(trim($slug))]);
        $page = $st->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            throw new RuntimeException('Business page not found.', 404);
        }
        $pid = (int)$page['id'];
        $page['id'] = $pid;
        $page['follower_count'] = (int)$this->pdo->query("SELECT COUNT(*) FROM business_page_followers WHERE page_id = {$pid}")->fetchColumn();
        $page['viewer_membership'] = $viewerId ? $this->getMembership($pid, $viewerId) : null;
        $page['viewer_following'] = false;
        if ($viewerId) {
            $fSt = $this->pdo->prepare('SELECT 1 FROM business_page_followers WHERE page_id = ? AND user_id = ? LIMIT 1');
            $fSt->execute([$pid, $viewerId]);
            $page['viewer_following'] = (bool)$fSt->fetchColumn();
        }
        return $page;
    }

    public function getMembership(int $pageId, int $userId): ?array
    {
        $st = $this->pdo->prepare("SELECT * FROM business_page_members WHERE page_id = ? AND user_id = ? AND status = 'active' LIMIT 1");
        $st->execute([$pageId, $userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function requireRole(int $pageId, int $userId, array $allowedRoles): array
    {
        $m = $this->getMembership($pageId, $userId);
        if (!$m || !in_array($m['role'], $allowedRoles, true)) {
            throw new RuntimeException('Insufficient business page permissions.', 403);
        }
        return $m;
    }

    public function updatePage(int $actorId, int $pageId, array $in): array
    {
        $this->requireRole($pageId, $actorId, ['owner', 'admin']);
        $st = $this->pdo->prepare("SELECT * FROM business_pages WHERE id = ? AND status = 'active' LIMIT 1");
        $st->execute([$pageId]);
        $page = $st->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            throw new RuntimeException('Business page not found.', 404);
        }

        $name = array_key_exists('name', $in) ? trim((string)$in['name']) : (string)$page['name'];
        $pageType = array_key_exists('page_type', $in) ? (string)$in['page_type'] : (string)$page['page_type'];
        $category = array_key_exists('category', $in) ? (mb_substr(trim((string)$in['category']), 0, 64) ?: 'general') : (string)$page['category'];
        $tagline = array_key_exists('tagline', $in) ? mb_substr(trim((string)$in['tagline']), 0, 160) : (string)$page['tagline'];
        $about = array_key_exists('about', $in) ? mb_substr(trim((string)$in['about']), 0, 2000) : (string)$page['about'];
        $website = array_key_exists('website_url', $in) ? $this->sanitizeUrl((string)$in['website_url']) : (string)$page['website_url'];
        $email = array_key_exists('contact_email', $in) ? trim((string)$in['contact_email']) : (string)$page['contact_email'];
        $location = array_key_exists('location_text', $in) ? mb_substr(trim((string)$in['location_text']), 0, 120) : (string)$page['location_text'];
        $visibility = array_key_exists('visibility', $in) ? (string)$in['visibility'] : (string)$page['visibility'];

        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Page name must be 1 to 100 characters.', 422);
        }
        if (!in_array($pageType, self::PAGE_TYPES, true) || !in_array($visibility, ['public', 'unlisted'], true)) {
            throw new RuntimeException('Invalid page type or visibility.', 422);
        }
        if ($email !== '' && !Validator::isValidEmail($email)) {
            throw new RuntimeException('Invalid contact email address.', 422);
        }

        $this->pdo->prepare(
            'UPDATE business_pages SET name = ?, page_type = ?, category = ?, tagline = ?, about = ?, website_url = ?, contact_email = ?, location_text = ?, visibility = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$name, $pageType, $category, $tagline, $about, $website, $email, $location, $visibility, $pageId]);

        $this->audit->record($actorId, 'business.updated', 'business_page', $pageId, ['visibility' => $visibility], $this->correlationId, $this->clientIp);
        return $this->getPageBySlug((string)$page['slug'], $actorId);
    }

    public function archivePage(int $actorId, int $pageId): array
    {
        $this->requireRole($pageId, $actorId, ['owner']);
        $st = $this->pdo->prepare("SELECT id FROM business_pages WHERE id = ? AND status = 'active' LIMIT 1");
        $st->execute([$pageId]);
        if (!$st->fetchColumn()) {
            throw new RuntimeException('Business page not found.', 404);
        }
        $this->pdo->prepare("UPDATE business_pages SET status = 'archived', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$pageId]);
        $this->audit->record($actorId, 'business.archived', 'business_page', $pageId, [], $this->correlationId, $this->clientIp);
        return ['archived' => true, 'page_id' => $pageId, 'status' => 'archived'];
    }

    public function restorePage(int $actorId, int $pageId): array
    {
        $this->requireRole($pageId, $actorId, ['owner']);
        $st = $this->pdo->prepare('SELECT * FROM business_pages WHERE id = ? LIMIT 1');
        $st->execute([$pageId]);
        $page = $st->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            throw new RuntimeException('Business page not found.', 404);
        }
        if ($page['status'] !== 'archived') {
            throw new RuntimeException('Business page is not archived.', 422);
        }
        $this->pdo->prepare("UPDATE business_pages SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$pageId]);
        $this->audit->record($actorId, 'business.restored', 'business_page', $pageId, ['slug' => $page['slug']], $this->correlationId, $this->clientIp);
        return $this->getPageBySlug((string)$page['slug'], $actorId);
    }

    public function followPage(int $userId, int $pageId): array
    {
        $st = $this->pdo->prepare("SELECT id FROM business_pages WHERE id = ? AND status = 'active' LIMIT 1");
        $st->execute([$pageId]);
        if (!$st->fetchColumn()) {
            throw new RuntimeException('Business page not found.', 404);
        }
        $this->pdo->prepare(
            'INSERT INTO business_page_followers (page_id, user_id) VALUES (?, ?) ON CONFLICT(page_id, user_id) DO NOTHING'
        )->execute([$pageId, $userId]);
        return ['following' => true];
    }

    public function unfollowPage(int $userId, int $pageId): array
    {
        $this->pdo->prepare('DELETE FROM business_page_followers WHERE page_id = ? AND user_id = ?')->execute([$pageId, $userId]);
        return ['following' => false];
    }

    public function addOrUpdateMember(int $actorId, int $pageId, int $targetUserId, string $role): array
    {
        $actor = $this->requireRole($pageId, $actorId, ['owner', 'admin']);
        if (!in_array($role, self::TEAM_ROLES, true)) {
            throw new RuntimeException('Invalid team role.', 422);
        }
        if ($targetUserId <= 0) {
            throw new RuntimeException('Invalid target user.', 422);
        }
        if ($this->auth->isBlockedBetween($actorId, $targetUserId)) {
            throw new RuntimeException('Cannot add blocked user to page team.', 403);
        }
        if ($actor['role'] !== 'owner' && $role === 'admin') {
            throw new RuntimeException('Only page owner can assign admin role.', 403);
        }
        $existing = $this->getMembership($pageId, $targetUserId);
        if ($existing && $existing['role'] === 'owner') {
            throw new RuntimeException('Cannot modify page owner role.', 403);
        }
        if ($existing && $existing['role'] === 'admin' && $actor['role'] !== 'owner') {
            throw new RuntimeException('Only page owner can modify an admin.', 403);
        }

        $pSt = $this->pdo->prepare("SELECT slug, name FROM business_pages WHERE id = ? AND status = 'active' LIMIT 1");
        $pSt->execute([$pageId]);
        $page = $pSt->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            throw new RuntimeException('Business page not found.', 404);
        }

        $this->pdo->prepare(
            "INSERT INTO business_page_members (page_id, user_id, role, status) VALUES (?, ?, ?, 'active')
             ON CONFLICT(page_id, user_id) DO UPDATE SET role = excluded.role, status = 'active', updated_at = CURRENT_TIMESTAMP"
        )->execute([$pageId, $targetUserId, $role]);

        $action = $existing ? 'business.member_role_changed' : 'business.member_added';
        $this->audit->record($actorId, $action, 'business_page_member', $targetUserId, ['page_id' => $pageId, 'role' => $role], $this->correlationId, $this->clientIp);
        if (!$existing && $targetUserId !== $actorId) {
            $this->notify($targetUserId, 'Page Team Role: ' . $page['name'], 'You were added as ' . $role . ' on ' . $page['name'] . '.', '/b/' . $page['slug']);
        }
        return ['page_id' => $pageId, 'user_id' => $targetUserId, 'role' => $role];
    }

    public function removeMember(int $actorId, int $pageId, int $targetUserId): array
    {
        $target = $this->getMembership($pageId, $targetUserId);
        if (!$target) {
            throw new RuntimeException('Team member not found.', 404);
        }
        if ($target['role'] === 'owner') {
            throw new RuntimeException('Cannot remove page owner.', 403);
        }
        if ($actorId !== $targetUserId) {
            $actor = $this->requireRole($pageId, $actorId, ['owner', 'admin']);
            if ($target['role'] === 'admin' && $actor['role'] !== 'owner') {
                throw new RuntimeException('Only page owner can remove an admin.', 403);
            }
        }
        $this->pdo->prepare("UPDATE business_page_members SET status = 'removed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$target['id']]);
        $this->audit->record($actorId, 'business.member_removed', 'business_page_member', $targetUserId, ['page_id' => $pageId], $this->correlationId, $this->clientIp);
        return ['removed' => true, 'user_id' => $targetUserId];
    }

    public function listMembers(int $pageId, int $viewerId): array
    {
        $this->requireRole($pageId, $viewerId, ['owner', 'admin', 'editor', 'analyst']);
        $st = $this->pdo->prepare(
            "SELECT bpm.*, COALESCE(up.display_name, up.username, 'Member') AS display_name, up.username
             FROM business_page_members bpm
             JOIN users u ON u.id = bpm.user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE bpm.page_id = ? AND bpm.status = 'active'
             ORDER BY CASE bpm.role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 WHEN 'editor' THEN 2 ELSE 3 END, bpm.id ASC"
        );
        $st->execute([$pageId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function uploadPageMedia(int $actorId, int $pageId, string $slot, array $file): array
    {
        $this->requireRole($pageId, $actorId, ['owner', 'admin']);
        if (!in_array($slot, ['logo', 'cover'], true)) {
            throw new RuntimeException('Invalid media slot.', 422);
        }
        $relPath = $this->storePublicImage($file, 'business/' . $pageId);
        $col = $slot === 'logo' ? 'logo_path' : 'cover_path';
        $this->pdo->prepare("UPDATE business_pages SET {$col} = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$relPath, $pageId]);
        $this->audit->record($actorId, 'business.media_uploaded', 'business_page', $pageId, ['slot' => $slot], $this->correlationId, $this->clientIp);
        return ['slot' => $slot, 'path' => $relPath];
    }

    public function createPost(int $actorId, int $pageId, array $in, ?array $imageFile = null): array
    {
        $this->requireRole($pageId, $actorId, ['owner', 'admin', 'editor']);
        $pSt = $this->pdo->prepare("SELECT id FROM business_pages WHERE id = ? AND status = 'active' LIMIT 1");
        $pSt->execute([$pageId]);
        if (!$pSt->fetchColumn()) {
            throw new RuntimeException('Business page not found.', 404);
        }
        if (!$this->limiter->allow("bp_post:{$actorId}", 30, 600)) {
            throw new RuntimeException('Page post rate limit reached.', 429);
        }

        $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 160);
        $body = mb_substr(trim((string)($in['body'] ?? '')), 0, 5000);
        $visibility = in_array((string)($in['visibility'] ?? 'public'), ['public', 'followers'], true)
            ? (string)$in['visibility']
            : 'public';
        if ($body === '') {
            throw new RuntimeException('Post content is required.', 422);
        }

        $imagePath = '';
        if ($imageFile && ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $imagePath = $this->storePublicImage($imageFile, 'business/posts');
        }

        $this->pdo->prepare(
            "INSERT INTO business_page_posts (page_id, author_user_id, title, body, image_path, visibility, status) VALUES (?, ?, ?, ?, ?, ?, 'active')"
        )->execute([$pageId, $actorId, $title, $body, $imagePath, $visibility]);
        $postId = (int)$this->pdo->lastInsertId();
        $this->audit->record($actorId, 'business.post_created', 'business_page_post', $postId, ['page_id' => $pageId, 'visibility' => $visibility], $this->correlationId, $this->clientIp);
        return ['post_id' => $postId, 'image_path' => $imagePath];
    }

    public function editPost(int $actorId, int $postId, array $in): array
    {
        $st = $this->pdo->prepare("SELECT * FROM business_page_posts WHERE id = ? AND status = 'active' AND deleted_at IS NULL LIMIT 1");
        $st->execute([$postId]);
        $post = $st->fetch(PDO::FETCH_ASSOC);
        if (!$post) {
            throw new RuntimeException('Page post not found.', 404);
        }
        $pid = (int)$post['page_id'];
        if ((int)$post['author_user_id'] === $actorId) {
            $this->requireRole($pid, $actorId, ['owner', 'admin', 'editor']);
        } else {
            $this->requireRole($pid, $actorId, ['owner', 'admin']);
        }

        $title = array_key_exists('title', $in) ? mb_substr(trim((string)$in['title']), 0, 160) : (string)$post['title'];
        $body = array_key_exists('body', $in) ? mb_substr(trim((string)$in['body']), 0, 5000) : (string)$post['body'];
        $visibility = array_key_exists('visibility', $in) && in_array((string)$in['visibility'], ['public', 'followers'], true)
            ? (string)$in['visibility']
            : (string)$post['visibility'];
        if ($body === '') {
            throw new RuntimeException('Post content is required.', 422);
        }

        $this->pdo->prepare('UPDATE business_page_posts SET title = ?, body = ?, visibility = ?, edited_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$title, $body, $visibility, $postId]);
        $this->audit->record($actorId, 'business.post_edited', 'business_page_post', $postId, ['page_id' => $pid], $this->correlationId, $this->clientIp);
        return ['edited' => true, 'post_id' => $postId];
    }

    public function listPosts(int $pageId, ?int $viewerId = null): array
    {
        $canSeeFollowers = false;
        if ($viewerId) {
            if ($this->getMembership($pageId, $viewerId)) {
                $canSeeFollowers = true;
            } else {
                $fSt = $this->pdo->prepare('SELECT 1 FROM business_page_followers WHERE page_id = ? AND user_id = ? LIMIT 1');
                $fSt->execute([$pageId, $viewerId]);
                $canSeeFollowers = (bool)$fSt->fetchColumn();
            }
        }
        $visSql = $canSeeFollowers ? '' : " AND bpp.visibility = 'public'";
        $st = $this->pdo->prepare(
            "SELECT bpp.*, COALESCE(up.display_name, up.username, 'Team') AS author_name
             FROM business_page_posts bpp
             JOIN business_pages bp ON bp.id = bpp.page_id
             LEFT JOIN user_profiles up ON up.user_id = bpp.author_user_id
             WHERE bpp.page_id = ? AND bpp.status = 'active' AND bpp.deleted_at IS NULL AND bp.status = 'active'{$visSql}
             ORDER BY bpp.is_pinned DESC, bpp.id DESC LIMIT 30"
        );
        $st->execute([$pageId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDashboard(int $actorId, int $pageId): array
    {
        $m = $this->requireRole($pageId, $actorId, ['owner', 'admin', 'editor', 'analyst']);
        $st = $this->pdo->prepare("SELECT * FROM business_pages WHERE id = ? AND status = 'active' LIMIT 1");
        $st->execute([$pageId]);
        $page = $st->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            throw new RuntimeException('Business page not found.', 404);
        }
        $followers = (int)$this->pdo->query("SELECT COUNT(*) FROM business_page_followers WHERE page_id = {$pageId}")->fetchColumn();
        $posts = (int)$this->pdo->query("SELECT COUNT(*) FROM business_page_posts WHERE page_id = {$pageId} AND status = 'active' AND deleted_at IS NULL")->fetchColumn();
        $pinned = (int)$this->pdo->query("SELECT COUNT(*) FROM business_page_posts WHERE page_id = {$pageId} AND status = 'active' AND deleted_at IS NULL AND is_pinned = 1")->fetchColumn();
        $team = (int)$this->pdo->query("SELECT COUNT(*) FROM business_page_members WHERE page_id = {$pageId} AND status = 'active'")->fetchColumn();

        return [
            'page' => $page,
            'viewer_role' => $m['role'],
            'metrics' => [
                'followers' => $followers,
                'posts' => $posts,
                'pinned_posts' => $pinned,
                'team_members' => $team,
                'verification_status' => $page['verification_status'],
            ],
            'recent_posts' => $this->listPosts($pageId, $actorId),
        ];
    }

    public function moderatePost(int $actorId, int $postId, string $action): array
    {
        $st = $this->pdo->prepare("SELECT * FROM business_page_posts WHERE id = ? AND status = 'active' AND deleted_at IS NULL LIMIT 1");
        $st->execute([$postId]);
        $post = $st->fetch(PDO::FETCH_ASSOC);
        if (!$post) {
            throw new RuntimeException('Page post not found.', 404);
        }
        $pid = (int)$post['page_id'];
        if ($action === 'remove') {
            if ((int)$post['author_user_id'] === $actorId) {
                $this->requireRole($pid, $actorId, ['owner', 'admin', 'editor']);
            } else {
                $this->requireRole($pid, $actorId, ['owner', 'admin']);
            }
            $this->pdo->prepare("UPDATE business_page_posts SET status = 'removed', deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$postId]);
            $this->audit->record($actorId, 'business.post_removed', 'business_page_post', $postId, ['page_id' => $pid], $this->correlationId, $this->clientIp);
            return ['removed' => true];
        }
        $this->requireRole($pid, $actorId, ['owner', 'admin']);
        if ($action === 'pin') {
            $this->pdo->prepare('UPDATE business_page_posts SET is_pinned = 1 WHERE id = ?')->execute([$postId]);
            return ['pinned' => true];
        }
        if ($action === 'unpin') {
            $this->pdo->prepare('UPDATE business_page_posts SET is_pinned = 0 WHERE id = ?')->execute([$postId]);
            return ['pinned' => false];
        }
        throw new RuntimeException('Invalid post action.', 422);
    }

    public function submitVerification(int $actorId, int $pageId, array $in, ?array $docFile = null): array
    {
        $this->requireRole($pageId, $actorId, ['owner', 'admin']);
        if (!$this->limiter->allow("bp_verif:{$actorId}", 5, 3600)) {
            throw new RuntimeException('Verification request rate limit reached.', 429);
        }
        $pSt = $this->pdo->prepare("SELECT * FROM business_pages WHERE id = ? AND status = 'active' LIMIT 1");
        $pSt->execute([$pageId]);
        if (!$pSt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('Business page not found.', 404);
        }
        $chk = $this->pdo->prepare("SELECT id FROM business_page_verifications WHERE page_id = ? AND status = 'pending' LIMIT 1");
        $chk->execute([$pageId]);
        if ($chk->fetchColumn()) {
            throw new RuntimeException('A verification request is already pending.', 422);
        }

        $reg = mb_substr(trim((string)($in['registration_number'] ?? '')), 0, 120);
        $domain = mb_substr(trim((string)($in['official_domain'] ?? '')), 0, 120);
        $notes = mb_substr(trim((string)($in['notes'] ?? '')), 0, 1000);
        if ($reg === '' && $domain === '') {
            throw new RuntimeException('Provide a registration number or official domain.', 422);
        }

        $docPath = '';
        $docMime = '';
        $docSize = 0;
        if ($docFile && ($docFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            [$docPath, $docMime, $docSize] = $this->storePrivateVerificationDoc($docFile);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT INTO business_page_verifications (page_id, submitted_by, registration_number, official_domain, notes, doc_path, doc_mime, doc_size, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
            )->execute([$pageId, $actorId, $reg, $domain, $notes, $docPath, $docMime, $docSize]);
            $vid = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare("UPDATE business_pages SET verification_status = 'pending', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$pageId]);
            $this->pdo->commit();

            $this->audit->record($actorId, 'business.verification_submitted', 'business_page_verification', $vid, ['page_id' => $pageId, 'has_doc' => $docPath !== ''], $this->correlationId, $this->clientIp);
            return ['verification_id' => $vid, 'status' => 'pending'];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function readVerificationDocument(int $adminUserId, int $verifId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM business_page_verifications WHERE id = ? LIMIT 1');
        $st->execute([$verifId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['doc_path'])) {
            throw new RuntimeException('Verification document not found.', 404);
        }
        $fullPath = dirname(__DIR__, 2) . '/storage/private/' . ltrim((string)$row['doc_path'], '/\\');
        if (!is_file($fullPath)) {
            throw new RuntimeException('Verification document missing from private storage.', 404);
        }
        $encrypted = file_get_contents($fullPath);
        if ($encrypted === false) {
            throw new RuntimeException('Unable to read private verification document.', 500);
        }
        $bytes = Security::decrypt($encrypted);
        $this->audit->record($adminUserId, 'business.verification_doc_accessed', 'business_page_verification', $verifId, ['page_id' => (int)$row['page_id']], $this->correlationId, $this->clientIp);
        return ['mime_type' => (string)$row['doc_mime'], 'bytes' => $bytes];
    }

    public function reviewVerification(int $adminUserId, int $verifId, string $decision, string $notes = ''): array
    {
        if (!in_array($decision, ['approved', 'rejected', 'additional_information_required'], true)) {
            throw new RuntimeException('Invalid verification decision.', 422);
        }
        $st = $this->pdo->prepare('SELECT * FROM business_page_verifications WHERE id = ? LIMIT 1');
        $st->execute([$verifId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Verification request not found.', 404);
        }

        $pageStatus = match ($decision) {
            'approved' => 'verified',
            'rejected' => 'rejected',
            default => 'additional_info_required',
        };
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'UPDATE business_page_verifications SET status = ?, reviewed_by = ?, review_notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
            )->execute([$decision, $adminUserId, mb_substr(trim($notes), 0, 500), $verifId]);
            $this->pdo->prepare('UPDATE business_pages SET verification_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$pageStatus, (int)$row['page_id']]);
            $this->pdo->commit();

            $this->audit->record($adminUserId, 'business.verification_reviewed', 'business_page_verification', $verifId, ['page_id' => (int)$row['page_id'], 'decision' => $decision], $this->correlationId, $this->clientIp);
            $this->notify((int)$row['submitted_by'], 'Page Verification: ' . ucfirst(str_replace('_', ' ', $decision)), 'Your business page verification status is now ' . $pageStatus . '.', '/pages');
            return ['status' => $decision, 'verification_status' => $pageStatus];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function storePublicImage(array $file, string $subDir): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            throw new RuntimeException('Image upload failed.', 422);
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('Image size must be under 5 MB.', 422);
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file((string)$file['tmp_name']);
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime])) {
            throw new RuntimeException('Unsupported image MIME type.', 422);
        }
        $dir = dirname(__DIR__, 2) . '/public/uploads/' . $subDir;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . $extMap[$mime];
        $dest = $dir . '/' . $name;
        if (!@move_uploaded_file((string)$file['tmp_name'], $dest) && !@copy((string)$file['tmp_name'], $dest)) {
            throw new RuntimeException('Unable to store uploaded image.', 500);
        }
        return '/uploads/' . $subDir . '/' . $name;
    }

    private function storePrivateVerificationDoc(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            throw new RuntimeException('Verification document upload failed.', 422);
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            throw new RuntimeException('Verification document must be under 10 MB.', 422);
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file((string)$file['tmp_name']);
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw new RuntimeException('Unsupported verification document MIME type.', 422);
        }
        $raw = file_get_contents((string)$file['tmp_name']);
        if ($raw === false) {
            throw new RuntimeException('Unable to read uploaded document.', 500);
        }
        $dir = dirname(__DIR__, 2) . '/storage/private/business_verifications';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $rel = 'business_verifications/' . bin2hex(random_bytes(16)) . '.enc';
        file_put_contents(dirname(__DIR__, 2) . '/storage/private/' . $rel, Security::encrypt($raw), LOCK_EX);
        return [$rel, $mime, $size];
    }

    private function sanitizeUrl(string $raw): string
    {
        $url = trim($raw);
        if ($url === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('Invalid website URL.', 422);
        }
        return mb_substr($url, 0, 300);
    }

    private function notify(int $userId, string $title, string $message, string $actionUrl): void
    {
        $this->pdo->prepare(
            "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'social', ?, ?, ?)"
        )->execute([$userId, mb_substr($title, 0, 140), mb_substr($message, 0, 500), $actionUrl]);
    }
}
