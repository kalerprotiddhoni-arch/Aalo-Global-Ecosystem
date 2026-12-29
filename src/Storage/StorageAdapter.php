<?php
declare(strict_types=1);

namespace App\Storage;

use App\Support\Security;
use PDO;

/**
 * Provider-independent object storage adapter supporting Local Private Storage
 * and S3-compatible Cloud Object Storage (AWS SigV4 via pure PHP curl).
 */
final class StorageAdapter
{
    public function __construct(private PDO $pdo)
    {
        $this->ensureDefaults();
    }

    public function getProviders(): array
    {
        $rows = $this->pdo->query("SELECT * FROM storage_providers ORDER BY id ASC")->fetchAll();
        foreach ($rows as &$r) {
            $r['has_credentials'] = !empty($r['access_key_encrypted']) && !empty($r['secret_key_encrypted']);
            unset($r['access_key_encrypted'], $r['secret_key_encrypted']);
        }
        return $rows;
    }

    public function getActiveDestination(): string
    {
        $row = $this->pdo->query(
            "SELECT provider_key FROM storage_providers WHERE is_enabled = 1 AND is_default = 1 AND last_test_status = 'passed' LIMIT 1"
        )->fetch();
        return $row ? (string)$row['provider_key'] : 'local';
    }

    public function saveS3Config(int $adminUserId, array $in): array
    {
        $endpoint = trim((string)($in['endpoint'] ?? ''));
        $region = trim((string)($in['region'] ?? 'us-east-1'));
        $bucket = trim((string)($in['bucket'] ?? ''));
        $accessKey = trim((string)($in['access_key'] ?? ''));
        $secretKey = trim((string)($in['secret_key'] ?? ''));
        $enable = !empty($in['is_enabled']) ? 1 : 0;
        $setDefault = !empty($in['is_default']) ? 1 : 0;

        if ($endpoint === '' || !filter_var($endpoint, FILTER_VALIDATE_URL) || $bucket === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Valid S3 endpoint URL and bucket name are required.'];
        }

        $cur = $this->pdo->prepare("SELECT * FROM storage_providers WHERE provider_key = 's3_compatible' LIMIT 1");
        $cur->execute();
        $existing = $cur->fetch() ?: [];

        $encAccess = $accessKey !== '' ? Security::encrypt($accessKey) : ($existing['access_key_encrypted'] ?? null);
        $encSecret = $secretKey !== '' ? Security::encrypt($secretKey) : ($existing['secret_key_encrypted'] ?? null);

        // Never switch default production destination before a successful connection test
        if ($setDefault === 1 && ($existing['last_test_status'] ?? 'not_tested') !== 'passed') {
            $setDefault = 0;
        }

        $this->pdo->prepare(
            "UPDATE storage_providers
             SET endpoint = ?, region = ?, bucket = ?, access_key_encrypted = ?, secret_key_encrypted = ?,
                 is_enabled = ?, is_default = ?, updated_at = CURRENT_TIMESTAMP
             WHERE provider_key = 's3_compatible'"
        )->execute([$endpoint, $region ?: 'us-east-1', $bucket, $encAccess, $encSecret, $enable, $setDefault]);

        $this->logAudit($adminUserId, 's3_config_updated', ['endpoint' => $endpoint, 'bucket' => $bucket, 'is_enabled' => $enable]);
        return ['ok' => true, 'status' => 200];
    }

    public function testS3Connection(int $adminUserId): array
    {
        $st = $this->pdo->prepare("SELECT * FROM storage_providers WHERE provider_key = 's3_compatible' LIMIT 1");
        $st->execute();
        $cfg = $st->fetch();
        if (!$cfg || empty($cfg['endpoint']) || empty($cfg['bucket']) || empty($cfg['access_key_encrypted']) || empty($cfg['secret_key_encrypted'])) {
            $this->recordTestResult('failed', 'S3 endpoint, bucket, and credentials must be configured first.');
            return ['ok' => false, 'status' => 422, 'error' => 'S3 configuration is incomplete.'];
        }

        $res = $this->s3Request($cfg, 'HEAD', '/', '', []);
        if ($res['ok']) {
            $this->recordTestResult('passed', 'Connection verified (HTTP ' . $res['code'] . ').');
            $this->logAudit($adminUserId, 's3_connection_test_passed', ['bucket' => $cfg['bucket']]);
            return ['ok' => true, 'status' => 200, 'message' => 'S3 connection test passed.'];
        }

        $this->recordTestResult('failed', $res['error'] ?? ('HTTP ' . $res['code']));
        $this->logAudit($adminUserId, 's3_connection_test_failed', ['error' => $res['error'] ?? 'failed']);
        return ['ok' => false, 'status' => 502, 'error' => 'S3 connection test failed: ' . ($res['error'] ?? 'HTTP ' . $res['code'])];
    }

