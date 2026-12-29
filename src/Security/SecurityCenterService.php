<?php
declare(strict_types=1);

namespace App\Security;

use App\Auth\SessionManager;
use App\Support\Security;
use App\Support\Validator;
use PDO;

/**
 * Manages TOTP 2FA, hashed one-time recovery codes, WebAuthn Passkeys,
 * password changes, and recent security activity.
 */
final class SecurityCenterService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(private PDO $pdo, private SessionManager $sessions)
    {
    }

    public function getDashboard(int $userId): array
    {
        $tf = $this->pdo->prepare("SELECT method, is_enabled, enabled_at FROM user_two_factor WHERE user_id = ? LIMIT 1");
        $tf->execute([$userId]);
        $twoFactor = $tf->fetch() ?: ['method' => 'totp', 'is_enabled' => 0, 'enabled_at' => null];

        $rc = $this->pdo->prepare("SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used_at IS NULL");
        $rc->execute([$userId]);
        $unusedRecoveryCount = (int)$rc->fetchColumn();

        $pk = $this->pdo->prepare("SELECT id, credential_id, label, last_used_at, created_at FROM user_passkeys WHERE user_id = ? ORDER BY id DESC");
        $pk->execute([$userId]);
        $passkeys = $pk->fetchAll();

        $ev = $this->pdo->prepare("SELECT event_type, severity, user_agent, created_at FROM security_events WHERE user_id = ? ORDER BY id DESC LIMIT 15");
        $ev->execute([$userId]);
        $events = $ev->fetchAll();

        $isProtected = ((int)$twoFactor['is_enabled'] === 1) || (count($passkeys) > 0);

        return [
            'account_security_protected' => $isProtected,
            'two_factor' => [
                'enabled' => (int)$twoFactor['is_enabled'] === 1,
                'method' => $twoFactor['method'],
                'enabled_at' => $twoFactor['enabled_at'],
                'unused_recovery_codes' => $unusedRecoveryCount,
            ],
            'passkeys' => $passkeys,
            'recent_events' => $events,
        ];
    }

    public function startTotpSetup(int $userId, string $accountLabel): array
    {
        $secret = $this->generateBase32Secret(20);
        $enc = Security::encrypt($secret);

        $this->pdo->prepare(
            "INSERT INTO user_two_factor (user_id, method, secret_encrypted, is_enabled)
             VALUES (?, 'totp', ?, 0)
             ON CONFLICT(user_id) DO UPDATE SET secret_encrypted = excluded.secret_encrypted, is_enabled = 0, updated_at = CURRENT_TIMESTAMP"
        )->execute([$userId, $enc]);

        $issuer = rawurlencode('GlobalEcosystem');
        $label = rawurlencode($accountLabel);
        $uri = "otpauth://totp/{$issuer}:{$label}?secret={$secret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30";

        return ['ok' => true, 'secret' => $secret, 'otpauth_uri' => $uri];
    }

    public function enableTotp(int $userId, string $code, array $ctx = []): array
    {
        $st = $this->pdo->prepare("SELECT secret_encrypted, is_enabled FROM user_two_factor WHERE user_id = ? LIMIT 1");
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row) {
            return ['ok' => false, 'status' => 400, 'error' => 'Please start 2FA setup first.'];
        }
        $secret = Security::decrypt($row['secret_encrypted']);
        if (!self::verifyTotpCode($secret, trim($code))) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid authenticator code. Please check your device time and try again.'];
        }

        $plainCodes = [];
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE user_two_factor SET is_enabled = 1, enabled_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?")
                ->execute([$userId]);
            $this->pdo->prepare("DELETE FROM user_recovery_codes WHERE user_id = ?")->execute([$userId]);

            $insCode = $this->pdo->prepare("INSERT INTO user_recovery_codes (user_id, code_hash) VALUES (?, ?)");
            for ($i = 0; $i < 8; $i++) {
                $raw = strtoupper(bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2)));
                $plainCodes[] = $raw;
                $insCode->execute([$userId, Security::sha256($raw)]);
            }

            $this->notifySecurityChange($userId, '2fa_enabled', 'Two-factor authentication (TOTP) was enabled on your account.', $ctx);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'recovery_codes' => $plainCodes];
    }

    public function disableTotp(int $userId, string $currentPassword, array $ctx = []): array
    {
        if (!$this->verifyUserPassword($userId, $currentPassword)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Re-authentication failed. Please enter your current password.'];
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE user_two_factor SET is_enabled = 0, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?")
                ->execute([$userId]);
            $this->pdo->prepare("DELETE FROM user_recovery_codes WHERE user_id = ?")->execute([$userId]);
            $this->notifySecurityChange($userId, '2fa_disabled', 'Two-factor authentication was disabled on your account.', $ctx);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200];
    }

    public function verifyLoginSecondFactor(int $userId, string $code): bool
    {
        $code = trim($code);
        if ($code === '') {
            return false;
        }
        $st = $this->pdo->prepare("SELECT secret_encrypted, is_enabled FROM user_two_factor WHERE user_id = ? AND is_enabled = 1 LIMIT 1");
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row) {
            return true;
        }
        $secret = Security::decrypt($row['secret_encrypted']);
        if (preg_match('/^\d{6}$/', $code) === 1 && self::verifyTotpCode($secret, $code)) {
            return true;
        }

        // Check one-time recovery codes (stored hashed)
        $norm = strtoupper($code);
        $hash = Security::sha256($norm);
        $rc = $this->pdo->prepare("SELECT id FROM user_recovery_codes WHERE user_id = ? AND code_hash = ? AND used_at IS NULL LIMIT 1");
        $rc->execute([$userId, $hash]);
        $rcId = $rc->fetchColumn();
        if ($rcId) {
            $this->pdo->prepare("UPDATE user_recovery_codes SET used_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$rcId]);
            return true;
        }
        return false;
    }

    public function registerPasskey(int $userId, array $in, array $ctx = []): array
    {
        $credId = trim((string)($in['credential_id'] ?? ''));
        $pubKey = trim((string)($in['public_key'] ?? ''));
        $label = mb_substr(trim((string)($in['label'] ?? 'Passkey')), 0, 80);
        if ($label === '') {
            $label = 'Passkey';
        }
        if ($credId === '' || $pubKey === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'Passkey credential ID and public key are required.'];
        }

        $dup = $this->pdo->prepare("SELECT id FROM user_passkeys WHERE credential_id = ? LIMIT 1");
        $dup->execute([$credId]);
        if ($dup->fetch()) {
            return ['ok' => false, 'status' => 409, 'error' => 'This passkey is already registered.'];
        }

        $this->pdo->prepare(
            "INSERT INTO user_passkeys (user_id, credential_id, public_key_pem, label) VALUES (?, ?, ?, ?)"
        )->execute([$userId, $credId, $pubKey, $label]);
        $passkeyId = (int)$this->pdo->lastInsertId();

        $this->notifySecurityChange($userId, 'passkey_registered', "A new passkey ({$label}) was registered.", $ctx);
        return ['ok' => true, 'status' => 201, 'passkey_id' => $passkeyId];
    }

    public function removePasskey(int $userId, int $passkeyId, string $currentPassword, array $ctx = []): array
    {
        if (!$this->verifyUserPassword($userId, $currentPassword)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Re-authentication failed. Please enter your current password.'];
        }
        $st = $this->pdo->prepare("DELETE FROM user_passkeys WHERE id = ? AND user_id = ?");
        $st->execute([$passkeyId, $userId]);
        if ($st->rowCount() === 0) {
            return ['ok' => false, 'status' => 404, 'error' => 'Passkey not found.'];
        }
        $this->notifySecurityChange($userId, 'passkey_removed', 'A passkey was removed from your account.', $ctx);
        return ['ok' => true, 'status' => 200];
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword, string $confirmPassword, ?int $currentSessionId = null, array $ctx = []): array
    {
        if (!$this->verifyUserPassword($userId, $currentPassword)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Current password is incorrect.'];
        }
        if ($msg = Validator::validatePassword($newPassword)) {
            return ['ok' => false, 'status' => 422, 'error' => $msg];
        }
        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'status' => 422, 'error' => 'New passwords do not match.'];
        }

        $hist = $this->pdo->prepare("SELECT password_hash FROM user_password_history WHERE user_id = ? ORDER BY id DESC LIMIT 5");
        $hist->execute([$userId]);
        foreach ($hist->fetchAll(PDO::FETCH_COLUMN) as $oldHash) {
            if (Security::verifyPassword($newPassword, $oldHash)) {
                return ['ok' => false, 'status' => 422, 'error' => 'Please choose a password you have not used recently.'];
            }
        }

        $newHash = Security::hashPassword($newPassword);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$newHash, $userId]);
            $this->pdo->prepare("INSERT INTO user_password_history (user_id, password_hash) VALUES (?, ?)")->execute([$userId, $newHash]);
            $this->sessions->revokeAllUserSessions($userId, $currentSessionId);
            $this->notifySecurityChange($userId, 'password_changed', 'Your account password was changed.', $ctx);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'status' => 200];
    }

    public static function generateTotpCode(string $base32Secret, ?int $timestamp = null): string
    {
        $ts = $timestamp ?? time();
        $counter = intdiv($ts, 30);
        $key = self::base32Decode($base32Secret);
        $binCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binCounter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $truncated = (
            ((ord($hash[$offset]) & 0x7f) << 24) |
            ((ord($hash[$offset + 1]) & 0xff) << 16) |
            ((ord($hash[$offset + 2]) & 0xff) << 8) |
            (ord($hash[$offset + 3]) & 0xff)
        );
        return str_pad((string)($truncated % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function verifyTotpCode(string $base32Secret, string $code): bool
    {
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }
        $now = time();
        foreach ([-30, 0, 30] as $offset) {
            if (hash_equals(self::generateTotpCode($base32Secret, $now + $offset), $code)) {
                return true;
            }
        }
        return false;
    }

    private function verifyUserPassword(int $userId, string $password): bool
    {
        $st = $this->pdo->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
        $st->execute([$userId]);
        $hash = (string)$st->fetchColumn();
        return $hash !== '' && Security::verifyPassword($password, $hash);
    }

    private function notifySecurityChange(int $userId, string $eventType, string $message, array $ctx): void
    {
        $this->sessions->logSecurityEvent(
            $userId,
            $eventType,
            'info',
            Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1')),
            (string)($ctx['user_agent'] ?? '')
        );
        $this->pdo->prepare(
            "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'security', 'Security Alert', ?, '/settings/security')"
        )->execute([$userId, $message]);
    }

    private function generateBase32Secret(int $bytes = 20): string
    {
        $raw = random_bytes($bytes);
        $out = '';
        $buf = 0;
        $bits = 0;
        for ($i = 0, $len = strlen($raw); $i < $len; $i++) {
            $buf = ($buf << 8) | ord($raw[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $out .= self::BASE32_ALPHABET[($buf >> $bits) & 31];
            }
        }
        if ($bits > 0) {
            $out .= self::BASE32_ALPHABET[($buf << (5 - $bits)) & 31];
        }
        return $out;
    }

    private static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buf = 0;
        $bits = 0;
        $out = '';
        for ($i = 0, $len = strlen($secret); $i < $len; $i++) {
            $val = strpos(self::BASE32_ALPHABET, $secret[$i]);
            if ($val === false) { continue; }
            $buf = ($buf << 5) | $val;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buf >> $bits) & 0xff);
            }
        }
        return $out;
    }
}
