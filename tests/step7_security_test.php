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
require_once dirname(__DIR__) . '/src/Security/SecurityCenterService.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Security\SecurityCenterService;
use App\Support\Outbox;
use App\Support\RateLimiter;

$testDb = sys_get_temp_dir() . '/gp_step7_test_' . bin2hex(random_bytes(4)) . '.sqlite';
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

    $outbox = new Outbox();
    $sessions = new SessionManager($pdo);
    $limiter = new RateLimiter($pdo);
    $auth = new AuthService($pdo, $sessions, $limiter, $outbox);
    $sec = new SecurityCenterService($pdo, $sessions);
    $ctx = ['ip' => '203.0.113.50', 'user_agent' => 'PHPUnit-Custom'];

    $u1 = $auth->register([
        'full_name' => 'Farhana Akter', 'email' => 'farhana@example.com',
        'password' => 'StrongPassphrase#909', 'confirm_password' => 'StrongPassphrase#909',
        'date_of_birth' => '1994-09-12', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $uid = (int)$u1['user_id'];

    // 1. TOTP Setup & Enable
    $setup = $sec->startTotpSetup($uid, 'farhana@example.com');
    $assert($setup['ok'] && strlen($setup['secret']) >= 16, 'TOTP secret generated');

    $badEnable = $sec->enableTotp($uid, '000000', $ctx);
    $assert(!$badEnable['ok'] && $badEnable['status'] === 422, 'Wrong TOTP code rejected during enrollment');

    $validCode = SecurityCenterService::generateTotpCode($setup['secret']);
    $en = $sec->enableTotp($uid, $validCode, $ctx);
    $assert($en['ok'] && count($en['recovery_codes']) === 8, 'Valid TOTP enables 2FA and returns 8 one-time recovery codes');

    // Verify recovery codes are stored hashed, not plaintext
    $rawRcInDb = (string)$pdo->query("SELECT code_hash FROM user_recovery_codes WHERE user_id = {$uid} LIMIT 1")->fetchColumn();
    $assert(!in_array($rawRcInDb, $en['recovery_codes'], true) && strlen($rawRcInDb) === 64, 'Recovery codes stored as SHA-256 hashes');

    // 2. Login requires 2FA & accepts one-time recovery code
    $lNo2fa = $auth->login(['identifier' => 'farhana@example.com', 'password' => 'StrongPassphrase#909'], $ctx);
    $assert(!$lNo2fa['ok'] && !empty($lNo2fa['requires_2fa']), 'Login blocks without 2FA code when 2FA is enabled');

    $lWithRc = $auth->login(['identifier' => 'farhana@example.com', 'password' => 'StrongPassphrase#909', 'two_factor_code' => $en['recovery_codes'][0]], $ctx);
    $assert($lWithRc['ok'], 'Login succeeds with unused recovery code');

    $lReuseRc = $auth->login(['identifier' => 'farhana@example.com', 'password' => 'StrongPassphrase#909', 'two_factor_code' => $en['recovery_codes'][0]], $ctx);
    $assert(!$lReuseRc['ok'], 'Used one-time recovery code cannot be reused');

    // 3. Passkey register & re-auth removal
    $pk = $sec->registerPasskey($uid, ['credential_id' => 'cred-abc-123', 'public_key' => 'pem-key-data', 'label' => 'Laptop Key'], $ctx);
    $assert($pk['ok'] && $pk['status'] === 201, 'Passkey registered (201)');

    $pkRemFail = $sec->removePasskey($uid, (int)$pk['passkey_id'], 'WrongPassword1234', $ctx);
    $assert(!$pkRemFail['ok'] && $pkRemFail['status'] === 403, 'Passkey removal requires valid re-authentication (403)');

    $pkRemOk = $sec->removePasskey($uid, (int)$pk['passkey_id'], 'StrongPassphrase#909', $ctx);
    $assert($pkRemOk['ok'], 'Passkey removed with valid re-authentication');

    // 4. Disable 2FA requires re-authentication
    $disFail = $sec->disableTotp($uid, 'WrongPassword1234', $ctx);
    $assert(!$disFail['ok'] && $disFail['status'] === 403, 'Disabling 2FA requires re-authentication (403)');
    $disOk = $sec->disableTotp($uid, 'StrongPassphrase#909', $ctx);
    $assert($disOk['ok'], '2FA disabled with valid re-authentication');
} finally {
    if (file_exists($testDb)) { @unlink($testDb); }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
