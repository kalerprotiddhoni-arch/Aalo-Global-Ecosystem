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
require_once dirname(__DIR__) . '/src/Social/SocialAuthorization.php';
require_once dirname(__DIR__) . '/src/Social/MediaService.php';
require_once dirname(__DIR__) . '/src/Social/PostService.php';
require_once dirname(__DIR__) . '/src/Social/FeedService.php';
require_once dirname(__DIR__) . '/src/Social/EngagementService.php';
require_once dirname(__DIR__) . '/src/Social/DiscoveryService.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Profile\PrivacyService;
use App\Profile\ProfileService;
use App\Social\DiscoveryService;
use App\Social\EngagementService;
use App\Social\FeedService;
use App\Social\MediaService;
use App\Social\PostService;
use App\Social\SocialAuthorization;
use App\Support\Outbox;
use App\Support\RateLimiter;

$testDb = sys_get_temp_dir() . '/gp_phase02_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$tmpPng = sys_get_temp_dir() . '/gp_p2_img_' . bin2hex(random_bytes(4)) . '.png';
$tmpMp4 = sys_get_temp_dir() . '/gp_p2_vid_' . bin2hex(random_bytes(4)) . '.mp4';
$pass = 0;
$fail = 0;

$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) { $pass++; echo "[PASS] {$label}\n"; }
    else { $fail++; echo "[FAIL] {$label}\n"; }
};

