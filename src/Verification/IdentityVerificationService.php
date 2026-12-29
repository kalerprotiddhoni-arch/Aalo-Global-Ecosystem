<?php
declare(strict_types=1);

namespace App\Verification;

use App\Support\RateLimiter;
use App\Support\Security;
use PDO;

/**
 * Manages optional Personal Identity Verification cases, AES-256-GCM encrypted private documents,
 * status transitions, appeals, and strict separation from contact/security/payment statuses.
 */
final class IdentityVerificationService
{
    public const VALID_DOC_TYPES = ['passport', 'national_id', 'driving_license'];
    public const VALID_STATUSES = [
        'not_submitted', 'draft', 'submitted', 'under_review',
        'additional_information_required', 'approved', 'rejected', 'expired', 'revoked',
    ];

    public function __construct(private PDO $pdo, private RateLimiter $limiter)
    {
    }

    public function getStatusSummary(int $userId): array
    {
        $uSt = $this->pdo->prepare(
            "SELECT u.email_verified_at, u.phone_verified_at, p.identity_verified_badge,
                    (SELECT COUNT(*) FROM user_two_factor tf WHERE tf.user_id = u.id AND tf.is_enabled = 1) AS has_2fa,
                    (SELECT COUNT(*) FROM user_passkeys pk WHERE pk.user_id = u.id) AS passkey_count
             FROM users u
             JOIN user_profiles p ON p.user_id = u.id
             WHERE u.id = ? LIMIT 1"
        );
        $uSt->execute([$userId]);
        $uRow = $uSt->fetch() ?: [];

        $cSt = $this->pdo->prepare(
            "SELECT id, country_code, document_type, status, payment_status, rejection_reason_code,
                    reviewer_notes, consent_given_at, reviewed_at, retention_delete_after, created_at, updated_at
             FROM identity_verification_cases WHERE user_id = ? ORDER BY id DESC LIMIT 1"
        );
        $cSt->execute([$userId]);
        $latestCase = $cSt->fetch() ?: null;

        $events = [];
        if ($latestCase) {
            $eSt = $this->pdo->prepare(
                "SELECT event_type, actor_type, created_at FROM identity_verification_events WHERE case_id = ? ORDER BY id DESC LIMIT 20"
            );
            $eSt->execute([(int)$latestCase['id']]);
            $events = $eSt->fetchAll();
        }

        return [
            'contact_verified' => !empty($uRow['email_verified_at']) || !empty($uRow['phone_verified_at']),
            'identity_verified' => ((int)($uRow['identity_verified_badge'] ?? 0) === 1) && ($latestCase['status'] ?? '') === 'approved',
            'account_security_protected' => ((int)($uRow['has_2fa'] ?? 0) > 0) || ((int)($uRow['passkey_count'] ?? 0) > 0),
            'latest_case' => $latestCase,
            'events' => $events,
        ];
    }

