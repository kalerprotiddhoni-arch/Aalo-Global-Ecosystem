<?php
declare(strict_types=1);

namespace App\Storage;

use App\Support\RateLimiter;
use App\Support\Security;
use PDO;

/**
 * Handles fast, resumable, chunked media uploads with checksum verification,
 * original-file preservation, quality-first metadata capture, and background job queueing.
 */
final class ResumableUploadService
{
    public const MAX_UPLOAD_BYTES = 50 * 1024 * 1024; // 50 MB default

    public function __construct(
        private PDO $pdo,
        private StorageAdapter $storage,
        private CopyrightService $copyright,
        private RateLimiter $limiter
    ) {
    }

    public function initiate(int $userId, array $in): array
    {
        if (!$this->limiter->allow("up_init:{$userId}", 30, 600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Upload rate limit reached.'];
        }
        $filename = basename(trim((string)($in['filename'] ?? 'upload.bin')));
        $mime = trim((string)($in['mime_type'] ?? 'application/octet-stream'));
        $totalSize = (int)($in['total_size'] ?? 0);
        $chunkSize = max(65536, min(5 * 1024 * 1024, (int)($in['chunk_size'] ?? 1048576)));
        $purpose = trim((string)($in['purpose'] ?? 'message_attachment'));
        $expectedSha = !empty($in['expected_sha256']) ? strtolower(trim((string)$in['expected_sha256'])) : null;

        if ($totalSize <= 0 || $totalSize > self::MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'status' => 422, 'error' => 'File size must be between 1 byte and 50 MB.'];
        }

        $totalChunks = (int)ceil($totalSize / $chunkSize);
        $uid = Security::uuidV4();
        $expires = gmdate('Y-m-d H:i:s', time() + 86400);

        $this->pdo->prepare(
            "INSERT INTO upload_sessions (upload_uid, user_id, purpose, original_filename, declared_mime, total_size, chunk_size, total_chunks, expected_sha256, status, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'initiated', ?)"
        )->execute([$uid, $userId, $purpose, mb_substr($filename, 0, 255), mb_substr($mime, 0, 128), $totalSize, $chunkSize, $totalChunks, $expectedSha, $expires]);

        return ['ok' => true, 'status' => 201, 'upload_uid' => $uid, 'total_chunks' => $totalChunks, 'chunk_size' => $chunkSize];
    }

    public function uploadChunk(int $userId, string $uploadUid, int $chunkIndex, string $bytes): array
    {
        $st = $this->pdo->prepare("SELECT * FROM upload_sessions WHERE upload_uid = ? AND user_id = ? LIMIT 1");
        $st->execute([$uploadUid, $userId]);
        $sess = $st->fetch();
        if (!$sess) {
            return ['ok' => false, 'status' => 404, 'error' => 'Upload session not found.'];
        }
        if (in_array($sess['status'], ['cancelled', 'ready', 'failed'], true)) {
            return ['ok' => false, 'status' => 409, 'error' => "Upload session is {$sess['status']}."];
        }
        if ($chunkIndex < 0 || $chunkIndex >= (int)$sess['total_chunks']) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid chunk index.'];
        }

        $dir = dirname(__DIR__, 2) . '/storage/upload_chunks/' . $uploadUid;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $chunkPath = $dir . '/chunk_' . $chunkIndex . '.part';
        file_put_contents($chunkPath, $bytes);
        $sha = hash('sha256', $bytes);

        $this->pdo->prepare(
            "INSERT INTO upload_chunks (upload_session_id, chunk_index, chunk_size, sha256_hash, temp_path)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(upload_session_id, chunk_index) DO UPDATE SET chunk_size = excluded.chunk_size, sha256_hash = excluded.sha256_hash, temp_path = excluded.temp_path"
        )->execute([(int)$sess['id'], $chunkIndex, strlen($bytes), $sha, $chunkPath]);

        $cnt = (int)$this->pdo->query("SELECT COUNT(*) FROM upload_chunks WHERE upload_session_id = " . (int)$sess['id'])->fetchColumn();
        $this->pdo->prepare("UPDATE upload_sessions SET uploaded_chunks = ?, status = 'uploading', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$cnt, (int)$sess['id']]);

        return ['ok' => true, 'status' => 200, 'uploaded_chunks' => $cnt, 'total_chunks' => (int)$sess['total_chunks']];
    }

