<?php
declare(strict_types=1);

namespace App\Account;

use App\Auth\SessionManager;
use App\Support\RateLimiter;
use App\Support\Security;
use PDO;

/**
 * Manages GDPR-style Data Exports, Account Deactivation, and Account Deletion with Grace Period.
 */
final class DataRightsService
{
    public function __construct(
        private PDO $pdo,
        private SessionManager $sessions,
        private RateLimiter $limiter
    ) {
    }

    public function getOverview(int $userId): array
    {
        $ex = $this->pdo->prepare("SELECT id, status, expires_at, created_at, completed_at FROM data_export_requests WHERE user_id = ? ORDER BY id DESC LIMIT 5");
        $ex->execute([$userId]);
        $del = $this->pdo->prepare("SELECT id, status, grace_until, confirmed_at, completed_at FROM account_deletion_requests WHERE user_id = ? ORDER BY id DESC LIMIT 1");
        $del->execute([$userId]);
        return [
            'exports' => $ex->fetchAll(),
            'deletion' => $del->fetch() ?: null,
        ];
    }

    public function requestDataExport(int $userId): array
    {
        if (!$this->limiter->allow("data_export:{$userId}", 3, 3600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Export rate limit reached. Please try again later.'];
        }

        $uSt = $this->pdo->prepare("SELECT public_id, status, account_type, email_verified_at, phone_verified_at, preferred_language, created_at FROM users WHERE id = ? LIMIT 1");
        $uSt->execute([$userId]);
        $user = $uSt->fetch() ?: [];

        $pSt = $this->pdo->prepare("SELECT display_name, username, bio, country_code, city, website, gender, languages_json, interests_json, social_links_json, profile_visibility FROM user_profiles WHERE user_id = ? LIMIT 1");
        $pSt->execute([$userId]);
        $profile = $pSt->fetch() ?: [];

        $cSt = $this->pdo->prepare("SELECT contact_type, contact_value, verification_status, verified_at FROM user_contacts WHERE user_id = ?");
        $cSt->execute([$userId]);
        $contacts = $cSt->fetchAll();

        $prSt = $this->pdo->prepare("SELECT * FROM user_privacy_settings WHERE user_id = ? LIMIT 1");
        $prSt->execute([$userId]);
        $privacy = $prSt->fetch() ?: [];

        $evSt = $this->pdo->prepare("SELECT event_type, severity, user_agent, created_at FROM security_events WHERE user_id = ? ORDER BY id DESC LIMIT 50");
        $evSt->execute([$userId]);
        $securitySummary = $evSt->fetchAll();

        // Strictly exclude password hashes, 2FA secrets, recovery codes, and raw identity documents
        $payload = [
            'exported_at' => gmdate('c'),
            'account' => $user,
            'profile' => $profile,
            'contacts' => $contacts,
            'privacy_settings' => $privacy,
            'security_activity_summary' => $securitySummary,
        ];

        $dir = dirname(__DIR__, 2) . '/storage/exports';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = Security::uuidV4() . '.json';
        $relPath = 'exports/' . $filename;
        file_put_contents($dir . '/' . $filename, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $rawToken = Security::randomToken(24);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 86400);
        $this->pdo->prepare(
            "INSERT INTO data_export_requests (user_id, status, download_token_hash, file_path, expires_at, completed_at)
             VALUES (?, 'ready', ?, ?, ?, CURRENT_TIMESTAMP)"
        )->execute([$userId, Security::sha256($rawToken), $relPath, $expiresAt]);

        return [
            'ok' => true,
            'status' => 202,
            'download_token' => $rawToken,
            'download_url' => '/settings/data-privacy/download?token=' . $rawToken,
            'expires_at' => $expiresAt,
        ];
    }

    public function resolveExportDownload(int $userId, string $rawToken): ?string
    {
        if ($rawToken === '') {
            return null;
        }
        $st = $this->pdo->prepare(
            "SELECT file_path, expires_at FROM data_export_requests WHERE user_id = ? AND download_token_hash = ? AND status = 'ready' LIMIT 1"
        );
        $st->execute([$userId, Security::sha256($rawToken)]);
        $row = $st->fetch();
        if (!$row || strtotime($row['expires_at'] . ' UTC') < time()) {
            return null;
        }
        $abs = dirname(__DIR__, 2) . '/storage/' . $row['file_path'];
        return file_exists($abs) ? $abs : null;
    }

    public function deactivateAccount(int $userId, string $currentPassword, array $ctx = []): array
    {
        if (!$this->verifyPassword($userId, $currentPassword)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Re-authentication failed. Current password is incorrect.'];
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE users SET status = 'deactivated', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$userId]);
            $this->sessions->revokeAllUserSessions($userId);
            $this->sessions->logSecurityEvent($userId, 'account_deactivated', 'info', Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1')), (string)($ctx['user_agent'] ?? ''));
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['ok' => true, 'status' => 200, 'account_status' => 'deactivated'];
    }

    public function requestDeletion(int $userId, string $currentPassword, bool $confirmed, string $reason = '', int $graceDays = 14, array $ctx = []): array
    {
        if (!$confirmed) {
            return ['ok' => false, 'status' => 422, 'error' => 'Explicit confirmation is required before deleting your account.'];
        }
        if (!$this->verifyPassword($userId, $currentPassword)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Re-authentication failed. Current password is incorrect.'];
        }

        $graceUntil = gmdate('Y-m-d H:i:s', time() + max(1, $graceDays) * 86400);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE users SET status = 'deletion_pending', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$userId]);
            $this->pdo->prepare(
                "INSERT INTO account_deletion_requests (user_id, status, reason, grace_until) VALUES (?, 'deletion_pending', ?, ?)"
            )->execute([$userId, mb_substr(trim($reason), 0, 500), $graceUntil]);
            $this->sessions->revokeAllUserSessions($userId);
            $this->sessions->logSecurityEvent($userId, 'account_deletion_requested', 'warning', Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1')), (string)($ctx['user_agent'] ?? ''));
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['ok' => true, 'status' => 202, 'account_status' => 'deletion_pending', 'grace_until' => $graceUntil];
    }

