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
require_once dirname(__DIR__) . '/src/Security/SessionRecoveryService.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Security\SecurityCenterService;
use App\Security\SessionRecoveryService;
use App\Support\Outbox;
use App\Support\RateLimiter;

$testDb = sys_get_temp_dir() . '/gp_step8_test_' . bin2hex(random_bytes(4)) . '.sqlite';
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
    $sr = new SessionRecoveryService($pdo, $sessions, $limiter);
    $ctx1 = ['ip' => '203.0.113.60', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0'];
    $ctx2 = ['ip' => '203.0.113.61', 'user_agent' => 'Mozilla/5.0 (iPhone) Safari/604.1'];

    $u1 = $auth->register([
        'full_name' => 'Sajib Mia', 'email' => 'sajib@example.com',
        'password' => 'StrongPassphrase#111', 'confirm_password' => 'StrongPassphrase#111',
        'date_of_birth' => '1991-11-20', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx1);
    $u2 = $auth->register([
        'full_name' => 'Other User', 'email' => 'other@example.com',
        'password' => 'StrongPassphrase#222', 'confirm_password' => 'StrongPassphrase#222',
        'date_of_birth' => '1991-11-20', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx1);
    $uid1 = (int)$u1['user_id'];
    $uid2 = (int)$u2['user_id'];

    $l2 = $auth->login(['identifier' => 'sajib@example.com', 'password' => 'StrongPassphrase#111'], $ctx2);
    $curSess = $sessions->validateSession($l2['session_token']);
    $curSid = (int)$curSess['session_id'];

    $list = $sr->listActiveSessions($uid1, $curSid);
    $assert(count($list) === 2, 'Two active sessions listed for user');

    // IDOR check: user 2 cannot revoke user 1's session
    $idor = $sr->revokeSessionById($uid2, $curSid);
    $assert(!$idor['ok'] && $idor['status'] === 404, 'Cross-user session revocation blocked (IDOR)');

    // Revoke all other devices
    $sr->revokeOtherSessions($uid1, $curSid);
    $listAfter = $sr->listActiveSessions($uid1, $curSid);
    $assert(count($listAfter) === 1 && $listAfter[0]['is_current'] === true, 'Log out all other devices leaves only current session');

    // Suspicious session report revokes session & logs critical event
    $rep = $sr->reportSuspiciousSession($uid1, $curSid, $ctx2);
    $assert($rep['ok'] && $sessions->validateSession($l2['session_token']) === null, 'Reporting suspicious session revokes it immediately');

    // Account recovery via one-time recovery code
    $setup = $sec->startTotpSetup($uid1, 'sajib@example.com');
    $code = SecurityCenterService::generateTotpCode($setup['secret']);
    $en = $sec->enableTotp($uid1, $code, $ctx1);
    $recCode = $en['recovery_codes'][0];

    $recOk = $sr->recoverWithRecoveryCode('sajib@example.com', $recCode, 'RecoveredStrongPass#999', 'RecoveredStrongPass#999', $ctx1);
    $assert($recOk['ok'], 'Account recovery succeeds with valid one-time recovery code');

    $recReuse = $sr->recoverWithRecoveryCode('sajib@example.com', $recCode, 'RecoveredStrongPass#888', 'RecoveredStrongPass#888', $ctx1);
    $assert(!$recReuse['ok'], 'Used recovery code cannot be reused for account recovery');
} finally {
    if (file_exists($testDb)) { @unlink($testDb); }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