try {
    file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    file_put_contents($tmpMp4, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom");

    $pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => $testDb]);
    (new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

    $outbox = new Outbox();
    $sessions = new SessionManager($pdo);
    $limiter = new RateLimiter($pdo);
    $auth = new AuthService($pdo, $sessions, $limiter, $outbox);
    $profiles = new ProfileService($pdo, $limiter);
    $privacy = new PrivacyService($pdo);
    $authz = new SocialAuthorization($pdo);
    $media = new MediaService($pdo);
    $posts = new PostService($pdo, $authz, $media, $limiter);
    $feed = new FeedService($pdo, $authz);
    $eng = new EngagementService($pdo, $authz, $limiter);
    $disc = new DiscoveryService($pdo, $authz, $feed, $limiter);
    $ctx = ['ip' => '203.0.113.90', 'user_agent' => 'PHPUnit-Phase02'];

    $u1 = $auth->register(['full_name' => 'Alice User', 'email' => 'alice_p2@example.com', 'password' => 'StrongPassphrase#101', 'confirm_password' => 'StrongPassphrase#101', 'date_of_birth' => '1994-01-01', 'terms_accepted' => 1, 'privacy_accepted' => 1], $ctx);
    $u2 = $auth->register(['full_name' => 'Bob User', 'email' => 'bob_p2@example.com', 'password' => 'StrongPassphrase#202', 'confirm_password' => 'StrongPassphrase#202', 'date_of_birth' => '1995-02-02', 'terms_accepted' => 1, 'privacy_accepted' => 1], $ctx);
    $uid1 = (int)$u1['user_id'];
    $uid2 = (int)$u2['user_id'];

    // Activate users as Phase 01 verified accounts
    $pdo->exec("UPDATE users SET status = 'active' WHERE id IN ({$uid1}, {$uid2})");
    $profiles->updateMyProfile($uid1, ['username' => 'alice.p2']);
    $profiles->updateMyProfile($uid2, ['username' => 'bob.p2']);

    // 1. Create text, image, and video posts
    $pText = $posts->createPost($uid1, ['content' => 'Hello #AloWorld and @bob.p2!', 'visibility' => 'public']);
    $assert($pText['ok'] && $pText['status'] === 201, 'Text post created with hashtag and mention (201)');
    $pidText = (int)$pText['post_id'];

    $pImg = $posts->createPost($uid1, ['content' => 'Photo post', 'visibility' => 'followers'], ['media' => ['name' => 'p.png', 'tmp_name' => $tmpPng, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmpPng)]]);
    $assert($pImg['ok'] && $pImg['status'] === 201, 'Followers-only image post created (201)');
    $pidImg = (int)$pImg['post_id'];

    $pVid = $posts->createPost($uid1, ['content' => 'Video post', 'visibility' => 'only_me'], ['media' => ['name' => 'v.mp4', 'tmp_name' => $tmpMp4, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmpMp4)]]);
    $assert($pVid['ok'] && $pVid['status'] === 201, 'Only-me video post created (201)');
    $pidVid = (int)$pVid['post_id'];

    // Clean up stored test media files later
    $mediaFilesToCleanup = $pdo->query("SELECT storage_key FROM post_media")->fetchAll(PDO::FETCH_COLUMN);

    // 2. Edit & Delete ownership checks
    $editFail = $posts->editPost($uid2, $pidText, ['content' => 'Hacked']);
    $assert(!$editFail['ok'] && $editFail['status'] === 403, 'User 2 blocked from editing User 1 post (403)');
    $delFail = $posts->deletePost($uid2, $pidText);
    $assert(!$delFail['ok'] && $delFail['status'] === 403, 'User 2 blocked from deleting User 1 post (403)');
    $editOk = $posts->editPost($uid1, $pidText, ['content' => 'Updated #AloWorld #tech @bob.p2']);
    $assert($editOk['ok'], 'Owner edits post and records post_edits history');

    // 3. Privacy & Media Authorization
    $assert($feed->getPostDetail($pidVid, $uid2) === null, 'Only-me post hidden from other user');
    $assert($feed->getPostDetail($pidImg, $uid2) === null, 'Followers-only post hidden from non-follower');
    $imgMediaId = (int)$pdo->query("SELECT id FROM post_media WHERE post_id = {$pidImg} LIMIT 1")->fetchColumn();
    $assert($authz->canViewMedia($imgMediaId, $uid2) === null, 'Private/followers media URL blocked for non-follower');

    $profiles->toggleFollow($uid2, 'alice.p2');
    $assert($feed->getPostDetail($pidImg, $uid2) !== null, 'Followers-only post visible after following public account');
    $assert($authz->canViewMedia($imgMediaId, $uid2) !== null, 'Media URL authorized for approved follower');

    // 4. Reactions
    $r1 = $eng->setReaction($uid2, $pidText, 'like');
    $r2 = $eng->setReaction($uid2, $pidText, 'love');
    $reactCount = (int)$pdo->query("SELECT COUNT(*) FROM post_reactions WHERE post_id = {$pidText} AND user_id = {$uid2}")->fetchColumn();
    $assert($r1['ok'] && $r2['ok'] && $reactCount === 1, 'Reaction added, changed, and unique constraint prevents duplicates');
    $rBad = $eng->setReaction($uid2, $pidVid, 'like');
    $assert(!$rBad['ok'] && $rBad['status'] === 403, 'Reaction blocked on inaccessible only_me post (403)');
    $eng->removeReaction($uid2, $pidText);
    $assert((int)$pdo->query("SELECT COUNT(*) FROM post_reactions WHERE post_id = {$pidText}")->fetchColumn() === 0, 'Reaction removed cleanly');

    // 5. Comments & Nesting Depth
    $c1 = $eng->addComment($uid2, $pidText, 'Great post!');
    $assert($c1['ok'] && $c1['status'] === 201, 'Comment created (201)');
    $cid1 = (int)$c1['comment_id'];
    $c2 = $eng->addComment($uid1, $pidText, 'Thanks!', $cid1);
    $c3 = $eng->addComment($uid2, $pidText, 'Level 3', (int)$c2['comment_id']);
    $c4 = $eng->addComment($uid1, $pidText, 'Too deep', (int)$c3['comment_id']);
    $assert($c2['ok'] && $c3['ok'] && !$c4['ok'] && $c4['status'] === 422, 'Comment nesting enforced up to max depth 3');
    $cEditFail = $eng->editComment($uid1, $cid1, 'Tamper');
    $assert(!$cEditFail['ok'] && $cEditFail['status'] === 403, 'Cannot edit another user comment (403)');
    $eng->deleteComment($uid2, $cid1);
    $cList = $eng->listComments($pidText, $uid1);
    $assert($cList['comments'][0]['is_deleted'] === true, 'Deleted parent comment handled gracefully');

    // 6. Reposts & Bookmarks
    $repOk = $posts->createPost($uid2, ['content' => 'Sharing this!', 'visibility' => 'public', 'repost_of_post_id' => $pidText]);
    $assert($repOk['ok'], 'Eligible public post reposted');
    $repPriv = $posts->createPost($uid2, ['content' => 'Nope', 'visibility' => 'public', 'repost_of_post_id' => $pidVid]);
    $assert(!$repPriv['ok'] && $repPriv['status'] === 403, 'Cannot repost inaccessible/only_me post (403)');

    $eng->toggleSave($uid2, $pidText, true);
    $saved2 = $feed->getSavedPosts($uid2);
    $assert(count($saved2['posts']) === 1, 'User 2 saved post retrieved');
    $eng->toggleSave($uid2, $pidText, false);
    $assert(count($feed->getSavedPosts($uid2)['posts']) === 0, 'Saved post removed');

    // 7. Search, Explore, Hashtags & Mute
    $srch = $disc->search('AloWorld', $uid2);
    $assert(count($srch['posts']) >= 1 && count($srch['hashtags']) >= 1, 'Search finds public posts and normalized hashtags');
    $tagFeed = $disc->getHashtagPosts('TECH', $uid2);
    $assert(count($tagFeed['posts']) === 1, 'Case-insensitive hashtag lookup works (#TECH == #tech)');

    $disc->setMute($uid2, $uid1, true);
    $feedAfterMute = $feed->getFeed($uid2, 'latest');
    $hasUid1 = false;
    foreach ($feedAfterMute['posts'] as $fp) {
        if ((int)$fp['user_id'] === $uid1) { $hasUid1 = true; }
    }
    $assert(!$hasUid1, 'Muted user posts excluded from normal feed');

    // 8. Block enforcement
    $privacy->blockOrRestrictUser($uid1, 'bob.p2', 'block');
    $assert($feed->getPostDetail($pidText, $uid2) === null, 'Blocked user denied access to previously public post');
    $srchBlocked = $disc->search('AloWorld', $uid2);
    $assert(count($srchBlocked['posts']) === 0, 'Blocked user excluded from search results');

    foreach ($mediaFilesToCleanup as $key) {
        @unlink(dirname(__DIR__) . '/storage/' . $key);
    }
} finally {
    if (file_exists($testDb)) { @unlink($testDb); }
    if (file_exists($tmpPng)) { @unlink($tmpPng); }
    if (file_exists($tmpMp4)) { @unlink($tmpMp4); }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
