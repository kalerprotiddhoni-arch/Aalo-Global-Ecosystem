<?php
declare(strict_types=1);

namespace App\Storage;

use PDO;

/**
 * Computes exact SHA-256 + perceptual/structural fingerprints, classifies potential duplicates,
 * and manages copyright reports, moderator review, and user appeals.
 */
final class CopyrightService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function computeAndRecordFingerprint(int $mediaObjectId, string $bytes, ?string $textContent = null): array
    {
        $sha256 = hash('sha256', $bytes);
        $pHash = $this->computeStructuralHash($bytes);
        $tHash = $textContent !== null ? hash('sha256', mb_strtolower(trim(preg_replace('/\s+/', ' ', $textContent) ?? ''))) : null;

        // Check existing fingerprints for exact or structural match
        $exactSt = $this->pdo->prepare("SELECT media_object_id FROM media_fingerprints WHERE sha256_hash = ? AND media_object_id != ? LIMIT 1");
        $exactSt->execute([$sha256, $mediaObjectId]);
        $exactMatchId = $exactSt->fetchColumn();

        $classification = 'clear';
        $score = 0.0;
        if ($exactMatchId) {
            $classification = 'exact_duplicate';
            $score = 1.0;
        } else {
            $simSt = $this->pdo->prepare("SELECT media_object_id, perceptual_hash FROM media_fingerprints WHERE perceptual_hash = ? AND media_object_id != ? LIMIT 1");
            $simSt->execute([$pHash, $mediaObjectId]);
            if ($simSt->fetch()) {
                $classification = 'similar';
                $score = 0.85;
            }
        }

        $this->pdo->prepare(
            "INSERT INTO media_fingerprints (media_object_id, sha256_hash, perceptual_hash, text_hash)
             VALUES (?, ?, ?, ?)
             ON CONFLICT(media_object_id) DO UPDATE SET sha256_hash = excluded.sha256_hash, perceptual_hash = excluded.perceptual_hash"
        )->execute([$mediaObjectId, $sha256, $pHash, $tHash]);

        $this->pdo->prepare("UPDATE media_objects SET copyright_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$classification, $mediaObjectId]);

        return ['classification' => $classification, 'similarity_score' => $score, 'sha256' => $sha256, 'perceptual_hash' => $pHash];
    }

    public function submitReport(int $reporterId, ?int $mediaObjectId, string $claimType, string $evidence, float $similarityScore = 0.0): array
    {
        $validTypes = ['exact_duplicate', 'likely_duplicate', 'similar', 'copyright_claim', 'licensed_reuse'];
        if (!in_array($claimType, $validTypes, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid copyright claim type.'];
        }
        $evidence = mb_substr(trim($evidence), 0, 2000);
        if ($evidence === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Evidence or claim explanation is required.'];
        }

        $this->pdo->prepare(
            "INSERT INTO copyright_reports (media_object_id, reporter_user_id, claim_type, similarity_score, evidence_text, status)
             VALUES (?, ?, ?, ?, ?, 'open')"
        )->execute([$mediaObjectId, $reporterId, $claimType, $similarityScore, $evidence]);

        return ['ok' => true, 'status' => 201, 'report_id' => (int)$this->pdo->lastInsertId()];
    }

    public function reviewReport(int $reportId, int $moderatorId, string $decision, string $notes = ''): array
    {
        if (!in_array($decision, ['under_review', 'approved', 'rejected', 'resolved'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid review decision.'];
        }
        $st = $this->pdo->prepare("SELECT * FROM copyright_reports WHERE id = ? LIMIT 1");
        $st->execute([$reportId]);
        $rep = $st->fetch();
        if (!$rep) {
            return ['ok' => false, 'status' => 404, 'error' => 'Copyright report not found.'];
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "UPDATE copyright_reports SET status = ?, moderator_user_id = ?, moderator_notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            )->execute([$decision, $moderatorId, mb_substr(trim($notes), 0, 1000), $reportId]);

            if (!empty($rep['media_object_id'])) {
                $newMediaStatus = $decision === 'approved' ? 'restricted' : ($decision === 'rejected' ? 'clear' : null);
                if ($newMediaStatus !== null) {
                    $this->pdo->prepare("UPDATE media_objects SET copyright_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$newMediaStatus, (int)$rep['media_object_id']]);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['ok' => true, 'status' => 200, 'new_status' => $decision];
    }

    public function submitAppeal(int $reportId, int $appellantId, string $reason): array
    {
        $reason = mb_substr(trim($reason), 0, 1500);
        if ($reason === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Appeal reason is required.'];
        }
        $st = $this->pdo->prepare("SELECT id FROM copyright_reports WHERE id = ? LIMIT 1");
        $st->execute([$reportId]);
        if (!$st->fetch()) {
            return ['ok' => false, 'status' => 404, 'error' => 'Report not found.'];
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO copyright_appeals (report_id, appellant_user_id, reason, status) VALUES (?, ?, ?, 'open')")
                ->execute([$reportId, $appellantId, $reason]);
            $appealId = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare("UPDATE copyright_reports SET status = 'appealed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$reportId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }

        return ['ok' => true, 'status' => 201, 'appeal_id' => $appealId];
    }

    public function listReports(string $search = ''): array
    {
        $like = '%' . trim($search) . '%';
        $st = $this->pdo->prepare(
            "SELECT cr.*, mo.object_uid, mo.mime_type, mo.copyright_status, mo.sha256_checksum
             FROM copyright_reports cr
             LEFT JOIN media_objects mo ON mo.id = cr.media_object_id
             WHERE cr.evidence_text LIKE ? OR COALESCE(mo.sha256_checksum,'') LIKE ?
             ORDER BY cr.id DESC LIMIT 50"
        );
        $st->execute([$like, $like]);
        return $st->fetchAll();
    }

    private function computeStructuralHash(string $bytes): string
    {
        // Deterministic 16-bucket byte energy signature for fast pre-screening (not a legal determination)
        $len = strlen($bytes);
        if ($len === 0) {
            return str_repeat('0', 16);
        }
        $buckets = array_fill(0, 16, 0);
        $step = max(1, intdiv($len, 256));
        for ($i = 0; $i < $len; $i += $step) {
            $b = ord($bytes[$i]);
            $buckets[$b >> 4]++;
        }
        $avg = array_sum($buckets) / 16;
        $bits = '';
        foreach ($buckets as $cnt) {
            $bits .= $cnt >= $avg ? '1' : '0';
        }
        return dechex((int)bindec($bits));
    }
}
