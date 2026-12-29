<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Connection.php';
require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Support/RateLimiter.php';
require_once dirname(__DIR__) . '/src/Support/Validator.php';
require_once dirname(__DIR__) . '/src/Support/Outbox.php';
require_once dirname(__DIR__) . '/src/Auth/SessionManager.php';
require_once dirname(__DIR__) . '/src/Auth/AuthService.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Support\Outbox;
use App\Support\RateLimiter;

$testDb = sys_get_temp_dir() . '/gp_step3_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$pass = 0;
$fail = 0;

$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) {
        $pass++;
        echo "[PASS] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}\n";
    }
};

try {
    $pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => $testDb]);
    (new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

    $captured = [];
    $outbox = new Outbox();
    $outbox->setTestObserver(static function (string $channel, string $dest, string $secret, string $purpose) use (&$captured): void {
        $captured[] = compact('channel', 'dest', 'secret', 'purpose');
    });

    $sessions = new SessionManager($pdo);
    $limiter = new RateLimiter($pdo);
    $auth = new AuthService($pdo, $sessions, $limiter, $outbox);
    $ctx = ['ip' => '203.0.113.10', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0'];

    // 1. Validation failures
    $rBadEmail = $auth->register([
        'full_name' => 'Test User', 'email' => 'not-an-email',
        'password' => 'StrongPassphrase99!', 'confirm_password' => 'StrongPassphrase99!',
        'date_of_birth' => '1998-05-10', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $assert(!$rBadEmail['ok'] && $rBadEmail['status'] === 422, 'Invalid email rejected (422)');

    $rBadPhone = $auth->register([
        'full_name' => 'Test User', 'phone' => '0170000',
        'password' => 'StrongPassphrase99!', 'confirm_password' => 'StrongPassphrase99!',
        'date_of_birth' => '1998-05-10', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $assert(!$rBadPhone['ok'] && $rBadPhone['status'] === 422, 'Invalid non-E.164 phone rejected (422)');

    $rWeakPw = $auth->register([
        'full_name' => 'Test User', 'email' => 'weak@example.com',
        'password' => 'short123', 'confirm_password' => 'short123',
        'date_of_birth' => '1998-05-10', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $assert(!$rWeakPw['ok'] && $rWeakPw['status'] === 422, 'Weak password (<12 chars) rejected (422)');

    $rCompPw = $auth->register([
        'full_name' => 'Test User', 'email' => 'comp@example.com',
        'password' => 'password12345', 'confirm_password' => 'password12345',
        'date_of_birth' => '1998-05-10', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $assert(!$rCompPw['ok'] && $rCompPw['status'] === 422, 'Compromised password rejected (422)');

    $rMismatch = $auth->register([
        'full_name' => 'Test User', 'email' => 'mm@example.com',
        'password' => 'StrongPassphrase99!', 'confirm_password' => 'DifferentPass99!',
        'date_of_birth' => '1998-05-10', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $assert(!$rMismatch['ok'] && $rMismatch['status'] === 422, 'Password mismatch rejected (422)');

    $rNoConsent = $auth->register([
        'full_name' => 'Test User', 'email' => 'nc@example.com',
        'password' => 'StrongPassphrase99!', 'confirm_password' => 'StrongPassphrase99!',
        'date_of_birth' => '1998-05-10',
    ], $ctx);
    $assert(!$rNoConsent['ok'] && $rNoConsent['status'] === 422, 'Missing Terms/Privacy consent rejected (422)');

    $rUnderage = $auth->register([
        'full_name' => 'Young User', 'email' => 'kid@example.com',
        'password' => 'StrongPassphrase99!', 'confirm_password' => 'StrongPassphrase99!',
        'date_of_birth' => gmdate('Y-m-d', strtotime('-10 years')),
        'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $assert(!$rUnderage['ok'] && $rUnderage['status'] === 422, 'Underage DOB rejected (422)');

    // 2. Valid Registration
    $rOk = $auth->register([
        'full_name' => 'Ayesha Rahman',
        'email' => 'ayesha@example.com',
        'phone' => '+8801711000001',
        'password' => 'MyVeryStrongPassphrase#2026',
        'confirm_password' => 'MyVeryStrongPassphrase#2026',
        'date_of_birth' => '1996-04-15',
        'terms_accepted' => 1,
        'privacy_accepted' => 1,
    ], $ctx);
    $assert($rOk['ok'] && $rOk['status'] === 201 && $rOk['account_status'] === 'pending_verification', 'Valid registration creates pending_verification user (201)');

    $hashInDb = (string)$pdo->query("SELECT password_hash FROM users WHERE id = " . (int)$rOk['user_id'])->fetchColumn();
    $assert(str_starts_with($hashInDb, '$argon2id$'), 'Password hashed with Argon2id');

    // 3. Duplicate contact check (non-enumerating message)
    $rDup = $auth->register([
        'full_name' => 'Other Person',
        'email' => 'ayesha@example.com',
        'password' => 'AnotherStrongPassphrase#2026',
        'confirm_password' => 'AnotherStrongPassphrase#2026',
        'date_of_birth' => '1995-01-01',
        'terms_accepted' => 1,
        'privacy_accepted' => 1,
    ], $ctx);
    $assert(!$rDup['ok'] && $rDup['status'] === 409 && !str_contains($rDup['error'], 'ayesha@example.com'), 'Duplicate contact blocked with generic non-enumerating error (409)');

    // 4. Contact OTP Verification
    $emailOtp = null;
    foreach ($captured as $c) {
        if ($c['channel'] === 'email' && $c['purpose'] === 'contact_verification') {
            $emailOtp = $c['secret'];
        }
    }
    $assert($emailOtp !== null && preg_match('/^\d{6}$/', $emailOtp) === 1, '6-digit email OTP dispatched cleanly');

    $vWrong = $auth->verifyContactOtp((int)$rOk['user_id'], 'email', '000000');
    $assert(!$vWrong['ok'] && $vWrong['status'] === 422, 'Wrong OTP rejected');

    $vGood = $auth->verifyContactOtp((int)$rOk['user_id'], 'email', (string)$emailOtp);
    $assert($vGood['ok'] && $vGood['next_route'] === '/onboarding/profile', 'Valid OTP activates account and redirects to /onboarding/profile');

    $uStatus = (string)$pdo->query("SELECT status FROM users WHERE id = " . (int)$rOk['user_id'])->fetchColumn();
    $assert($uStatus === 'active', 'User status transitioned to active after contact verification');

    // 5. Authentication (Email, Phone, Invalid)
    $lBad = $auth->login(['identifier' => 'ayesha@example.com', 'password' => 'WrongPassword1234'], $ctx);
    $assert(!$lBad['ok'] && $lBad['status'] === 401 && $lBad['error'] === 'Invalid credentials.', 'Invalid login returns generic 401');

    $lPhone = $auth->login(['identifier' => '+8801711000001', 'password' => 'MyVeryStrongPassphrase#2026', 'remember_device' => 1], $ctx);
    $assert($lPhone['ok'] && $lPhone['status'] === 200, 'Valid phone login succeeds');

    $sessCheck = $sessions->validateSession($lPhone['session_token']);
    $assert($sessCheck !== null && (int)$sessCheck['user_id'] === (int)$rOk['user_id'], 'Session token validates user');

    // 6. Session Rotation & Revocation
    $rot = $sessions->rotateSession($lPhone['session_token']);
    $assert($rot !== null && $rot['raw_token'] !== $lPhone['session_token'], 'Session rotation issues new token');
    $assert($sessions->validateSession($lPhone['session_token']) === null, 'Old session token invalidated immediately after rotation');
    $assert($sessions->validateSession($rot['raw_token']) !== null, 'Rotated session token is active');

    $sessions->revokeSession($rot['raw_token']);
    $assert($sessions->validateSession($rot['raw_token']) === null, 'Revoked session immediately loses authorization');

    // 7. Password Recovery & Reset
    $lNew = $auth->login(['identifier' => 'ayesha@example.com', 'password' => 'MyVeryStrongPassphrase#2026'], $ctx);
    $fg = $auth->forgotPassword('ayesha@example.com', $ctx);
    $assert($fg['ok'] && $fg['status'] === 200, 'Forgot password returns generic 200 response');

    $recToken = null;
    foreach ($captured as $c) {
        if ($c['purpose'] === 'account_recovery') {
            $recToken = $c['secret'];
        }
    }
    $assert($recToken !== null, 'Recovery token generated');

    $rsReuse = $auth->resetPassword((string)$recToken, 'MyVeryStrongPassphrase#2026', 'MyVeryStrongPassphrase#2026', $ctx);
    $assert(!$rsReuse['ok'] && $rsReuse['status'] === 422, 'Password history blocks reusing recent password');

    $rsOk = $auth->resetPassword((string)$recToken, 'BrandNewPassphrase#2027', 'BrandNewPassphrase#2027', $ctx);
    $assert($rsOk['ok'] && $rsOk['status'] === 200, 'Password reset succeeds with new strong passphrase');
    $assert($sessions->validateSession($lNew['session_token']) === null, 'All existing sessions revoked upon password reset');

    $lAfterReset = $auth->login(['identifier' => 'ayesha@example.com', 'password' => 'BrandNewPassphrase#2027'], $ctx);
    $assert($lAfterReset['ok'] && $lAfterReset['status'] === 200, 'Login succeeds with new password');
} finally {
    if (file_exists($testDb)) {
        @unlink($testDb);
    }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
