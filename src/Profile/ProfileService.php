<?php
declare(strict_types=1);

namespace App\Profile;

use App\Support\RateLimiter;
use App\Support\Security;
use App\Support\Validator;
use PDO;

/**
 * Manages personal profiles, username history, image uploads, and public profile visibility.
 */
final class ProfileService
{
    private const RESERVED_USERNAMES = [
        'admin', 'administrator', 'root', 'system', 'support', 'help', 'api', 'auth',
        'login', 'logout', 'signup', 'register', 'settings', 'profile', 'profiles',
        'verification', 'onboarding', 'forgot-password', 'reset-password', 'verify-email',
        'verify-phone', 'account', 'security', 'privacy', 'notifications', 'messages',
        'ai-chat', 'search', 'explore', 'about', 'terms', 'sitemap.xml', 'robots.txt',
    ];

    public function __construct(private PDO $pdo, private RateLimiter $limiter)
    {
    }

    public function getMyProfile(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.id AS user_id, u.public_id, u.status, u.email_verified_at, u.phone_verified_at, u.preferred_language,
                    p.display_name, p.username, p.bio, p.profile_photo_id, p.cover_photo_id,
                    p.country_code, p.city, p.website, p.date_of_birth, p.gender,
                    p.languages_json, p.interests_json, p.social_links_json,
                    p.profile_visibility, p.identity_verified_badge,
                    mp.storage_key AS profile_photo_url, mc.storage_key AS cover_photo_url
             FROM users u
             JOIN user_profiles p ON p.user_id = u.id
             LEFT JOIN media_files mp ON mp.id = p.profile_photo_id
             LEFT JOIN media_files mc ON mc.id = p.cover_photo_id
             WHERE u.id = ? LIMIT 1"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $cStmt = $this->pdo->prepare("SELECT contact_type, contact_value, verification_status FROM user_contacts WHERE user_id = ?");
        $cStmt->execute([$userId]);
        $contacts = $cStmt->fetchAll();

        $row['contacts'] = $contacts;
        $row['languages'] = json_decode((string)$row['languages_json'], true) ?: ['en'];
        $row['interests'] = json_decode((string)$row['interests_json'], true) ?: [];
        $row['social_links'] = json_decode((string)$row['social_links_json'], true) ?: [];
        $row['completeness'] = $this->computeCompleteness($row);
        $row['followers_count'] = $this->countFollowers($userId);
        $row['following_count'] = $this->countFollowing($userId);
        return $row;
    }

