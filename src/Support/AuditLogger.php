<?php
declare(strict_types=1);

namespace App\Support;

use PDO;

/**
 * Append-only audit logger for platform and Step 04 administrative/moderation actions.
 * Scrubs sensitive keys and never allows logging failures to corrupt primary transactions.
 */
final class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'password', 'password_hash', 'otp', 'otp_code', 'token', 'access_token',
        'refresh_token', 'secret', 'csrf_token', 'authorization', 'cookie',
    ];

    public function __construct(private PDO $pdo) {}

    public function record(
        ?int $actorUserId,
        string $actionType,
        string $targetEntityType,
        string|int $targetEntityId,
        array $metadata = [],
        string $correlationId = '',
        string $ip = '127.0.0.1'
    ): void {
        try {
            $safeMeta = $this->scrubMetadata($metadata);
            $json = json_encode($safeMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
            $this->pdo->prepare(
                'INSERT INTO platform_audit_logs (actor_user_id, action_type, target_entity_type, target_entity_id, metadata_json, correlation_id, ip_hash)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $actorUserId,
                mb_substr($actionType, 0, 100),
                mb_substr($targetEntityType, 0, 64),
                mb_substr((string)$targetEntityId, 0, 64),
                mb_substr($json, 0, 2000),
                mb_substr($correlationId, 0, 64),
                Security::ipHash($ip),
            ]);
        } catch (\Throwable $e) {
            // Never allow audit logging failure to compromise critical operations.
            ErrorHandler::logException($e, $correlationId, 'AuditLogger::record');
        }
    }

    public function listPaginated(int $limit = 50, int $offset = 0, ?string $actionType = null): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $sql = 'SELECT id, actor_user_id, action_type, target_entity_type, target_entity_id, metadata_json, correlation_id, created_at
                FROM platform_audit_logs';
        $params = [];
        if ($actionType !== null && trim($actionType) !== '') {
            $sql .= ' WHERE action_type = ?';
            $params[] = trim($actionType);
        }
        $sql .= ' ORDER BY id DESC LIMIT ? OFFSET ?';
        $st = $this->pdo->prepare($sql);
        $idx = 1;
        foreach ($params as $p) {
            $st->bindValue($idx++, $p, PDO::PARAM_STR);
        }
        $st->bindValue($idx++, $limit, PDO::PARAM_INT);
        $st->bindValue($idx, $offset, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function scrubMetadata(array $data): array
    {
        $clean = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string)$k);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $sk) {
                if (str_contains($lk, $sk)) {
                    $isSensitive = true;
                    break;
                }
            }
            if ($isSensitive) {
                continue;
            }
            if (is_array($v)) {
                $clean[$k] = $this->scrubMetadata($v);
            } elseif (is_scalar($v) || $v === null) {
                $clean[$k] = is_string($v) ? mb_substr($v, 0, 240) : $v;
            }
        }
        return $clean;
    }
}
