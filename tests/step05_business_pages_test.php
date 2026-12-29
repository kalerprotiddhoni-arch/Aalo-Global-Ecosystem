<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Support/Validator.php';
require_once dirname(__DIR__) . '/src/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/src/Support/ErrorHandler.php';
require_once dirname(__DIR__) . '/src/Support/RateLimiter.php';
require_once dirname(__DIR__) . '/src/Social/SocialAuthorization.php';
require_once dirname(__DIR__) . '/src/Business/BusinessPageService.php';

use App\Business\BusinessPageService;
use App\Database\Migrator;
use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;

$pass = 0;
$fail = 0;
$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) {
        echo "[PASS] {$label}\n";
        $pass++;
    } else {
        echo "[FAIL] {$label}\n";
        $fail++;
    }
};

$pgDsn = getenv('PG_DSN') ?: '';
$dbPath = null;
if ($pgDsn !== '') {
    $pdo = new PDO($pgDsn, getenv('PG_USER') ?: 'postgres', getenv('PG_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} else {
    $dbPath = sys_get_temp_dir() . '/step05_test_' . bin2hex(random_bytes(4)) . '.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
}

(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

$u1Uuid = 'aaaa1111-1111-4111-8111-111111111111';
$u2Uuid = 'bbbb2222-2222-4222-8222-222222222222';
$u3Uuid = 'cccc3333-3333-4333-8333-333333333333';
$pdo->exec("INSERT INTO users (public_id, status, password_hash, terms_accepted_at, privacy_accepted_at) VALUES
    ('{$u1Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('{$u2Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('{$u3Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
$u1 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u1Uuid}'")->fetchColumn();
$u2 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u2Uuid}'")->fetchColumn();
$u3 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u3Uuid}'")->fetchColumn();
$pdo->exec("INSERT INTO user_profiles (user_id, display_name, username) VALUES ({$u1}, 'Owner One', 'owner1'), ({$u2}, 'Editor Two', 'editor2'), ({$u3}, 'Analyst Three', 'analyst3')");

$auth = new SocialAuthorization($pdo);
$lim = new RateLimiter($pdo);
$audit = new AuditLogger($pdo);
$bp = new BusinessPageService($pdo, $auth, $lim, $audit);
$bp->setRequestContext('step05-req-1', '127.0.0.1');

// 1. Page creation & validation
$page = $bp->createPage($u1, [
    'name' => 'Alo Innovation Labs',
    'page_type' => 'organization',
    'category' => 'Technology',
    'tagline' => 'Building global infrastructure',
    'website_url' => 'alo.example.org',
    'contact_email' => 'hello@alo.example.org',
    'visibility' => 'public',
]);
$assert((int)$page['id'] > 0 && $page['website_url'] === 'https://alo.example.org', 'Created business page with normalized HTTPS URL');

$unlisted = $bp->createPage($u1, ['name' => 'Secret Stealth Org', 'visibility' => 'unlisted']);
$pubList = $bp->listPages($u3, 'Secret');
$assert(count($pubList) === 0, 'Unlisted business page hidden from non-member directory search');

// 2. Follow / Unfollow
$bp->followPage($u3, (int)$page['id']);
$afterFollow = $bp->getPageBySlug((string)$page['slug'], $u3);
$assert($afterFollow['follower_count'] === 1 && $afterFollow['viewer_following'] === true, 'Follow updates follower count and viewer state');
$bp->unfollowPage($u3, (int)$page['id']);
$afterUnfollow = $bp->getPageBySlug((string)$page['slug'], $u3);
$assert($afterUnfollow['follower_count'] === 0 && $afterUnfollow['viewer_following'] === false, 'Unfollow clears follower state');

// 3. Team Roles & RBAC
$bp->addOrUpdateMember($u1, (int)$page['id'], $u2, 'editor');
$bp->addOrUpdateMember($u1, (int)$page['id'], $u3, 'analyst');
$members = $bp->listMembers((int)$page['id'], $u3);
$assert(count($members) === 3, 'Owner, editor, and analyst listed on team');

$analystPostBlocked = false;
try {
    $bp->createPost($u3, (int)$page['id'], ['body' => 'Analyst should not post']);
} catch (RuntimeException $e) {
    $analystPostBlocked = ($e->getCode() === 403);
}
$assert($analystPostBlocked, 'Analyst blocked from creating page posts (403)');

$editorEditBlocked = false;
try {
    $bp->updatePage($u2, (int)$page['id'], ['name' => 'Hijacked']);
} catch (RuntimeException $e) {
    $editorEditBlocked = ($e->getCode() === 403);
}
$assert($editorEditBlocked, 'Editor blocked from editing page settings (403)');

$bp->addOrUpdateMember($u1, (int)$page['id'], $u2, 'admin');
$bp->updatePage($u2, (int)$page['id'], ['tagline' => 'Updated by Admin (বাংলা)']);
$bnSearch = $bp->listPages($u3, 'বাংলা');
$assert(count($bnSearch) === 1, 'Admin can update page & Bangla search works');

// 4. Page Posts, Visibility, Editing & Moderation
$p1 = $bp->createPost($u2, (int)$page['id'], ['title' => 'Launch Update', 'body' => 'Step 05 is live!', 'visibility' => 'public']);
$pFol = $bp->createPost($u2, (int)$page['id'], ['title' => 'Followers Only', 'body' => 'Exclusive', 'visibility' => 'followers']);
$bp->editPost($u2, (int)$p1['post_id'], ['title' => 'Launch Update v2', 'body' => 'Edited post body']);
$bp->moderatePost($u2, (int)$p1['post_id'], 'pin');
$postsAnon = $bp->listPosts((int)$page['id'], null);
$postsMember = $bp->listPosts((int)$page['id'], $u3);
$assert(count($postsAnon) === 1 && $postsAnon[0]['title'] === 'Launch Update v2' && (int)$postsAnon[0]['is_pinned'] === 1, 'Edited & pinned public post visible; followers-only post hidden from visitor');
$assert(count($postsMember) === 2, 'Team member/follower sees followers-only post');

// 5. Business Dashboard & Analytics RBAC
$dash = $bp->getDashboard($u3, (int)$page['id']); // analyst
$assert($dash['metrics']['posts'] === 2 && $dash['metrics']['team_members'] === 3 && $dash['viewer_role'] === 'analyst', 'Analyst can load Business Dashboard metrics');

$outsiderUuid = 'dddd4444-4444-4444-8444-444444444444';
$pdo->exec("INSERT INTO users (public_id, status, password_hash, terms_accepted_at, privacy_accepted_at) VALUES ('{$outsiderUuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
$u4 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$outsiderUuid}'")->fetchColumn();
$outsiderDashBlocked = false;
try {
    $bp->getDashboard($u4, (int)$page['id']);
} catch (RuntimeException $e) {
    $outsiderDashBlocked = ($e->getCode() === 403);
}
$assert($outsiderDashBlocked, 'Non-member blocked from Business Dashboard (403)');

// 6. Media Upload Validation & Private Encrypted Verification Document
$badMimeFile = sys_get_temp_dir() . '/bad_mime_' . bin2hex(random_bytes(3)) . '.txt';
file_put_contents($badMimeFile, 'not an image');
$badMimeBlocked = false;
try {
    $bp->uploadPageMedia($u1, (int)$page['id'], 'logo', ['error' => UPLOAD_ERR_OK, 'tmp_name' => $badMimeFile, 'size' => 12]);
} catch (RuntimeException $e) {
    $badMimeBlocked = ($e->getCode() === 422);
}
@unlink($badMimeFile);
$assert($badMimeBlocked, 'Invalid MIME upload rejected (422)');

$pdfTmp = sys_get_temp_dir() . '/verif_doc_' . bin2hex(random_bytes(3)) . '.pdf';
file_put_contents($pdfTmp, "%PDF-1.4\n%Test Official Registry\n");
$verif = $bp->submitVerification($u1, (int)$page['id'], ['registration_number' => 'REG-2026-001', 'official_domain' => 'alo.example.org'], [
    'error' => UPLOAD_ERR_OK,
    'tmp_name' => $pdfTmp,
    'size' => filesize($pdfTmp),
]);
@unlink($pdfTmp);
$assert($verif['status'] === 'pending', 'Verification request with private PDF document submitted');

$docData = $bp->readVerificationDocument($u1, (int)$verif['verification_id']);
$assert($docData['mime_type'] === 'application/pdf' && str_contains($docData['bytes'], '%PDF-1.4'), 'Private verification document decrypted cleanly for authorized admin');

$revInfo = $bp->reviewVerification($u1, (int)$verif['verification_id'], 'additional_information_required', 'Need tax ID');
$assert($revInfo['verification_status'] === 'additional_info_required', 'Admin can request additional verification information');

$rev = $bp->reviewVerification($u1, (int)$verif['verification_id'], 'approved', 'Verified official registry');
$verifiedPage = $bp->getPageBySlug((string)$page['slug'], $u3);
$assert($rev['verification_status'] === 'verified' && $verifiedPage['verification_status'] === 'verified', 'Admin review marks business page verified');

// 7. Owner-Only Archive & Restore
$adminArchiveBlocked = false;
try {
    $bp->archivePage($u2, (int)$page['id']);
} catch (RuntimeException $e) {
    $adminArchiveBlocked = ($e->getCode() === 403);
}
$assert($adminArchiveBlocked, 'Non-owner admin blocked from archiving business page (403)');

$bp->archivePage($u1, (int)$page['id']);
$archGone = false;
try {
    $bp->getPageBySlug((string)$page['slug'], $u1);
} catch (RuntimeException $e) {
    $archGone = ($e->getCode() === 404);
}
$assert($archGone, 'Archived business page returns 404');

$restored = $bp->restorePage($u1, (int)$page['id']);
$assert($restored['status'] === 'active', 'Owner can restore archived business page');

// 7. Audit Log Verification
$logs = array_column($audit->listPaginated(30, 0), 'action_type');
$assert(in_array('business.created', $logs, true) && in_array('business.archived', $logs, true) && in_array('business.verification_reviewed', $logs, true), 'Step 05 actions recorded in platform_audit_logs');

if ($dbPath !== null) {
    @unlink($dbPath);
}
echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