    public function finalize(int $userId, string $uploadUid, string $visibility = 'private'): array
    {
        $st = $this->pdo->prepare("SELECT * FROM upload_sessions WHERE upload_uid = ? AND user_id = ? LIMIT 1");
        $st->execute([$uploadUid, $userId]);
        $sess = $st->fetch();
        if (!$sess) {
            return ['ok' => false, 'status' => 404, 'error' => 'Upload session not found.'];
        }
        if ((int)$sess['uploaded_chunks'] < (int)$sess['total_chunks']) {
            return ['ok' => false, 'status' => 422, 'error' => 'Upload is incomplete. Missing chunks.'];
        }

        $chunks = $this->pdo->prepare("SELECT temp_path FROM upload_chunks WHERE upload_session_id = ? ORDER BY chunk_index ASC");
        $chunks->execute([(int)$sess['id']]);
        $assembled = '';
        foreach ($chunks->fetchAll(PDO::FETCH_COLUMN) as $path) {
            $part = file_exists($path) ? file_get_contents($path) : false;
            if ($part === false) {
                return ['ok' => false, 'status' => 500, 'error' => 'Missing chunk file during assembly.'];
            }
            $assembled .= $part;
        }

        if (strlen($assembled) !== (int)$sess['total_size']) {
            $this->markFailed((int)$sess['id'], 'Assembled size mismatch.');
            return ['ok' => false, 'status' => 422, 'error' => 'Assembled file size does not match declared total size.'];
        }

        $sha256 = hash('sha256', $assembled);
        if (!empty($sess['expected_sha256']) && !hash_equals((string)$sess['expected_sha256'], $sha256)) {
            $this->markFailed((int)$sess['id'], 'Checksum mismatch.');
            return ['ok' => false, 'status' => 422, 'error' => 'SHA-256 checksum verification failed.'];
        }

        // Real MIME detection on assembled bytes
        $tmpInspect = tempnam(sys_get_temp_dir(), 'alo_insp_');
        file_put_contents($tmpInspect, $assembled);
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $realMime = (string)$finfo->file($tmpInspect);
        $imgInfo = @getimagesize($tmpInspect);
        @unlink($tmpInspect);

        $mediaType = $this->classifyMime($realMime, $assembled, $imgInfo);
        if ($mediaType === null) {
            $this->markFailed((int)$sess['id'], "Unsupported or unsafe MIME ({$realMime}).");
            return ['ok' => false, 'status' => 422, 'error' => "Unsupported or unsafe file type ({$realMime})."];
        }

        $objUid = Security::uuidV4();
        $ext = $this->extensionForMime($realMime);
        $objKey = date('Y/m/') . $objUid . '_original.' . $ext;
        $stored = $this->storage->putObject($objKey, $assembled, $realMime);
        if (!$stored['ok']) {
            $this->markFailed((int)$sess['id'], (string)($stored['error'] ?? 'Storage error'));
            return ['ok' => false, 'status' => 502, 'error' => 'Storage write failed.'];
        }

        $w = $imgInfo ? (int)$imgInfo[0] : null;
        $h = $imgInfo ? (int)$imgInfo[1] : null;
        $procStatus = $mediaType === 'image' ? 'ready' : 'original_stored';

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT INTO media_objects (object_uid, owner_user_id, storage_provider, object_key, media_type, mime_type, original_size, width, height, sha256_checksum, visibility, processing_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$objUid, $userId, $stored['provider'], $objKey, $mediaType, $realMime, strlen($assembled), $w, $h, $sha256, $visibility === 'public' ? 'public' : 'private', $procStatus]);
            $mediaObjectId = (int)$this->pdo->lastInsertId();

            // Always preserve exact original variant
            $this->pdo->prepare(
                "INSERT INTO media_variants (media_object_id, variant_key, object_key, mime_type, file_size, width, height, quality_score)
                 VALUES (?, 'original', ?, ?, ?, ?, ?, 1.0)"
            )->execute([$mediaObjectId, $objKey, $realMime, strlen($assembled), $w, $h]);

            $this->copyright->computeAndRecordFingerprint($mediaObjectId, $assembled);

            if ($mediaType === 'video' || $mediaType === 'image') {
                $jobType = $mediaType === 'image' ? 'image_optimize' : 'video_transcode';
                $this->pdo->prepare("INSERT INTO media_processing_jobs (media_object_id, job_type, status) VALUES (?, ?, 'queued')")
                    ->execute([$mediaObjectId, $jobType]);
            }

            $this->pdo->prepare("UPDATE upload_sessions SET status = 'ready', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([(int)$sess['id']]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }

        // Cleanup temp chunk files
        foreach ($chunks->fetchAll(PDO::FETCH_COLUMN) as $p) {
            @unlink($p);
        }
        @rmdir(dirname(__DIR__, 2) . '/storage/upload_chunks/' . $uploadUid);

        return ['ok' => true, 'status' => 201, 'media_object_id' => $mediaObjectId, 'object_uid' => $objUid, 'media_type' => $mediaType, 'processing_status' => $procStatus];
    }

    public function cancel(int $userId, string $uploadUid): array
    {
        $this->pdo->prepare("UPDATE upload_sessions SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE upload_uid = ? AND user_id = ?")
            ->execute([$uploadUid, $userId]);
        return ['ok' => true, 'status' => 200];
    }

    private function markFailed(int $sessionId, string $msg): void
    {
        $this->pdo->prepare("UPDATE upload_sessions SET status = 'failed', error_message = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$msg, $sessionId]);
    }

    private function classifyMime(string $mime, string $bytes, mixed $imgInfo): ?string
    {
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) && is_array($imgInfo)) {
            return 'image';
        }
        if ($mime === 'video/mp4' && str_contains(substr($bytes, 4, 8), 'ftyp')) {
            return 'video';
        }
        if ($mime === 'video/webm' && str_starts_with($bytes, "\x1A\x45\xDF\xA3")) {
            return 'video';
        }
        if (in_array($mime, ['audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav', 'audio/webm', 'audio/x-wav'], true)) {
            return 'audio';
        }
        if ($mime === 'application/pdf' && str_starts_with($bytes, '%PDF-')) {
            return 'document';
        }
        return null;
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'audio/mpeg' => 'mp3',
            'audio/ogg' => 'ogg',
            'audio/wav', 'audio/x-wav' => 'wav',
            'audio/mp4' => 'm4a',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
    }
}
