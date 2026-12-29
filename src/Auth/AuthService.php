<?php
declare(strict_types=1);

namespace App\Auth;

use App\Support\Outbox;
use App\Support\RateLimiter;
use App\Support\Security;
use App\Support\Validator;
use PDO;

/**
 * Handles account registration, authentication, password recovery, and contact verification.
 */
final class AuthService
{
    public function __construct(
        private PDO $pdo,
        private SessionManager $sessions,
        private RateLimiter $limiter,
        private Outbox $outbox
    ) {
    }

    public function register(array $in, array $ctx = []): array
    {
        $ipHash = Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1'));
        if (!$this->limiter->allow("reg:{$ipHash}", 10, 600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Too many registration attempts. Please try again later.'];
        }

        $fullName = trim((string)($in['full_name'] ?? ''));
        $email = Validator::normalizeEmail($in['email'] ?? null);
        $phone = Validator::normalizePhone($in['phone'] ?? null);
        $password = (string)($in['password'] ?? '');
        $confirm = (string)($in['confirm_password'] ?? '');
        $dob = trim((string)($in['date_of_birth'] ?? ''));
        $terms = !empty($in['terms_accepted']);
        $privacy = !empty($in['privacy_accepted']);

        $errors = [];
        if ($msg = Validator::validateFullName($fullName)) { $errors['full_name'] = $msg; }
        if ($email === null && $phone === null) {
            $errors['contact'] = 'Please provide at least an email address or a phone number.';
        }
        if ($email !== null && !Validator::isValidEmail($email)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($phone !== null && !Validator::isValidE164($phone)) {
            $errors['phone'] = 'Phone number must be in valid international format (e.g. +14155552671).';
        }
        if ($msg = Validator::validatePassword($password)) { $errors['password'] = $msg; }
        if ($password !== $confirm) { $errors['confirm_password'] = 'Passwords do not match.'; }
        if ($msg = Validator::validateDob($dob, 13)) { $errors['date_of_birth'] = $msg; }
        if (!$terms || !$privacy) {
            $errors['consent'] = 'You must accept the Terms of Service and Privacy Policy.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'status' => 422, 'error' => reset($errors), 'errors' => $errors];
        }

        // Prevent duplicate registrations without leaking which contact already exists
        $dupCheck = $this->pdo->prepare("SELECT id FROM user_contacts WHERE contact_value IN (?, ?) LIMIT 1");
        $dupCheck->execute([$email ?? '__none__', $phone ?? '__none__']);
        if ($dupCheck->fetch()) {
            return [
                'ok' => false,
                'status' => 409,
                'error' => 'Unable to complete registration with the provided contact details. If you already have an account, please sign in or use account recovery.',
            ];
        }

        $now = gmdate('Y-m-d H:i:s');
        $passwordHash = Security::hashPassword($password);
        $publicId = Security::uuidV4();

        $this->pdo->beginTransaction();
        try {
            $insUser = $this->pdo->prepare(
                "INSERT INTO users (public_id, status, account_type, password_hash, terms_accepted_at, privacy_accepted_at)
                 VALUES (?, 'pending_verification', 'personal', ?, ?, ?)"
            );
            $insUser->execute([$publicId, $passwordHash, $now, $now]);
            $userId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare("INSERT INTO user_profiles (user_id, display_name, date_of_birth) VALUES (?, ?, ?)")
                ->execute([$userId, $fullName, $dob]);
            $this->pdo->prepare("INSERT INTO user_privacy_settings (user_id) VALUES (?)")->execute([$userId]);
            $this->pdo->prepare("INSERT INTO user_notification_settings (user_id) VALUES (?)")->execute([$userId]);
            $this->pdo->prepare("INSERT INTO user_password_history (user_id, password_hash) VALUES (?, ?)")
                ->execute([$userId, $passwordHash]);

            $primaryChannel = $email !== null ? 'email' : 'phone';
            if ($email !== null) {
                $this->createContactAndChallenge($userId, 'email', $email, true);
            }
            if ($phone !== null) {
                $this->createContactAndChallenge($userId, 'phone', $phone, $email === null);
            }

            $this->pdo->commit();
            $sess = $this->sessions->createSession($userId, false, $ctx);
            $this->sessions->setCookie($sess['raw_token'], $sess['ttl']);

            return [
                'ok' => true,
                'status' => 201,
                'user_id' => $userId,
                'public_id' => $publicId,
                'account_status' => 'pending_verification',
                'next_route' => $primaryChannel === 'email' ? '/verify-email' : '/verify-phone',
                'session_token' => $sess['raw_token'],
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function login(array $in, array $ctx = []): array
    {
        $identifierRaw = trim((string)($in['identifier'] ?? ''));
        $password = (string)($in['password'] ?? '');
        $remember = !empty($in['remember_device']);
        $ip = (string)($ctx['ip'] ?? '127.0.0.1');
        $ipHash = Security::ipHash($ip);

        if (!$this->limiter->allow("login:{$ipHash}", 15, 300)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Too many sign-in attempts. Please wait a few minutes.'];
        }

        $normalized = str_contains($identifierRaw, '@')
            ? (Validator::normalizeEmail($identifierRaw) ?? '')
            : (Validator::normalizePhone($identifierRaw) ?? '');

        if ($normalized === '' || $password === '') {
            return ['ok' => false, 'status' => 401, 'error' => 'Invalid credentials.'];
        }

        $stmt = $this->pdo->prepare(
            "SELECT u.id, u.public_id, u.status, u.password_hash, u.preferred_language
             FROM user_contacts c
             JOIN users u ON u.id = c.user_id
             WHERE c.contact_value = ? LIMIT 1"
        );
        $stmt->execute([$normalized]);
        $user = $stmt->fetch();

        if (!$user || !Security::verifyPassword($password, $user['password_hash'])) {
            $this->sessions->logSecurityEvent($user ? (int)$user['id'] : null, 'failed_login', 'warning', $ipHash, (string)($ctx['user_agent'] ?? ''));
            return ['ok' => false, 'status' => 401, 'error' => 'Invalid credentials.'];
        }

        if (in_array($user['status'], ['suspended', 'deleted', 'deletion_pending'], true)) {
            return ['ok' => false, 'status' => 403, 'error' => 'This account is currently unavailable. Please contact support or use account recovery.'];
        }

        $userId = (int)$user['id'];
        $tfSt = $this->pdo->prepare("SELECT secret_encrypted FROM user_two_factor WHERE user_id = ? AND is_enabled = 1 LIMIT 1");
        $tfSt->execute([$userId]);
        $tfRow = $tfSt->fetch();
        if ($tfRow) {
            $twoFaCode = trim((string)($in['two_factor_code'] ?? ''));
            if ($twoFaCode === '') {
                return ['ok' => false, 'status' => 403, 'requires_2fa' => true, 'error' => 'Two-factor authentication code is required.'];
            }
            $secCenter = new \App\Security\SecurityCenterService($this->pdo, $this->sessions);
            if (!$secCenter->verifyLoginSecondFactor($userId, $twoFaCode)) {
                $this->sessions->logSecurityEvent($userId, 'failed_2fa_login', 'warning', $ipHash, (string)($ctx['user_agent'] ?? ''));
                return ['ok' => false, 'status' => 401, 'requires_2fa' => true, 'error' => 'Invalid two-factor authentication code.'];
            }
        }

        if ($user['status'] === 'deactivated') {
            $this->pdo->prepare("UPDATE users SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$userId]);
        }

        $this->pdo->prepare("UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$userId]);
        $sess = $this->sessions->createSession($userId, $remember, $ctx);
        $this->sessions->setCookie($sess['raw_token'], $sess['ttl']);

        $nextRoute = $user['status'] === 'pending_verification' ? '/verify-email' : '/feed';
        return [
            'ok' => true,
            'status' => 200,
            'user_id' => $userId,
            'public_id' => $user['public_id'],
            'account_status' => $user['status'],
            'next_route' => $nextRoute,
            'session_token' => $sess['raw_token'],
        ];
    }

    public function verifyContactOtp(int $userId, string $type, string $otp): array
    {
        if (!in_array($type, ['email', 'phone'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid contact type.'];
        }
        $otp = trim($otp);
        if (!preg_match('/^\d{6}$/', $otp)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Verification code must be 6 digits.'];
        }

        $stmt = $this->pdo->prepare(
            "SELECT * FROM contact_verifications WHERE user_id = ? AND contact_type = ? AND status = 'pending' ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$userId, $type]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['ok' => false, 'status' => 404, 'error' => 'No active verification code found. Please request a new code.'];
        }
        if (strtotime($row['expires_at'] . ' UTC') < time()) {
            $this->pdo->prepare("UPDATE contact_verifications SET status = 'expired' WHERE id = ?")->execute([(int)$row['id']]);
            $this->pdo->prepare("UPDATE user_contacts SET verification_status = 'expired' WHERE id = ?")->execute([(int)$row['contact_id']]);
            return ['ok' => false, 'status' => 410, 'error' => 'Verification code has expired. Please request a new code.'];
        }
        if ((int)$row['attempts'] >= (int)$row['max_attempts']) {
            $this->pdo->prepare("UPDATE contact_verifications SET status = 'failed' WHERE id = ?")->execute([(int)$row['id']]);
            $this->pdo->prepare("UPDATE user_contacts SET verification_status = 'failed' WHERE id = ?")->execute([(int)$row['contact_id']]);
            return ['ok' => false, 'status' => 429, 'error' => 'Too many incorrect attempts. Please request a new code.'];
        }

        if (!password_verify($otp, $row['otp_hash'])) {
            $this->pdo->prepare("UPDATE contact_verifications SET attempts = attempts + 1 WHERE id = ?")->execute([(int)$row['id']]);
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid verification code.'];
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE contact_verifications SET status = 'verified', verified_at = ? WHERE id = ?")
                ->execute([$now, (int)$row['id']]);
            $this->pdo->prepare("UPDATE user_contacts SET verification_status = 'verified', verified_at = ?, updated_at = ? WHERE id = ?")
                ->execute([$now, $now, (int)$row['contact_id']]);

            $col = $type === 'email' ? 'email_verified_at' : 'phone_verified_at';
            $this->pdo->prepare(
                "UPDATE users SET {$col} = ?, status = CASE WHEN status = 'pending_verification' THEN 'active' ELSE status END, updated_at = ? WHERE id = ?"
            )->execute([$now, $now, $userId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'verified' => true, 'next_route' => '/onboarding/profile'];
    }

    public function resendContactOtp(int $userId, string $type, ?string $newContactValue = null): array
    {
        if (!in_array($type, ['email', 'phone'], true)) {
            return ['ok' => false, 'status' => 400, 'error' => 'Invalid contact type.'];
        }
        if (!$this->limiter->allow("otp_resend:{$userId}:{$type}", 5, 600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Too many code requests. Please wait before trying again.'];
        }

        $latest = $this->pdo->prepare("SELECT resend_available_at FROM contact_verifications WHERE user_id = ? AND contact_type = ? ORDER BY id DESC LIMIT 1");
        $latest->execute([$userId, $type]);
        $prev = $latest->fetch();
        if ($prev && strtotime($prev['resend_available_at'] . ' UTC') > time()) {
            return ['ok' => false, 'status' => 429, 'error' => 'Please wait 60 seconds before requesting another code.'];
        }

        if ($newContactValue !== null) {
            $normalized = $type === 'email' ? Validator::normalizeEmail($newContactValue) : Validator::normalizePhone($newContactValue);
            $valid = $normalized !== null && ($type === 'email' ? Validator::isValidEmail($normalized) : Validator::isValidE164($normalized));
            if (!$valid) {
                return ['ok' => false, 'status' => 422, 'error' => "Please enter a valid {$type}."];
            }
            $dup = $this->pdo->prepare("SELECT id FROM user_contacts WHERE contact_value = ? AND user_id != ?");
            $dup->execute([$normalized, $userId]);
            if ($dup->fetch()) {
                return ['ok' => false, 'status' => 409, 'error' => 'Unable to update to that contact detail.'];
            }
            $this->pdo->prepare("DELETE FROM user_contacts WHERE user_id = ? AND contact_type = ?")->execute([$userId, $type]);
            $this->createContactAndChallenge($userId, $type, $normalized, true);
            return ['ok' => true, 'status' => 200, 'message' => 'Verification code sent.'];
        }

        $cStmt = $this->pdo->prepare("SELECT id, contact_value FROM user_contacts WHERE user_id = ? AND contact_type = ? LIMIT 1");
        $cStmt->execute([$userId, $type]);
        $contact = $cStmt->fetch();
        if (!$contact) {
            return ['ok' => false, 'status' => 404, 'error' => "No {$type} is attached to this account."];
        }

        $this->pdo->prepare("UPDATE contact_verifications SET status = 'expired' WHERE user_id = ? AND contact_type = ? AND status = 'pending'")
            ->execute([$userId, $type]);
        $this->issueOtpForContact($userId, (int)$contact['id'], $type, $contact['contact_value']);
        return ['ok' => true, 'status' => 200, 'message' => 'Verification code sent.'];
    }

    public function forgotPassword(string $identifier, array $ctx = []): array
    {
        $ipHash = Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1'));
        if (!$this->limiter->allow("forgot:{$ipHash}", 5, 600)) {
            return ['ok' => false, 'status' => 429, 'error' => 'Too many recovery requests. Please wait.'];
        }

        $normalized = str_contains($identifier, '@')
            ? (Validator::normalizeEmail($identifier) ?? '')
            : (Validator::normalizePhone($identifier) ?? '');

        if ($normalized !== '') {
            $stmt = $this->pdo->prepare("SELECT user_id, contact_type FROM user_contacts WHERE contact_value = ? LIMIT 1");
            $stmt->execute([$normalized]);
            $row = $stmt->fetch();
            if ($row) {
                $rawToken = Security::randomToken(24);
                $this->pdo->prepare(
                    "INSERT INTO account_recovery_requests (user_id, contact_hint_hash, method, token_hash, status, expires_at)
                     VALUES (?, ?, ?, ?, 'pending', ?)"
                )->execute([
                    (int)$row['user_id'],
                    Security::sha256($normalized),
                    $row['contact_type'],
                    Security::sha256($rawToken),
                    gmdate('Y-m-d H:i:s', time() + 900),
                ]);
                $this->outbox->sendRecoveryLink($row['contact_type'], $normalized, $rawToken);
            }
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'If an account matches that contact, password recovery instructions have been sent.',
        ];
    }

    public function resetPassword(string $token, string $newPassword, string $confirmPassword, array $ctx = []): array
    {
        if ($msg = Validator::validatePassword($newPassword)) {
            return ['ok' => false, 'status' => 422, 'error' => $msg];
        }
        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'status' => 422, 'error' => 'Passwords do not match.'];
        }

        $hash = Security::sha256(trim($token));
        $stmt = $this->pdo->prepare("SELECT * FROM account_recovery_requests WHERE token_hash = ? AND status = 'pending' LIMIT 1");
        $stmt->execute([$hash]);
        $req = $stmt->fetch();

        if (!$req || !$req['user_id'] || strtotime($req['expires_at'] . ' UTC') < time()) {
            return ['ok' => false, 'status' => 400, 'error' => 'This recovery link is invalid or has expired.'];
        }

        $userId = (int)$req['user_id'];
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
            $this->pdo->prepare("UPDATE account_recovery_requests SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$req['id']]);
            $this->sessions->revokeAllUserSessions($userId);
            $this->sessions->logSecurityEvent($userId, 'password_reset', 'info', Security::ipHash((string)($ctx['ip'] ?? '127.0.0.1')), (string)($ctx['user_agent'] ?? ''));
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Password updated successfully. Please sign in with your new password.'];
    }

    private function createContactAndChallenge(int $userId, string $type, string $value, bool $isPrimary): void
    {
        $this->pdo->prepare(
            "INSERT INTO user_contacts (user_id, contact_type, contact_value, is_primary, verification_status)
             VALUES (?, ?, ?, ?, 'pending')"
        )->execute([$userId, $type, $value, $isPrimary ? 1 : 0]);
        $contactId = (int)$this->pdo->lastInsertId();
        $this->issueOtpForContact($userId, $contactId, $type, $value);
    }

    private function issueOtpForContact(int $userId, int $contactId, string $type, string $value): void
    {
        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);
        $now = time();
        $this->pdo->prepare(
            "INSERT INTO contact_verifications (user_id, contact_id, contact_type, contact_value, otp_hash, status, expires_at, resend_available_at)
             VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)"
        )->execute([
            $userId,
            $contactId,
            $type,
            $value,
            $otpHash,
            gmdate('Y-m-d H:i:s', $now + 600),
            gmdate('Y-m-d H:i:s', $now + 60),
        ]);
        $this->outbox->sendOtp($type, $value, $otp, 'contact_verification');
    }
}
