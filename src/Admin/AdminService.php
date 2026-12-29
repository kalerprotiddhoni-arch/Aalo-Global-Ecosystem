<?php
declare(strict_types=1);

namespace App\Admin;

use App\Auth\SessionManager;
use App\Support\Security;
use App\Verification\IdentityVerificationService;
use PDO;

/**
 * Granular 6-role RBAC Admin Service for user management, verification review,
 * authorized private document access, security incidents, privacy requests, and audit logs.
 */
final class AdminService
{
    public function __construct(
        private PDO $pdo,
        private SessionManager $sessions,
        private IdentityVerificationService $verif
    ) {
    }

    public function getAdminContext(int $userId): ?array
    {
        $st = $this->pdo->prepare(
            "SELECT au.id AS admin_user_id, au.user_id, ar.id AS role_id, ar.role_key, ar.role_name
             FROM admin_users au
             JOIN admin_roles ar ON ar.id = au.role_id
             WHERE au.user_id = ? AND au.is_active = TRUE LIMIT 1"
        );
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }

        $pSt = $this->pdo->prepare("SELECT permission_key FROM admin_permissions WHERE role_id = ?");
        $pSt->execute([(int)$row['role_id']]);
        $row['permissions'] = $pSt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        return $row;
    }

    public static function hasPermission(array $adminCtx, string $permission): bool
    {
        return in_array($permission, $adminCtx['permissions'] ?? [], true);
    }

    public function getMetrics(): array
    {
        return [
            'total_users' => (int)$this->pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
            'active_users' => (int)$this->pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn(),
            'pending_contact_verifications' => (int)$this->pdo->query("SELECT COUNT(*) FROM contact_verifications WHERE status = 'pending'")->fetchColumn(),
            'pending_identity_reviews' => (int)$this->pdo->query("SELECT COUNT(*) FROM identity_verification_cases WHERE status IN ('submitted','under_review','additional_information_required')")->fetchColumn(),
            'approved_verifications' => (int)$this->pdo->query("SELECT COUNT(*) FROM identity_verification_cases WHERE status = 'approved'")->fetchColumn(),
            'rejected_applications' => (int)$this->pdo->query("SELECT COUNT(*) FROM identity_verification_cases WHERE status = 'rejected'")->fetchColumn(),
            'suspicious_login_alerts' => (int)$this->pdo->query("SELECT COUNT(*) FROM security_events WHERE severity IN ('warning','critical')")->fetchColumn(),
            'account_recovery_requests' => (int)$this->pdo->query("SELECT COUNT(*) FROM account_recovery_requests WHERE status = 'pending'")->fetchColumn(),
            'account_deletion_requests' => (int)$this->pdo->query("SELECT COUNT(*) FROM account_deletion_requests WHERE status = 'deletion_pending'")->fetchColumn(),
        ];
    }

    public function searchUsers(array $adminCtx, string $query = ''): array
    {
        if (!self::hasPermission($adminCtx, 'users.read')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (users.read).'];
        }
        $q = '%' . trim($query) . '%';
        $st = $this->pdo->prepare(
            "SELECT u.id, u.public_id, u.status, u.email_verified_at, u.phone_verified_at, u.created_at,
                    p.display_name, p.username, p.identity_verified_badge
             FROM users u
             LEFT JOIN user_profiles p ON p.user_id = u.id
             WHERE u.public_id LIKE ? OR COALESCE(p.display_name,'') LIKE ? OR COALESCE(p.username,'') LIKE ?
             ORDER BY u.id DESC LIMIT 50"
        );
        $st->execute([$q, $q, $q]);
        return ['ok' => true, 'status' => 200, 'users' => $st->fetchAll()];
    }

    public function setAccountSuspension(array $adminCtx, int $targetUserId, bool $suspend, string $reason, string $ip = '127.0.0.1'): array
    {
        if (!self::hasPermission($adminCtx, 'users.suspend')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (users.suspend).'];
        }
        $newStatus = $suspend ? 'suspended' : 'active';
        $this->pdo->prepare("UPDATE users SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$newStatus, $targetUserId]);
        if ($suspend) {
            $this->sessions->revokeAllUserSessions($targetUserId);
        }
        $this->logAudit((int)$adminCtx['admin_user_id'], $suspend ? 'user.suspend' : 'user.restore', 'user', (string)$targetUserId, $reason, $ip);
        return ['ok' => true, 'status' => 200, 'new_status' => $newStatus];
    }

    public function listVerificationCases(array $adminCtx): array
    {
        if (!self::hasPermission($adminCtx, 'verification.review')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (verification.review).'];
        }
        $rows = $this->pdo->query(
            "SELECT c.id, c.user_id, c.country_code, c.document_type, c.status, c.payment_status, c.created_at,
                    p.display_name, p.username
             FROM identity_verification_cases c
             LEFT JOIN user_profiles p ON p.user_id = c.user_id
             ORDER BY c.id DESC LIMIT 50"
        )->fetchAll();
        foreach ($rows as &$r) {
            $dSt = $this->pdo->prepare("SELECT id, doc_role, mime_type, file_size FROM identity_verification_documents WHERE case_id = ? AND deleted_at IS NULL");
            $dSt->execute([(int)$r['id']]);
            $r['documents'] = $dSt->fetchAll();
        }
        return ['ok' => true, 'status' => 200, 'cases' => $rows];
    }

    public function reviewVerification(array $adminCtx, int $caseId, string $decision, string $reasonCode = '', string $notes = '', string $ip = '127.0.0.1'): array
    {
        if (!self::hasPermission($adminCtx, 'verification.review')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (verification.review).'];
        }
        $res = $this->verif->reviewCase($caseId, (int)$adminCtx['user_id'], $decision, $reasonCode, $notes);
        if (!empty($res['ok'])) {
            $this->logAudit((int)$adminCtx['admin_user_id'], 'verification.' . $decision, 'verification_case', (string)$caseId, $notes ?: $reasonCode, $ip);
        }
        return $res;
    }

    public function readVerificationDocument(array $adminCtx, int $docId, string $ip = '127.0.0.1'): array
    {
        if (!self::hasPermission($adminCtx, 'verification.docs.read')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (verification.docs.read).'];
        }
        $st = $this->pdo->prepare("SELECT * FROM identity_verification_documents WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$docId]);
        $doc = $st->fetch();
        if (!$doc) {
            return ['ok' => false, 'status' => 404, 'error' => 'Document not found.'];
        }
        $absPath = dirname(__DIR__, 2) . '/storage/' . $doc['encrypted_storage_path'];
        if (!file_exists($absPath)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Encrypted document file missing.'];
        }
        $bytes = Security::decrypt((string)file_get_contents($absPath));

        $this->pdo->prepare(
            "INSERT INTO identity_verification_events (case_id, actor_type, actor_id, event_type, details_json) VALUES (?, 'admin', ?, 'doc_accessed', ?)"
        )->execute([(int)$doc['case_id'], (int)$adminCtx['user_id'], json_encode(['doc_id' => $docId])]);
        $this->logAudit((int)$adminCtx['admin_user_id'], 'verification.doc_accessed', 'verification_document', (string)$docId, 'Authorized review', $ip);

        return ['ok' => true, 'status' => 200, 'mime_type' => $doc['mime_type'], 'bytes' => $bytes];
    }

    public function listAuditLogs(array $adminCtx): array
    {
        if (!self::hasPermission($adminCtx, 'audit.read')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (audit.read).'];
        }
        $rows = $this->pdo->query(
            "SELECT l.id, l.action, l.target_type, l.target_id, l.reason, l.created_at, ar.role_key
             FROM admin_audit_logs l
             JOIN admin_users au ON au.id = l.admin_user_id
             JOIN admin_roles ar ON ar.id = au.role_id
             ORDER BY l.id DESC LIMIT 100"
        )->fetchAll();
        return ['ok' => true, 'status' => 200, 'logs' => $rows];
    }

    public function listPlatformAuditLogs(array $adminCtx, int $limit = 50, int $offset = 0, ?string $actionType = null): array
    {
        if (!self::hasPermission($adminCtx, 'audit.read')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (audit.read).'];
        }
        $logger = new \App\Support\AuditLogger($this->pdo);
        return ['ok' => true, 'status' => 200, 'logs' => $logger->listPaginated($limit, $offset, $actionType)];
    }

    public function listSecurityIncidents(array $adminCtx): array
    {
        if (!self::hasPermission($adminCtx, 'security.incidents.read')) {
            return ['ok' => false, 'status' => 403, 'error' => 'Permission denied (security.incidents.read).'];
        }
        $rows = $this->pdo->query(
            "SELECT id, user_id, event_type, severity, user_agent, created_at FROM security_events WHERE severity IN ('warning','critical') ORDER BY id DESC LIMIT 50"
        )->fetchAll();
        return ['ok' => true, 'status' => 200, 'incidents' => $rows];
    }

    public function assignRole(int $userId, string $roleKey, ?int $assignedByAdminId = null): bool
    {
        $st = $this->pdo->prepare("SELECT id FROM admin_roles WHERE role_key = ? LIMIT 1");
        $st->execute([$roleKey]);
        $roleId = (int)$st->fetchColumn();
        if (!$roleId) {
            return false;
        }
        $this->pdo->prepare(
            "INSERT INTO admin_users (user_id, role_id, is_active, assigned_by) VALUES (?, ?, TRUE, ?)
             ON CONFLICT(user_id) DO UPDATE SET role_id = excluded.role_id, is_active = TRUE"
        )->execute([$userId, $roleId, $assignedByAdminId]);
        return true;
    }

    private function logAudit(int $adminUserId, string $action, string $targetType, string $targetId, string $reason, string $ip): void
    {
        $this->pdo->prepare(
            "INSERT INTO admin_audit_logs (admin_user_id, action, target_type, target_id, reason, ip_hash) VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$adminUserId, $action, $targetType, $targetId, mb_substr($reason, 0, 500), Security::ipHash($ip)]);
    }
}