    public function updateMyProfile(int $userId, array $in): array
    {
        $current = $this->getMyProfile($userId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Profile not found.'];
        }

        $displayName = array_key_exists('display_name', $in) ? trim((string)$in['display_name']) : (string)$current['display_name'];
        if ($msg = Validator::validateFullName($displayName)) {
            return ['ok' => false, 'status' => 422, 'error' => $msg];
        }

        $username = $current['username'];
        if (array_key_exists('username', $in)) {
            $candidate = strtolower(trim((string)$in['username']));
            if ($candidate !== '' && $candidate !== $current['username']) {
                $uCheck = $this->validateAndReserveUsername($userId, $candidate);
                if (!$uCheck['ok']) {
                    return $uCheck;
                }
                $username = $candidate;
            }
        }

        $bio = array_key_exists('bio', $in) ? mb_substr(trim((string)$in['bio']), 0, 500) : $current['bio'];
        $country = array_key_exists('country_code', $in) ? strtoupper(trim((string)$in['country_code'])) : (string)($current['country_code'] ?? '');
        if ($country !== '' && preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            return ['ok' => false, 'status' => 422, 'error' => 'Country code must be a 2-letter ISO code (e.g. BD, US).'];
        }
        $city = array_key_exists('city', $in) ? mb_substr(trim((string)$in['city']), 0, 120) : $current['city'];

        $website = array_key_exists('website', $in) ? trim((string)$in['website']) : (string)($current['website'] ?? '');
        if ($website !== '') {
            if (!filter_var($website, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $website)) {
                return ['ok' => false, 'status' => 422, 'error' => 'Website must be a valid http:// or https:// URL.'];
            }
        }

        $gender = array_key_exists('gender', $in) ? mb_substr(trim((string)$in['gender']), 0, 32) : $current['gender'];
        $visibility = array_key_exists('profile_visibility', $in) ? trim((string)$in['profile_visibility']) : (string)$current['profile_visibility'];
        if (!in_array($visibility, ['public', 'private'], true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Profile visibility must be public or private.'];
        }

        $languages = $current['languages'];
        if (array_key_exists('languages', $in)) {
            $rawLangs = is_array($in['languages']) ? $in['languages'] : explode(',', (string)$in['languages']);
            $languages = array_values(array_unique(array_filter(array_map(
                static fn($v): string => strtolower(trim((string)$v)),
                $rawLangs
            ), static fn(string $v): bool => preg_match('/^[a-z]{2,5}$/', $v) === 1)));
            if ($languages === []) {
                $languages = ['en'];
            }
        }

        $interests = $current['interests'];
        if (array_key_exists('interests', $in)) {
            $rawInt = is_array($in['interests']) ? $in['interests'] : explode(',', (string)$in['interests']);
            $interests = array_slice(array_values(array_unique(array_filter(array_map(
                static fn($v): string => mb_substr(trim((string)$v), 0, 40),
                $rawInt
            )))), 0, 15);
        }

        $socialLinks = $current['social_links'];
        if (array_key_exists('social_links', $in) && is_array($in['social_links'])) {
            $cleanLinks = [];
            foreach (['linkedin', 'github', 'x', 'facebook', 'youtube'] as $net) {
                $url = trim((string)($in['social_links'][$net] ?? ''));
                if ($url !== '') {
                    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
                        return ['ok' => false, 'status' => 422, 'error' => "Invalid URL for {$net}."];
                    }
                    $cleanLinks[$net] = $url;
                }
            }
            $socialLinks = $cleanLinks;
        }

        $this->pdo->beginTransaction();
        try {
            if ($username !== null && $username !== $current['username']) {
                $this->pdo->prepare("UPDATE user_usernames SET is_current = 0, released_at = CURRENT_TIMESTAMP WHERE user_id = ? AND is_current = 1")
                    ->execute([$userId]);
                $this->pdo->prepare("INSERT INTO user_usernames (user_id, username, is_current) VALUES (?, ?, 1)")
                    ->execute([$userId, $username]);
            }

            $this->pdo->prepare(
                "UPDATE user_profiles
                 SET display_name = ?, username = ?, bio = ?, country_code = ?, city = ?, website = ?, gender = ?,
                     languages_json = ?, interests_json = ?, social_links_json = ?, profile_visibility = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE user_id = ?"
            )->execute([
                $displayName,
                $username,
                $bio !== '' ? $bio : null,
                $country !== '' ? $country : null,
                $city !== '' ? $city : null,
                $website !== '' ? $website : null,
                $gender !== '' ? $gender : null,
                json_encode($languages),
                json_encode($interests),
                json_encode($socialLinks, JSON_UNESCAPED_SLASHES),
                $visibility,
                $userId,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'profile' => $this->getMyProfile($userId)];
    }

    public function uploadProfileImage(int $userId, array $file, string $purpose = 'profile_photo'): array
    {
        if (!in_array($purpose, ['profile_photo', 'cover_photo'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid image purpose.'];
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['ok' => false, 'status' => 422, 'error' => 'Please select a valid image file to upload.'];
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            return ['ok' => false, 'status' => 422, 'error' => 'Image size must be 5 MB or less.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $imgInfo = @getimagesize($file['tmp_name']);
        if (!$imgInfo || !in_array($imgInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Only valid JPEG, PNG, or WebP images are allowed.'];
        }
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid image MIME type.'];
        }
        $w = (int)$imgInfo[0];
        $h = (int)$imgInfo[1];
        if ($w < 50 || $h < 50 || $w > 8000 || $h > 8000) {
            return ['ok' => false, 'status' => 422, 'error' => 'Image dimensions must be between 50x50 and 8000x8000 pixels.'];
        }

        $ext = match ($imgInfo[2]) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => 'bin',
        };
        $filename = Security::uuidV4() . '.' . $ext;
        $relPath = '/uploads/profiles/' . $filename;
        $absDir = dirname(__DIR__, 2) . '/public/uploads/profiles';
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }
        $absDest = $absDir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $absDest)) {
            return ['ok' => false, 'status' => 500, 'error' => 'Failed to save uploaded image.'];
        }

        $hash = hash_file('sha256', $absDest) ?: '';
        $this->pdo->prepare(
            "INSERT INTO media_files (user_id, visibility, purpose, storage_key, mime_type, file_size, width, height, sha256_hash, is_encrypted)
             VALUES (?, 'public', ?, ?, ?, ?, ?, ?, ?, 0)"
        )->execute([$userId, $purpose, $relPath, $mime, $size, $w, $h, $hash]);
        $mediaId = (int)$this->pdo->lastInsertId();

        $col = $purpose === 'profile_photo' ? 'profile_photo_id' : 'cover_photo_id';
        $this->pdo->prepare("UPDATE user_profiles SET {$col} = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?")
            ->execute([$mediaId, $userId]);

        return ['ok' => true, 'status' => 200, 'url' => $relPath, 'media_id' => $mediaId];
    }

    public function removeProfileImage(int $userId, string $purpose): array
    {
        if (!in_array($purpose, ['profile_photo', 'cover_photo'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid image purpose.'];
        }
        $col = $purpose === 'profile_photo' ? 'profile_photo_id' : 'cover_photo_id';
        $this->pdo->prepare("UPDATE user_profiles SET {$col} = NULL, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?")
            ->execute([$userId]);
        return ['ok' => true, 'status' => 200];
    }

    public function getPublicProfile(string $username, ?int $viewerUserId): array
    {
        $clean = strtolower(trim($username));
        $stmt = $this->pdo->prepare(
            "SELECT u.id AS user_id, u.status, p.display_name, p.username, p.bio, p.country_code, p.city,
                    p.website, p.languages_json, p.interests_json, p.social_links_json, p.profile_visibility,
                    p.identity_verified_badge, mp.storage_key AS profile_photo_url, mc.storage_key AS cover_photo_url,
                    pr.who_can_follow, pr.who_can_message, pr.who_can_see_followers, pr.who_can_see_following
             FROM user_profiles p
             JOIN users u ON u.id = p.user_id
             LEFT JOIN media_files mp ON mp.id = p.profile_photo_id
             LEFT JOIN media_files mc ON mc.id = p.cover_photo_id
             LEFT JOIN user_privacy_settings pr ON pr.user_id = u.id
             WHERE p.username = ? LIMIT 1"
        );
        $stmt->execute([$clean]);
        $row = $stmt->fetch();
        if (!$row || in_array($row['status'], ['suspended', 'deactivated', 'deleted', 'deletion_pending'], true)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Profile not found.'];
        }

        $targetId = (int)$row['user_id'];
        $isSelf = $viewerUserId !== null && $viewerUserId === $targetId;

        if ($viewerUserId !== null && !$isSelf) {
            $blk = $this->pdo->prepare(
                "SELECT id FROM blocked_users
                 WHERE (blocker_user_id = ? AND blocked_user_id = ?) OR (blocker_user_id = ? AND blocked_user_id = ?) LIMIT 1"
            );
            $blk->execute([$targetId, $viewerUserId, $viewerUserId, $targetId]);
            if ($blk->fetch()) {
                return ['ok' => false, 'status' => 403, 'error' => 'This profile is not accessible.'];
            }
        }

        $isFollower = false;
        $followStatus = 'none';
        if ($viewerUserId !== null && !$isSelf) {
            $fs = $this->pdo->prepare("SELECT status FROM user_follows WHERE follower_user_id = ? AND target_user_id = ? LIMIT 1");
            $fs->execute([$viewerUserId, $targetId]);
            $fRow = $fs->fetch();
            if ($fRow) {
                $followStatus = $fRow['status'];
                $isFollower = $fRow['status'] === 'approved';
            }
        }

        $isPrivateRestricted = ($row['profile_visibility'] === 'private') && !$isSelf && !$isFollower;

        $verifiedApproved = false;
        if ((int)$row['identity_verified_badge'] === 1) {
            $vc = $this->pdo->prepare("SELECT id FROM identity_verification_cases WHERE user_id = ? AND status = 'approved' LIMIT 1");
            $vc->execute([$targetId]);
            $verifiedApproved = (bool)$vc->fetch();
        }

        $publicData = [
            'username' => $row['username'],
            'display_name' => $row['display_name'],
            'profile_visibility' => $row['profile_visibility'],
            'identity_verified' => $verifiedApproved,
            'profile_photo_url' => $row['profile_photo_url'],
            'cover_photo_url' => $row['cover_photo_url'],
            'is_self' => $isSelf,
            'follow_status' => $followStatus,
            'can_follow' => ($row['who_can_follow'] ?? 'everyone') !== 'nobody' && !$isSelf,
            'can_message' => $this->canMessage($row['who_can_message'] ?? 'everyone', $isSelf, $isFollower),
            'followers_count' => $this->canSeeCount($row['who_can_see_followers'] ?? 'everyone', $isSelf, $isFollower) ? $this->countFollowers($targetId) : null,
            'following_count' => $this->canSeeCount($row['who_can_see_following'] ?? 'everyone', $isSelf, $isFollower) ? $this->countFollowing($targetId) : null,
        ];

        if (!$isPrivateRestricted) {
            $publicData['bio'] = $row['bio'];
            $publicData['city'] = $row['city'];
            $publicData['country_code'] = $row['country_code'];
            $publicData['website'] = $row['website'];
            $publicData['languages'] = json_decode((string)$row['languages_json'], true) ?: ['en'];
            $publicData['interests'] = json_decode((string)$row['interests_json'], true) ?: [];
            $publicData['social_links'] = json_decode((string)$row['social_links_json'], true) ?: [];
        } else {
            $publicData['private_notice'] = 'This profile is private. Follow to view full details.';
        }

        return ['ok' => true, 'status' => 200, 'profile' => $publicData];
    }

    public function toggleFollow(int $viewerUserId, string $targetUsername): array
    {
        $clean = strtolower(trim($targetUsername));
        $stmt = $this->pdo->prepare(
            "SELECT p.user_id, p.profile_visibility, pr.who_can_follow
             FROM user_profiles p
             LEFT JOIN user_privacy_settings pr ON pr.user_id = p.user_id
             WHERE p.username = ? LIMIT 1"
        );
        $stmt->execute([$clean]);
        $target = $stmt->fetch();
        if (!$target) {
            return ['ok' => false, 'status' => 404, 'error' => 'User not found.'];
        }
        $targetId = (int)$target['user_id'];
        if ($targetId === $viewerUserId) {
            return ['ok' => false, 'status' => 400, 'error' => 'You cannot follow yourself.'];
        }

        $blk = $this->pdo->prepare("SELECT id FROM blocked_users WHERE (blocker_user_id = ? AND blocked_user_id = ?) OR (blocker_user_id = ? AND blocked_user_id = ?) LIMIT 1");
        $blk->execute([$targetId, $viewerUserId, $viewerUserId, $targetId]);
        if ($blk->fetch()) {
            return ['ok' => false, 'status' => 403, 'error' => 'Action not permitted.'];
        }
        if (($target['who_can_follow'] ?? 'everyone') === 'nobody') {
            return ['ok' => false, 'status' => 403, 'error' => 'This user does not accept followers.'];
        }

        $ex = $this->pdo->prepare("SELECT id, status FROM user_follows WHERE follower_user_id = ? AND target_user_id = ?");
        $ex->execute([$viewerUserId, $targetId]);
        $row = $ex->fetch();
        if ($row) {
            $this->pdo->prepare("DELETE FROM user_follows WHERE id = ?")->execute([(int)$row['id']]);
            return ['ok' => true, 'status' => 200, 'follow_status' => 'none'];
        }

        $newStatus = ($target['profile_visibility'] === 'private' || ($target['who_can_follow'] ?? '') === 'approved_users') ? 'pending' : 'approved';
        $this->pdo->prepare("INSERT INTO user_follows (follower_user_id, target_user_id, status) VALUES (?, ?, ?)")
            ->execute([$viewerUserId, $targetId, $newStatus]);
        return ['ok' => true, 'status' => 200, 'follow_status' => $newStatus];
    }

    private function validateAndReserveUsername(int $userId, string $candidate): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9_.]{1,28}[a-z0-9]$/', $candidate) !== 1 || str_contains($candidate, '..')) {
            return ['ok' => false, 'status' => 422, 'error' => 'Username must be 3–30 characters using English letters, numbers, underscores, or single periods.'];
        }
        if (in_array($candidate, self::RESERVED_USERNAMES, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'This username is reserved by the system.'];
        }
        if (!$this->limiter->allow("uname_chg:{$userId}", 3, 86400)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Username change limit reached. Please try again tomorrow.'];
        }

        $dup = $this->pdo->prepare("SELECT user_id FROM user_profiles WHERE username = ? AND user_id != ? LIMIT 1");
        $dup->execute([$candidate, $userId]);
        if ($dup->fetch()) {
            return ['ok' => false, 'status' => 409, 'error' => 'This username is already taken.'];
        }

        $hist = $this->pdo->prepare("SELECT user_id FROM user_usernames WHERE username = ? AND user_id != ? LIMIT 1");
        $hist->execute([$candidate, $userId]);
        if ($hist->fetch()) {
            return ['ok' => false, 'status' => 409, 'error' => 'This username is currently unavailable.'];
        }

        return ['ok' => true];
    }

    private function computeCompleteness(array $row): int
    {
        $fields = [
            !empty($row['display_name']),
            !empty($row['username']),
            !empty($row['bio']),
            !empty($row['profile_photo_url']),
            !empty($row['country_code']),
            !empty($row['city']),
        ];
        $done = count(array_filter($fields));
        return (int)round(($done / count($fields)) * 100);
    }

    private function countFollowers(int $userId): int
    {
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM user_follows WHERE target_user_id = ? AND status = 'approved'");
        $st->execute([$userId]);
        return (int)$st->fetchColumn();
    }

    private function countFollowing(int $userId): int
    {
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM user_follows WHERE follower_user_id = ? AND status = 'approved'");
        $st->execute([$userId]);
        return (int)$st->fetchColumn();
    }

    private function canMessage(string $rule, bool $isSelf, bool $isFollower): bool
    {
        if ($isSelf) { return false; }
        return match ($rule) {
            'everyone' => true,
            'followers', 'approved_users' => $isFollower,
            default => false,
        };
    }

    private function canSeeCount(string $rule, bool $isSelf, bool $isFollower): bool
    {
        if ($isSelf) { return true; }
        return match ($rule) {
            'everyone' => true,
            'followers' => $isFollower,
            default => false,
        };
    }
}