    public function setDefaultProvider(int $adminUserId, string $providerKey): void
    {
        if (!in_array($providerKey, ['local', 's3_compatible'], true)) {
            throw new \RuntimeException('Invalid storage provider.', 422);
        }
        if ($providerKey === 's3_compatible') {
            $st = $this->pdo->prepare("SELECT last_test_status FROM storage_providers WHERE provider_key = 's3_compatible' LIMIT 1");
            $st->execute();
            if ((string)$st->fetchColumn() !== 'passed') {
                throw new \RuntimeException('S3 connection test must pass before setting S3 as default.', 422);
            }
        }
        $this->pdo->prepare('UPDATE storage_providers SET is_default = CASE WHEN provider_key = ? THEN 1 ELSE 0 END, is_enabled = CASE WHEN provider_key = ? THEN 1 ELSE is_enabled END, updated_at = CURRENT_TIMESTAMP')
            ->execute([$providerKey, $providerKey]);
        $this->logAudit($adminUserId, 'default_provider_changed', ['provider_key' => $providerKey]);
    }

    public function putObject(string $objectKey, string $bytes, string $mimeType, ?string $forceProvider = null): array
    {
        $provider = $forceProvider ?? $this->getActiveDestination();
        if ($provider === 's3_compatible') {
            $cfg = $this->pdo->query("SELECT * FROM storage_providers WHERE provider_key = 's3_compatible' LIMIT 1")->fetch();
            if ($cfg && !empty($cfg['access_key_encrypted'])) {
                $res = $this->s3Request($cfg, 'PUT', '/' . ltrim($objectKey, '/'), $bytes, ['Content-Type' => $mimeType]);
                if ($res['ok']) {
                    return ['ok' => true, 'provider' => 's3_compatible', 'object_key' => $objectKey];
                }
                // Safe fallback to local private storage if cloud fails
                $this->logAudit(null, 's3_upload_fallback_local', ['object_key' => $objectKey, 'error' => $res['error'] ?? '']);
            }
        }

        $abs = $this->localPath($objectKey);
        $dir = dirname($abs);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        if (file_put_contents($abs, $bytes) === false) {
            return ['ok' => false, 'error' => 'Failed to write local storage object.'];
        }
        return ['ok' => true, 'provider' => 'local', 'object_key' => $objectKey];
    }

    public function getObjectBytes(string $provider, string $objectKey): ?string
    {
        if ($provider === 's3_compatible') {
            $cfg = $this->pdo->query("SELECT * FROM storage_providers WHERE provider_key = 's3_compatible' LIMIT 1")->fetch();
            if ($cfg && !empty($cfg['access_key_encrypted'])) {
                $res = $this->s3Request($cfg, 'GET', '/' . ltrim($objectKey, '/'), '', []);
                if ($res['ok']) {
                    return $res['body'];
                }
            }
        }
        $abs = $this->localPath($objectKey);
        return file_exists($abs) ? (file_get_contents($abs) ?: null) : null;
    }

    public function deleteObject(string $provider, string $objectKey): bool
    {
        if ($provider === 's3_compatible') {
            $cfg = $this->pdo->query("SELECT * FROM storage_providers WHERE provider_key = 's3_compatible' LIMIT 1")->fetch();
            if ($cfg && !empty($cfg['access_key_encrypted'])) {
                $res = $this->s3Request($cfg, 'DELETE', '/' . ltrim($objectKey, '/'), '', []);
                return $res['ok'];
            }
        }
        $abs = $this->localPath($objectKey);
        return file_exists($abs) ? @unlink($abs) : true;
    }