    public function submitApplication(int $userId, array $in, array $files = []): array
    {
        if (!$this->limiter->allow("id_verif:{$userId}", 5, 3600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Too many verification submissions. Please try again later.'];
        }

        $country = strtoupper(trim((string)($in['country_code'] ?? '')));
        $docType = trim((string)($in['document_type'] ?? ''));
        $legalName = trim((string)($in['legal_full_name'] ?? ''));
        $docNumber = trim((string)($in['document_number'] ?? ''));
        $consent = !empty($in['consent_given']);
        $paymentRef = trim((string)($in['payment_reference'] ?? ''));
        $paymentStatus = ($paymentRef !== '' && ($in['payment_status'] ?? '') === 'paid') ? 'paid' : 'none';

        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            return ['ok' => false, 'status' => 422, 'error' => 'Please select a valid 2-letter country code.'];
        }
        if (!in_array($docType, self::VALID_DOC_TYPES, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Unsupported identity document type.'];
        }
        if (mb_strlen($legalName) < 2 || mb_strlen($legalName) > 120) {
            return ['ok' => false, 'status' => 422, 'error' => 'Legal full name must be between 2 and 120 characters.'];
        }
        if (mb_strlen($docNumber) < 4 || mb_strlen($docNumber) > 64) {
            return ['ok' => false, 'status' => 422, 'error' => 'Please enter a valid document number.'];
        }
        if (!$consent) {
            return ['ok' => false, 'status' => 422, 'error' => 'Explicit consent is required to process identity verification documents.'];
        }

        $activeSt = $this->pdo->prepare(
            "SELECT id, status FROM identity_verification_cases WHERE user_id = ? AND status IN ('submitted','under_review','approved') LIMIT 1"
        );
        $activeSt->execute([$userId]);
        if ($ex = $activeSt->fetch()) {
            return ['ok' => false, 'status' => 409, 'error' => "You already have an active or approved verification case ({$ex['status']})."];
        }

        // Validate uploaded files (front required; selfie_liveness required in standard flow or validated if provided)
        $storedDocs = [];
        foreach (['doc_front' => 'front', 'doc_back' => 'back', 'doc_selfie' => 'selfie_liveness'] as $field => $role) {
            if (empty($files[$field]) || ($files[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                if ($role === 'front') {
                    return ['ok' => false, 'status' => 422, 'error' => 'Front image or PDF of your identity document is required.'];
                }
                continue;
            }
            $docCheck = $this->encryptAndStagePrivateDoc($files[$field], $role);
            if (!$docCheck['ok']) {
                foreach ($storedDocs as $sd) {
                    @unlink($sd['abs_path']);
                }
                return $docCheck;
            }
            $storedDocs[] = $docCheck;
        }

        $now = gmdate('Y-m-d H:i:s');
        $retentionDate = gmdate('Y-m-d H:i:s', time() + 86400 * 90);
        $encName = Security::encrypt($legalName);
        $docNumHash = hash('sha256', strtoupper($docNumber) . '|' . Security::appSecret());

        $this->pdo->beginTransaction();
        try {
            $ins = $this->pdo->prepare(
                "INSERT INTO identity_verification_cases
                 (user_id, country_code, document_type, legal_full_name_encrypted, document_number_hash, status, consent_given_at, payment_reference, payment_status, retention_delete_after)
                 VALUES (?, ?, ?, ?, ?, 'submitted', ?, ?, ?, ?)"
            );
            $ins->execute([
                $userId,
                $country,
                $docType,
                $encName,
                $docNumHash,
                $now,
                $paymentRef !== '' ? $paymentRef : null,
                $paymentStatus,
                $retentionDate,
            ]);
            $caseId = (int)$this->pdo->lastInsertId();

            $insDoc = $this->pdo->prepare(
                "INSERT INTO identity_verification_documents (case_id, user_id, doc_role, encrypted_storage_path, mime_type, file_size, sha256_hash)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($storedDocs as $sd) {
                $insDoc->execute([$caseId, $userId, $sd['role'], $sd['rel_path'], $sd['mime'], $sd['size'], $sd['sha256']]);
            }

            $this->logEvent($caseId, 'user', $userId, 'submitted', ['payment_status' => $paymentStatus]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($storedDocs as $sd) {
                @unlink($sd['abs_path']);
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 201, 'case_id' => $caseId, 'verification_status' => 'submitted'];
    }

    public function reviewCase(int $caseId, int $reviewerUserId, string $decision, string $reasonCode = '', string $notes = ''): array
    {
        if (!in_array($decision, ['under_review', 'approved', 'rejected', 'additional_information_required', 'revoked'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid verification decision.'];
        }
        $st = $this->pdo->prepare("SELECT * FROM identity_verification_cases WHERE id = ? LIMIT 1");
        $st->execute([$caseId]);
        $case = $st->fetch();
        if (!$case) {
            return ['ok' => false, 'status' => 404, 'error' => 'Verification case not found.'];
        }

        $userId = (int)$case['user_id'];
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "UPDATE identity_verification_cases
                 SET status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, rejection_reason_code = ?, reviewer_notes = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            )->execute([$decision, $reviewerUserId, $reasonCode !== '' ? $reasonCode : null, $notes !== '' ? $notes : null, $caseId]);

            $badgeVal = $decision === 'approved' ? 1 : 0;
            $this->pdo->prepare("UPDATE user_profiles SET identity_verified_badge = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?")
                ->execute([$badgeVal, $userId]);

            $this->logEvent($caseId, 'admin', $reviewerUserId, $decision, ['reason_code' => $reasonCode]);

            $this->pdo->prepare(
                "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'verification', ?, ?, '/verification/status')"
            )->execute([
                $userId,
                'Identity Verification Update',
                "Your identity verification status is now: {$decision}.",
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'case_id' => $caseId, 'new_status' => $decision];
    }

    public function submitAppeal(int $userId, int $caseId, string $explanation): array
    {
        $explanation = mb_substr(trim($explanation), 0, 1000);
        if ($explanation === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Please provide details for your appeal.'];
        }
        $st = $this->pdo->prepare("SELECT * FROM identity_verification_cases WHERE id = ? AND user_id = ? LIMIT 1");
        $st->execute([$caseId, $userId]);
        $case = $st->fetch();
        if (!$case || !in_array($case['status'], ['rejected', 'additional_information_required'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'This case is not eligible for appeal or resubmission.'];
        }

        $this->pdo->prepare("UPDATE identity_verification_cases SET status = 'submitted', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$caseId]);
        $this->logEvent($caseId, 'user', $userId, 'appealed', ['explanation_length' => mb_strlen($explanation)]);
        return ['ok' => true, 'status' => 200, 'verification_status' => 'submitted'];
    }

    private function encryptAndStagePrivateDoc(array $file, string $role): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            return ['ok' => false, 'status' => 422, 'error' => "Invalid file upload for {$role}."];
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            return ['ok' => false, 'status' => 422, 'error' => 'Document file size must be 10 MB or less.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $allowed = $role === 'selfie_liveness'
            ? ['image/jpeg', 'image/png', 'image/webp']
            : ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        if (!in_array($mime, $allowed, true)) {
            return ['ok' => false, 'status' => 422, 'error' => "Unsupported document format ({$mime}) for {$role}."];
        }

        $rawBytes = file_get_contents($file['tmp_name']);
        if ($rawBytes === false) {
            return ['ok' => false, 'status' => 500, 'error' => 'Unable to read uploaded document.'];
        }
        $sha256 = hash('sha256', $rawBytes);
        $encryptedPayload = Security::encrypt($rawBytes);

        $dir = dirname(__DIR__, 2) . '/storage/private_docs';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = Security::uuidV4() . '.enc';
        $absPath = $dir . '/' . $filename;
        if (file_put_contents($absPath, $encryptedPayload) === false) {
            return ['ok' => false, 'status' => 500, 'error' => 'Unable to store encrypted document.'];
        }

        return [
            'ok' => true,
            'role' => $role,
            'mime' => $mime,
            'size' => $size,
            'sha256' => $sha256,
            'rel_path' => 'private_docs/' . $filename,
            'abs_path' => $absPath,
        ];
    }

    private function logEvent(int $caseId, string $actorType, ?int $actorId, string $eventType, array $details = []): void
    {
        $this->pdo->prepare(
            "INSERT INTO identity_verification_events (case_id, actor_type, actor_id, event_type, details_json) VALUES (?, ?, ?, ?, ?)"
        )->execute([$caseId, $actorType, $actorId, $eventType, json_encode($details, JSON_UNESCAPED_SLASHES)]);
    }
}
