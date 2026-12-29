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

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Profile\ProfileService;
use App\Support\Outbox;
use App\Support\RateLimiter;

$testDb = sys_get_temp_dir() . '/gp_step4_test_' . bin2hex(random_bytes(4)) . '.sqlite';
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
    $ctx = ['ip' => '203.0.113.20', 'user_agent' => 'PHPUnit-Custom'];

    $u1 = $auth->register([
        'full_name' => 'Tariq Hasan', 'email' => 'tariq@example.com',
        'password' => 'StrongPassphrase#404', 'confirm_password' => 'StrongPassphrase#404',
        'date_of_birth' => '1994-03-20', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $u2 = $auth->register([
        'full_name' => 'Nadia Karim', 'email' => 'nadia@example.com',
        'password' => 'StrongPassphrase#505', 'confirm_password' => 'StrongPassphrase#505',
        'date_of_birth' => '1995-07-10', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $uid1 = (int)$u1['user_id'];
    $uid2 = (int)$u2['user_id'];

    // Reserved username rejected
    $resReserved = $profiles->updateMyProfile($uid1, ['username' => 'admin']);
    $assert(!$resReserved['ok'] && $resReserved['status'] === 422, 'Reserved username rejected (422)');

    // Valid profile update
    $resUpd = $profiles->updateMyProfile($uid1, [
        'username' => 'tariq.hasan',
        'bio' => 'Software architect and researcher.',
        'country_code' => 'BD',
        'city' => 'Dhaka',
        'website' => 'https://example.org',
        'languages' => ['en', 'bn'],
        'interests' => ['security', 'systems'],
    ]);
    $assert($resUpd['ok'] && $resUpd['profile']['username'] === 'tariq.hasan', 'Valid profile & username saved');

    // Duplicate username rejected
    $resDup = $profiles->updateMyProfile($uid2, ['username' => 'tariq.hasan']);
    $assert(!$resDup['ok'] && $resDup['status'] === 409, 'Duplicate username rejected (409)');

    // Public profile never exposes private fields
    $pub = $profiles->getPublicProfile('tariq.hasan', $uid2);
    $assert($pub['ok'] && !isset($pub['profile']['date_of_birth']) && !isset($pub['profile']['contacts']), 'Public profile omits private DOB and contacts');
    $assert($pub['profile']['identity_verified'] === false, 'Identity verified badge is false without approved verification');

    // Public follow works immediately
    $fol = $profiles->toggleFollow($uid2, 'tariq.hasan');
    $assert($fol['ok'] && $fol['follow_status'] === 'approved', 'Follow on public profile is approved');

    // Private profile restricts bio/location/website to non-followers
    $profiles->updateMyProfile($uid2, ['username' => 'nadia.k', 'profile_visibility' => 'private', 'bio' => 'Private bio']);
    $pubPriv = $profiles->getPublicProfile('nadia.k', $uid1);
    $assert($pubPriv['ok'] && !isset($pubPriv['profile']['bio']) && !empty($pubPriv['profile']['private_notice']), 'Private profile hides bio from non-followers');

    $folPriv = $profiles->toggleFollow($uid1, 'nadia.k');
    $assert($folPriv['ok'] && $folPriv['follow_status'] === 'pending', 'Follow on private profile creates pending request');

    // Blocked user cannot view or follow
    $pdo->prepare("INSERT INTO blocked_users (blocker_user_id, blocked_user_id) VALUES (?, ?)")->execute([$uid1, $uid2]);
    $pubBlk = $profiles->getPublicProfile('tariq.hasan', $uid2);
    $assert(!$pubBlk['ok'] && $pubBlk['status'] === 403, 'Blocked user denied access to public profile (403)');
} finally {
    if (file_exists($testDb)) {
        @unlink($testDb);
    }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
