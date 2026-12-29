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
require_once dirname(__DIR__) . '/src/Profile/ProfileService.php';
require_once dirname(__DIR__) . '/src/Account/DataRightsService.php';
require_once dirname(__DIR__) . '/src/Account/NotificationService.php';

use App\Account\DataRightsService;
use App\Account\NotificationService;
use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Profile\ProfileService;
use App\Support\Outbox;
use App\Support\RateLimiter;

$testDb = sys_get_temp_dir() . '/gp_step9_10_test_' . bin2hex(random_bytes(4)) . '.sqlite';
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
    $profiles = new ProfileService($pdo, $limiter);
    $dr = new DataRightsService($pdo, $sessions, $limiter);
    $notif = new NotificationService($pdo);
    $ctx = ['ip' => '203.0.113.70', 'user_agent' => 'PHPUnit-Custom'];

    $u1 = $auth->register([
        'full_name' => 'Rashedul Haque', 'email' => 'rashed@example.com',
        'password' => 'StrongPassphrase#333', 'confirm_password' => 'StrongPassphrase#333',
        'date_of_birth' => '1990-02-05', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $uid = (int)$u1['user_id'];
    $profiles->updateMyProfile($uid, ['username' => 'rashed.h']);

    // 1. Data Export excludes sensitive secrets
    $exp = $dr->requestDataExport($uid);
    $assert($exp['ok'] && $exp['status'] === 202, 'Data export generated (202)');
    $dlPath = $dr->resolveExportDownload($uid, $exp['download_token']);
    $assert($dlPath !== null && file_exists($dlPath), 'Short-lived download token resolves export file');
    $json = $dlPath ? (string)file_get_contents($dlPath) : '';
    $assert(str_contains($json, 'rashed.h') && !str_contains($json, 'password_hash') && !str_contains($json, '$argon2id$'), 'Export includes profile and excludes password hashes');
    if ($dlPath && file_exists($dlPath)) { @unlink($dlPath); }

    // 2. Notification Preferences protect security_in_app
    $notif->updatePreferences($uid, ['security_in_app' => 0, 'product_updates_email' => 1]);
    $nDash = $notif->getDashboard($uid);
    $assert((int)$nDash['preferences']['security_in_app'] === 1 && (int)$nDash['preferences']['product_updates_email'] === 1, 'Security in-app alerts cannot be silently disabled');

    // 3. Deactivation hides profile & revokes sessions
    $deact = $dr->deactivateAccount($uid, 'StrongPassphrase#333', $ctx);
    $assert($deact['ok'] && $deact['account_status'] === 'deactivated', 'Account deactivated');
    $assert($sessions->validateSession($u1['session_token']) === null, 'Deactivation revokes active sessions');
    $pubDeact = $profiles->getPublicProfile('rashed.h', null);
    $assert(!$pubDeact['ok'] && $pubDeact['status'] === 404, 'Deactivated profile is hidden publicly');

    // 4. Deletion enters deletion_pending with grace period & supports cancel or expiry
    $delBad = $dr->requestDeletion($uid, 'StrongPassphrase#333', false, '', 14, $ctx);
    $assert(!$delBad['ok'] && $delBad['status'] === 422, 'Deletion requires explicit confirmation');

    $delOk = $dr->requestDeletion($uid, 'StrongPassphrase#333', true, 'Leaving platform', 14, $ctx);
    $assert($delOk['ok'] && $delOk['account_status'] === 'deletion_pending', 'Deletion enters deletion_pending state with grace period');

    $cancel = $dr->cancelDeletion($uid);
    $assert($cancel['ok'] && $cancel['account_status'] === 'active', 'Deletion cancelled within grace period');

    // Simulate expired grace period
    $dr->requestDeletion($uid, 'StrongPassphrase#333', true, 'Final delete', 1, $ctx);
    $pdo->prepare("UPDATE account_deletion_requests SET grace_until = '2020-01-01 00:00:00' WHERE user_id = ?")->execute([$uid]);
    $finalized = $dr->finalizeExpiredDeletions();
    $assert($finalized === 1, 'Expired grace-period deletion finalizes and anonymizes data');
    $uStatus = (string)$pdo->query("SELECT status FROM users WHERE id = {$uid}")->fetchColumn();
    $assert($uStatus === 'deleted', 'User status marked deleted after grace period');
} finally {
    if (file_exists($testDb)) { @unlink($testDb); }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
