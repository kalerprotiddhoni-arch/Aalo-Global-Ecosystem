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
require_once dirname(__DIR__) . '/src/Profile/PrivacyService.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Profile\PrivacyService;
use App\Profile\ProfileService;
use App\Support\Outbox;
use App\Support\RateLimiter;

$testDb = sys_get_temp_dir() . '/gp_step5_test_' . bin2hex(random_bytes(4)) . '.sqlite';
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
    $privacy = new PrivacyService($pdo);
    $ctx = ['ip' => '203.0.113.30', 'user_agent' => 'PHPUnit-Custom'];

    $u1 = $auth->register([
        'full_name' => 'Owner User', 'email' => 'owner@example.com',
        'password' => 'StrongPassphrase#606', 'confirm_password' => 'StrongPassphrase#606',
        'date_of_birth' => '1993-02-11', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $u2 = $auth->register([
        'full_name' => 'Viewer User', 'email' => 'viewer@example.com',
        'password' => 'StrongPassphrase#707', 'confirm_password' => 'StrongPassphrase#707',
        'date_of_birth' => '1997-08-22', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $uid1 = (int)$u1['user_id'];
    $uid2 = (int)$u2['user_id'];

    $profiles->updateMyProfile($uid1, ['username' => 'owner.one', 'bio' => 'Secret private bio']);
    $profiles->updateMyProfile($uid2, ['username' => 'viewer.two']);

    // Set private profile + restrictive messaging
    $upd = $privacy->updatePrivacySettings($uid1, [
        'profile_visibility' => 'private',
        'who_can_follow' => 'approved_users',
        'who_can_message' => 'followers',
        'who_can_see_followers' => 'followers',
        'who_can_see_following' => 'only_me',
        'who_can_find_by_email' => 'nobody',
        'who_can_find_by_phone' => 'nobody',
        'allow_search_indexing' => 0,
        'show_online_status' => 0,
        'show_activity_status' => 0,
    ]);
    $assert($upd['ok'] && $upd['settings']['profile_visibility'] === 'private', 'Privacy settings updated (private + granular rules)');

    // Non-follower cannot see bio or message
    $pubBefore = $profiles->getPublicProfile('owner.one', $uid2);
    $assert($pubBefore['ok'] && !isset($pubBefore['profile']['bio']) && $pubBefore['profile']['can_message'] === false, 'Non-follower blocked from private bio & messaging');

    // Follow request -> approve
    $fol = $profiles->toggleFollow($uid2, 'owner.one');
    $assert($fol['ok'] && $fol['follow_status'] === 'pending', 'Follow request created in pending state');

    $dash = $privacy->getPrivacyDashboard($uid1);
    $assert(count($dash['follow_requests']) === 1, 'Pending follow request visible in owner dashboard');

    $app = $privacy->handleFollowRequest($uid1, $uid2, 'approve');
    $assert($app['ok'] && $app['decision'] === 'approve', 'Owner approves follow request');

    $pubAfter = $profiles->getPublicProfile('owner.one', $uid2);
    $assert($pubAfter['ok'] && $pubAfter['profile']['bio'] === 'Secret private bio' && $pubAfter['profile']['can_message'] === true, 'Approved follower can view bio and message');

    // Block user removes follow & returns 403
    $blk = $privacy->blockOrRestrictUser($uid1, 'viewer.two', 'block');
    $assert($blk['ok'], 'User blocked cleanly');
    $pubBlocked = $profiles->getPublicProfile('owner.one', $uid2);
    $assert(!$pubBlocked['ok'] && $pubBlocked['status'] === 403, 'Blocked user receives 403 on public profile');
    $folBlocked = $profiles->toggleFollow($uid2, 'owner.one');
    $assert(!$folBlocked['ok'] && $folBlocked['status'] === 403, 'Blocked user cannot follow');

    // Unblock restores access
    $privacy->unblockUser($uid1, $uid2);
    $pubUnblocked = $profiles->getPublicProfile('owner.one', $uid2);
    $assert($pubUnblocked['ok'], 'Unblocking restores profile access');
} finally {
    if (file_exists($testDb)) {
        @unlink($testDb);
    }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
