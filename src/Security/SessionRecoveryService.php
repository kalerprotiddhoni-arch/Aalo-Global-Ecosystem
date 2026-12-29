<?php
declare(strict_types=1);

namespace App\Security;

use App\Auth\SessionManager;
use App\Support\RateLimiter;
use App\Support\Security;
use App\Support\Validator;
use PDO;

/**
 * Manages active device sessions, single/bulk revocation, suspicious activity reports,
 * and multi-method account recovery.
 */
final class SessionRecoveryService
{
    public function __construct(
        private PDO $pdo,
        private SessionManager $sessions,
        private RateLimiter $limiter
    ) {
    }

    public function listActiveSessions(int $userId, int $currentSessionId): array
    {
        $st = $this->pdo->prepare(
            "SELECT s.id, s.approximate_location, s.last_active_at, s.created_at AS login_time, s.expires_at,
                    d.device_type, d.browser, d.os, d.is_trusted
             FROM user_sessions s
             LEFT JOIN user_devices d ON d.id = s.device_id
             WHERE s.user_id = ? AND s.revoked_at IS NULL AND s.expires_at > CURRENT_TIMESTAMP
             ORDER BY s.last_active_at DESC"
        );
        $st->execute([$userId]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['is_current'] = ((int)$r['id'] === $currentSessionId);
        }
        return $rows;
    }

    public function revokeSessionById(int $userId, int $sessionId): array
    {
        $st = $this->pdo->prepare("UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ? AND revoked_at IS NULL");
        $st->execute([$sessionId, $userId]);
        if ($st->rowCount() === 0) {
            return ['ok' => false, 'status' => 404, 'error' => 'Active session not found.'];
        }
        return ['ok' => true, 'status' => 200];
    }

    public function revokeOtherSessions(int $userId, int $currentSessionId): array
    {
        $this->sessions->revokeAllUserSessions($userId, $currentSessionId);
        return ['ok' => true, 'status' => 200];
    }

    public function reportSuspiciousSession(int $userId, int $sessionId, array $ctx = []): array
    {
        $st = $this->pdo->prepare("SELECT id FROM user_sessions WHERE id = ? AND user_id = ? LIMIT 1");
        $st->execute([$sessionId, $userId]);
        if (!$st->fetch()) {
            return ['ok' => false, 'status' => 404, 'error' => 'Session not found.'];
        }
        $this->pdo->prepare("UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?")
            ->execute([$sessionId, $userId]);
        $this->sessions->logSecurityEvent(
            $userId,
            'suspicious_session_reported',
            'critical',
            Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1')),
            (string)($ctx['user_agent'] ?? ''),
            ['reported_session_id' => $sessionId]
        );
        return ['ok' => true, 'status' => 200, 'message' => 'Session revoked and suspicious activity logged.'];
    }

    public function recoverWithRecoveryCode(string $identifier, string $recoveryCode, string $newPassword, string $confirmPassword, array $ctx = []): array
    {
        $ipHash = Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1'));
        if (!$this->limiter->allow("rec_code:{$ipHash}", 5, 600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Too many recovery attempts. Please wait.'];
        }
        if ($msg = Validator::validatePassword($newPassword)) {
            return ['ok' => false, 'status' => 422, 'error' => $msg];
        }
        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'status' => 422, 'error' => 'Passwords do not match.'];
        }

        $normalized = str_contains($identifier, '@')
            ? (Validator::normalizeEmail($identifier) ?? '')
            : (Validator::normalizePhone($identifier) ?? '');
        if ($normalized === '') {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid recovery credentials.'];
        }

        $st = $this->pdo->prepare("SELECT user_id FROM user_contacts WHERE contact_value = ? LIMIT 1");
        $st->execute([$normalized]);
        $userId = (int)$st->fetchColumn();
        if (!$userId) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid recovery credentials.'];
        }

        $codeHash = Security::sha256(strtoupper(trim($recoveryCode)));
        $rc = $this->pdo->prepare("SELECT id FROM user_recovery_codes WHERE user_id = ? AND code_hash = ? AND used_at IS NULL LIMIT 1");
        $rc->execute([$userId, $codeHash]);
        $rcId = (int)$rc->fetchColumn();
        if (!$rcId) {
            $this->sessions->logSecurityEvent($userId, 'failed_recovery_code', 'warning', $ipHash, (string)($ctx['user_agent'] ?? ''));
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid recovery credentials.'];
        }

        $newHash = Security::hashPassword($newPassword);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE user_recovery_codes SET used_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$rcId]);
            $this->pdo->prepare("UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$newHash, $userId]);
            $this->pdo->prepare("INSERT INTO user_password_history (user_id, password_hash) VALUES (?, ?)")->execute([$userId, $newHash]);
            $this->sessions->revokeAllUserSessions($userId);
            $this->sessions->logSecurityEvent($userId, 'account_recovered_via_code', 'info', $ipHash, (string)($ctx['user_agent'] ?? ''));
            $this->pdo->prepare(
                "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'security', 'Account Recovered', 'Your password was reset via recovery code and all active sessions were signed out.', '/settings/security')"
            )->execute([$userId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Account recovered. Please sign in with your new password.'];
    }
}
