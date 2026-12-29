<?php
declare(strict_types=1);

namespace App\Auth;

use App\Support\Security;
use PDO;

/**
 * Manages secure random cookie/token sessions, device tracking, rotation, and revocation.
 */
final class SessionManager
{
    public const COOKIE_NAME = 'gp_session';

    public function __construct(private PDO $pdo)
    {
    }

    public function createSession(int $userId, bool $rememberDevice, array $ctx = []): array
    {
        $ip = (string)($ctx['ip'] ?? '127.0.0.1');
        $ua = (string)($ctx['user_agent'] ?? 'Unknown');
        $ipHash = Security::ipHash($ip);
        $uaInfo = self::parseUserAgent($ua);
        $fpHash = Security::sha256($ua . '|' . $ipHash);

        // Check if device already known for suspicious-login detection
        $stDev = $this->pdo->prepare("SELECT id FROM user_devices WHERE user_id = ? AND device_fingerprint_hash = ? LIMIT 1");
        $stDev->execute([$userId, $fpHash]);
        $deviceId = $stDev->fetchColumn();
        $isNewDevice = !$deviceId;

        if (!$deviceId) {
            $insDev = $this->pdo->prepare(
                "INSERT INTO user_devices (user_id, device_fingerprint_hash, device_type, browser, os, is_trusted, trusted_until)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $insDev->execute([
                $userId,
                $fpHash,
                $uaInfo['device_type'],
                $uaInfo['browser'],
                $uaInfo['os'],
                $rememberDevice ? 1 : 0,
                $rememberDevice ? gmdate('Y-m-d H:i:s', time() + 86400 * 30) : null,
            ]);
            $deviceId = (int)$this->pdo->lastInsertId();
        } else {
            $this->pdo->prepare("UPDATE user_devices SET last_seen_at = CURRENT_TIMESTAMP, is_trusted = MAX(is_trusted, ?) WHERE id = ?")
                ->execute([$rememberDevice ? 1 : 0, (int)$deviceId]);
            $deviceId = (int)$deviceId;
        }

        $rawToken = Security::randomToken(32);
        $tokenHash = Security::sha256($rawToken);
        $ttl = $rememberDevice ? (86400 * 30) : (86400 * 1);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttl);

        $insSess = $this->pdo->prepare(
            "INSERT INTO user_sessions (session_id_hash, user_id, device_id, ip_hash, approximate_location, user_agent, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $insSess->execute([
            $tokenHash,
            $userId,
            $deviceId,
            $ipHash,
            (string)($ctx['approx_location'] ?? 'Approximate region unavailable'),
            mb_substr($ua, 0, 512),
            $expiresAt,
        ]);

        if ($isNewDevice) {
            $this->logSecurityEvent($userId, 'new_device_login', 'info', $ipHash, $ua, [
                'device_type' => $uaInfo['device_type'],
                'browser' => $uaInfo['browser'],
                'os' => $uaInfo['os'],
            ]);
        }

        return [
            'raw_token' => $rawToken,
            'expires_at' => $expiresAt,
            'ttl' => $ttl,
            'is_new_device' => $isNewDevice,
        ];
    }

    public function validateSession(?string $rawToken): ?array
    {
        if (!$rawToken || strlen($rawToken) < 32) {
            return null;
        }
        $hash = Security::sha256($rawToken);
        $stmt = $this->pdo->prepare(
            "SELECT s.id AS session_id, s.user_id, s.expires_at, s.revoked_at, u.public_id, u.status, u.preferred_language,
                    p.display_name, p.username, p.identity_verified_badge
             FROM user_sessions s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN user_profiles p ON p.user_id = u.id
             WHERE s.session_id_hash = ? LIMIT 1"
        );
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        if (!$row || $row['revoked_at'] !== null) {
            return null;
        }
        if (strtotime($row['expires_at'] . ' UTC') <= time()) {
            return null;
        }
        if (in_array($row['status'], ['suspended', 'deleted'], true)) {
            return null;
        }
        $this->pdo->prepare("UPDATE user_sessions SET last_active_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$row['session_id']]);
        return $row;
    }

    public function rotateSession(string $rawToken): ?array
    {
        $session = $this->validateSession($rawToken);
        if (!$session) {
            return null;
        }
        $newRaw = Security::randomToken(32);
        $newHash = Security::sha256($newRaw);
        $this->pdo->prepare("UPDATE user_sessions SET session_id_hash = ?, last_active_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$newHash, (int)$session['session_id']]);
        return ['raw_token' => $newRaw, 'user_id' => (int)$session['user_id']];
    }

    public function revokeSession(string $rawToken): void
    {
        $hash = Security::sha256($rawToken);
        $this->pdo->prepare("UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE session_id_hash = ? AND revoked_at IS NULL")
            ->execute([$hash]);
    }

    public function revokeAllUserSessions(int $userId, ?int $exceptSessionId = null): void
    {
        if ($exceptSessionId !== null) {
            $this->pdo->prepare("UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE user_id = ? AND id != ? AND revoked_at IS NULL")
                ->execute([$userId, $exceptSessionId]);
            return;
        }
        $this->pdo->prepare("UPDATE user_sessions SET revoked_at = CURRENT_TIMESTAMP WHERE user_id = ? AND revoked_at IS NULL")
            ->execute([$userId]);
    }

    public function setCookie(string $rawToken, int $ttl): void
    {
        if (headers_sent()) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        setcookie(self::COOKIE_NAME, $rawToken, [
            'expires' => time() + $ttl,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public function clearCookie(): void
    {
        if (headers_sent()) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        setcookie(self::COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public function logSecurityEvent(?int $userId, string $eventType, string $severity, string $ipHash, string $ua, array $details = []): void
    {
        $this->pdo->prepare(
            "INSERT INTO security_events (user_id, event_type, severity, ip_hash, user_agent, details_json) VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$userId, $eventType, $severity, $ipHash, mb_substr($ua, 0, 512), json_encode($details, JSON_UNESCAPED_SLASHES)]);
    }

    public static function parseUserAgent(string $ua): array
    {
        $device = preg_match('/Mobile|Android|iPhone/i', $ua) ? 'mobile' : (preg_match('/iPad|Tablet/i', $ua) ? 'tablet' : 'desktop');
        $browser = 'Other';
        if (str_contains($ua, 'Edg/')) { $browser = 'Edge'; }
        elseif (str_contains($ua, 'Chrome/')) { $browser = 'Chrome'; }
        elseif (str_contains($ua, 'Firefox/')) { $browser = 'Firefox'; }
        elseif (str_contains($ua, 'Safari/')) { $browser = 'Safari'; }
        $os = 'Other';
        if (str_contains($ua, 'Windows')) { $os = 'Windows'; }
        elseif (str_contains($ua, 'Mac OS')) { $os = 'macOS'; }
        elseif (str_contains($ua, 'Android')) { $os = 'Android'; }
        elseif (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')) { $os = 'iOS'; }
        elseif (str_contains($ua, 'Linux')) { $os = 'Linux'; }
        return ['device_type' => $device, 'browser' => $browser, 'os' => $os];
    }
}
