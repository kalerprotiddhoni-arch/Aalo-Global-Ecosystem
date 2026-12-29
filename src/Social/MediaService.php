<?php
declare(strict_types=1);

namespace App\Social;

use App\Support\Security;
use PDO;

/**
 * Handles secure social image & video uploads, server-side MIME/content inspection,
 * private storage, and authorization-checked delivery.
 */
final class MediaService
{
    public const MAX_IMAGE_BYTES = 8 * 1024 * 1024;  // 8 MB
    public const MAX_VIDEO_BYTES = 32 * 1024 * 1024; // 32 MB

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Normalizes PHP $_FILES['media'] (single or multiple) and validates each file.
     */
    public function stageUploadedFiles(array $filesInput): array
    {
        if ($filesInput === [] || empty($filesInput['name'])) {
            return ['ok' => true, 'files' => []];
        }

        $normalized = [];
        if (is_array($filesInput['name'])) {
            $count = count($filesInput['name']);
            for ($i = 0; $i < $count; $i++) {
                if (($filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $normalized[] = [
                    'name' => $filesInput['name'][$i],
                    'tmp_name' => $filesInput['tmp_name'][$i] ?? '',
                    'error' => $filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $filesInput['size'][$i] ?? 0,
                ];
            }
        } elseif (($filesInput['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $normalized[] = $filesInput;
        }

        if (count($normalized) > 4) {
            return ['ok' => false, 'status' => 422, 'error' => 'You can attach up to 4 media files per post.'];
        }

        $staged = [];
        foreach ($normalized as $file) {
            $res = $this->validateAndStoreOne($file);
            if (!$res['ok']) {
                foreach ($staged as $s) {
                    @unlink($s['abs_path']);
                }
                return $res;
            }
            $staged[] = $res;
        }
        return ['ok' => true, 'files' => $staged];
    }

    public function attachStagedMedia(int $postId, int $userId, array $stagedFiles): void
    {
        $ins = $this->pdo->prepare(
            "INSERT INTO post_media (post_id, user_id, media_type, storage_key, mime_type, file_size, width, height, processing_status, sha256_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        foreach ($stagedFiles as $f) {
            $ins->execute([
                $postId,
                $userId,
                $f['media_type'],
                $f['storage_key'],
                $f['mime_type'],
                $f['file_size'],
                $f['width'],
                $f['height'],
                $f['processing_status'],
                $f['sha256'],
            ]);
        }
    }

    private function validateAndStoreOne(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            return ['ok' => false, 'status' => 422, 'error' => 'Upload failed. Please try again.'];
        }
        $tmp = (string)$file['tmp_name'];
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Empty media file is not allowed.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmp);

        $imageMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $videoMimes = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];

        $mediaType = null;
        $ext = null;
        $w = null;
        $h = null;
        $procStatus = 'ready';

        if (isset($imageMimes[$mime])) {
            if ($size > self::MAX_IMAGE_BYTES) {
                return ['ok' => false, 'status' => 422, 'error' => 'Image files must be 8 MB or smaller.'];
            }
            $info = @getimagesize($tmp);
            if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                return ['ok' => false, 'status' => 422, 'error' => 'Invalid or corrupted image content.'];
            }
            $w = (int)$info[0];
            $h = (int)$info[1];
            $mediaType = 'image';
            $ext = $imageMimes[$mime];
        } elseif (isset($videoMimes[$mime])) {
            if ($size > self::MAX_VIDEO_BYTES) {
                return ['ok' => false, 'status' => 422, 'error' => 'Video files must be 32 MB or smaller.'];
            }
            if (!$this->hasValidVideoMagicBytes($tmp, $mime)) {
                return ['ok' => false, 'status' => 422, 'error' => 'Invalid video file header.'];
            }
            $mediaType = 'video';
            $ext = $videoMimes[$mime];
            // Original safe storage without external ffmpeg transcoding
            $procStatus = 'original_stored';
        } else {
            return ['ok' => false, 'status' => 422, 'error' => "Unsupported media type ({$mime}). Allowed: JPEG, PNG, WebP, MP4, WebM."];
        }

        // Malware scan integration hook (production: connect ClamAV / ICAP scanner here)
        $dir = dirname(__DIR__, 2) . '/storage/social_media';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = Security::uuidV4() . '.' . $ext;
        $absPath = $dir . '/' . $filename;
        $moved = is_uploaded_file($tmp) ? move_uploaded_file($tmp, $absPath) : copy($tmp, $absPath);
        if (!$moved) {
            return ['ok' => false, 'status' => 500, 'error' => 'Unable to store uploaded media file.'];
        }

        return [
            'ok' => true,
            'media_type' => $mediaType,
            'mime_type' => $mime,
            'file_size' => $size,
            'width' => $w,
            'height' => $h,
            'processing_status' => $procStatus,
            'sha256' => hash_file('sha256', $absPath) ?: '',
            'storage_key' => 'social_media/' . $filename,
            'abs_path' => $absPath,
        ];
    }

    private function hasValidVideoMagicBytes(string $path, string $mime): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) { return false; }
        $head = fread($fh, 16) ?: '';
        fclose($fh);
        if ($mime === 'video/mp4') {
            return str_contains(substr($head, 4, 8), 'ftyp');
        }
        if ($mime === 'video/webm') {
            return str_starts_with($head, "\x1A\x45\xDF\xA3");
        }
        return false;
    }
}