    public function getHealthStats(): array
    {
        $total = (int)$this->pdo->query("SELECT COUNT(*) FROM media_objects")->fetchColumn();
        $bytes = (int)$this->pdo->query("SELECT COALESCE(SUM(original_size), 0) FROM media_objects")->fetchColumn();
        $failedJobs = (int)$this->pdo->query("SELECT COUNT(*) FROM media_processing_jobs WHERE status IN ('failed','dead_letter')")->fetchColumn();
        $errors = $this->pdo->query("SELECT event_type, details_json, created_at FROM storage_audit_events ORDER BY id DESC LIMIT 10")->fetchAll();
        return [
            'active_destination' => $this->getActiveDestination(),
            'total_objects' => $total,
            'total_bytes' => $bytes,
            'failed_jobs' => $failedJobs,
            'recent_events' => $errors,
        ];
    }

    private function localPath(string $objectKey): string
    {
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $objectKey), '/');
        return dirname(__DIR__, 2) . '/storage/media_objects/' . $clean;
    }

    private function ensureDefaults(): void
    {
        $this->pdo->exec("INSERT OR IGNORE INTO storage_providers (provider_key, display_name, is_enabled, is_default, last_test_status) VALUES ('local', 'Local Private Storage', 1, 1, 'passed')");
        $this->pdo->exec("INSERT OR IGNORE INTO storage_providers (provider_key, display_name, is_enabled, is_default, last_test_status) VALUES ('s3_compatible', 'S3-Compatible Object Storage', 0, 0, 'not_tested')");
    }

    private function recordTestResult(string $status, string $msg): void
    {
        $this->pdo->prepare(
            "UPDATE storage_providers SET last_test_status = ?, last_test_message = ?, last_tested_at = CURRENT_TIMESTAMP WHERE provider_key = 's3_compatible'"
        )->execute([$status, mb_substr($msg, 0, 500)]);
    }

    private function logAudit(?int $adminId, string $type, array $details): void
    {
        $this->pdo->prepare("INSERT INTO storage_audit_events (admin_user_id, event_type, details_json) VALUES (?, ?, ?)")
            ->execute([$adminId, $type, json_encode($details, JSON_UNESCAPED_SLASHES)]);
    }

    private function s3Request(array $cfg, string $method, string $path, string $body, array $extraHeaders): array
    {
        $endpoint = rtrim((string)$cfg['endpoint'], '/');
        $bucket = (string)$cfg['bucket'];
        $region = (string)($cfg['region'] ?: 'us-east-1');
        $accessKey = Security::decrypt((string)$cfg['access_key_encrypted']);
        $secretKey = Security::decrypt((string)$cfg['secret_key_encrypted']);

        $urlParts = parse_url($endpoint);
        $host = (string)($urlParts['host'] ?? '');
        if (!empty($urlParts['port'])) { $host .= ':' . $urlParts['port']; }
        $canonicalUri = '/' . rawurlencode($bucket) . '/' . ltrim($path, '/');
        if ($path === '/') { $canonicalUri = '/' . rawurlencode($bucket); }

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = hash('sha256', $body);

        $headers = array_merge([
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ], array_change_key_case($extraHeaders, CASE_LOWER));
        ksort($headers);

        $canonHeaders = '';
        $signedList = [];
        foreach ($headers as $k => $v) {
            $canonHeaders .= $k . ':' . trim((string)$v) . "\n";
            $signedList[] = $k;
        }
        $signedHeaders = implode(';', $signedList);
        $canonReq = "{$method}\n{$canonicalUri}\n\n{$canonHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $scope = "{$dateStamp}/{$region}/s3/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonReq);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $secretKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $sig = hash_hmac('sha256', $stringToSign, $kSigning);

        $curlHeaders = [];
        foreach ($headers as $k => $v) {
            $curlHeaders[] = "{$k}: {$v}";
        }
        $curlHeaders[] = "Authorization: AWS4-HMAC-SHA256 Credential={$accessKey}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$sig}";

        $ch = curl_init($endpoint . $canonicalUri);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY => ($method === 'HEAD'),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $respBody = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($respBody === false || $code === 0 || $code >= 400) {
            return ['ok' => false, 'code' => $code, 'error' => $err ?: "HTTP {$code}"];
        }
        return ['ok' => true, 'code' => $code, 'body' => (string)$respBody];
    }
}