    public function cancelDeletion(int $userId): array
    {
        $st = $this->pdo->prepare(
            "SELECT id, grace_until FROM account_deletion_requests WHERE user_id = ? AND status = 'deletion_pending' ORDER BY id DESC LIMIT 1"
        );
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row || strtotime($row['grace_until'] . ' UTC') < time()) {
            return ['ok' => false, 'status' => 400, 'error' => 'No active deletion request within grace period.'];
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE account_deletion_requests SET status = 'cancelled' WHERE id = ?")->execute([(int)$row['id']]);
            $this->pdo->prepare("UPDATE users SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$userId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['ok' => true, 'status' => 200, 'account_status' => 'active'];
    }

    public function finalizeExpiredDeletions(): int
    {
        $st = $this->pdo->query(
            "SELECT id, user_id FROM account_deletion_requests WHERE status = 'deletion_pending' AND grace_until <= CURRENT_TIMESTAMP"
        );
        $rows = $st->fetchAll();
        $count = 0;
        foreach ($rows as $r) {
            $uid = (int)$r['user_id'];
            $this->pdo->beginTransaction();
            try {
                $this->pdo->prepare("UPDATE users SET status = 'deleted', deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$uid]);
                $this->pdo->prepare("UPDATE user_profiles SET display_name = 'Deleted User', username = NULL, bio = NULL, city = NULL, website = NULL, date_of_birth = NULL WHERE user_id = ?")->execute([$uid]);
                $this->pdo->prepare("DELETE FROM user_contacts WHERE user_id = ?")->execute([$uid]);
                $this->pdo->prepare("UPDATE account_deletion_requests SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$r['id']]);
                $this->pdo->commit();
                $count++;
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            }
        }
        return $count;
    }

    private function verifyPassword(int $userId, string $password): bool
    {
        $st = $this->pdo->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
        $st->execute([$userId]);
        $hash = (string)$st->fetchColumn();
        return $hash !== '' && Security::verifyPassword($password, $hash);
    }
}
