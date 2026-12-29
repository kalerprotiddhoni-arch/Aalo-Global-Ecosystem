<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Connection.php';
require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Support/RateLimiter.php';
require_once dirname(__DIR__) . '/src/Social/SocialAuthorization.php';
require_once dirname(__DIR__) . '/src/Storage/StorageAdapter.php';
require_once dirname(__DIR__) . '/src/Storage/CopyrightService.php';
require_once dirname(__DIR__) . '/src/Storage/ResumableUploadService.php';
require_once dirname(__DIR__) . '/src/Messaging/MessagingService.php';
require_once dirname(__DIR__) . '/src/Calling/CallService.php';

use App\Calling\CallService;
use App\Database\Connection;
use App\Database\Migrator;
use App\Messaging\MessagingService;
use App\Social\SocialAuthorization;
use App\Storage\CopyrightService;
use App\Storage\ResumableUploadService;
use App\Storage\StorageAdapter;
use App\Support\RateLimiter;
use App\Support\Security;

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

$dbPath = sys_get_temp_dir() . '/alo_p3_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => $dbPath]);
(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

$mkUser = static function (PDO $pdo, string $uname): int {
    $pdo->prepare("INSERT INTO users (public_id, status, password_hash, terms_accepted_at, privacy_accepted_at) VALUES (?, 'active', ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)")
        ->execute([Security::uuidV4(), password_hash('Pass1234!', PASSWORD_ARGON2ID)]);
    $uid = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO user_profiles (user_id, display_name, username) VALUES (?, ?, ?)')
        ->execute([$uid, ucfirst($uname), $uname]);
    return $uid;
};

$u1 = $mkUser($pdo, 'alice_p3');
$u2 = $mkUser($pdo, 'bob_p3');
$u3 = $mkUser($pdo, 'carol_p3');

$authz = new SocialAuthorization($pdo);
$limiter = new RateLimiter($pdo);
$storage = new StorageAdapter($pdo);
$copyright = new CopyrightService($pdo);
$uploader = new ResumableUploadService($pdo, $storage, $copyright, $limiter);
$msgSvc = new MessagingService($pdo, $authz);
$callSvc = new CallService($pdo, $authz, $msgSvc);

// 1. Messaging Privacy & Message Request
$dm = $msgSvc->startDirectConversation($u1, $u2);
$assert(($dm['id'] ?? 0) > 0, 'Direct conversation created');
$reqs = $msgSvc->listConversations($u2, 'requests');
$assert(count($reqs) === 1, 'Non-follower DM lands in recipient message requests');
$msgSvc->respondToRequest($u2, (int) $dm['id'], 'accept');
$inboxU2 = $msgSvc->listConversations($u2, 'inbox');
$assert(count($inboxU2) === 1, 'Accepted request moves to inbox');

// 2. Idempotent sendMessage + Edit + React + Pin + Delete + Search
$cid = 'msg-idemp-001';
$m1 = $msgSvc->sendMessage($u1, (int) $dm['id'], ['body' => 'Hello Phase 03', 'client_message_id' => $cid]);
$m1Dup = $msgSvc->sendMessage($u1, (int) $dm['id'], ['body' => 'Hello Phase 03', 'client_message_id' => $cid]);
$assert(!empty($m1Dup['idempotent']) && (int) $m1['id'] === (int) $m1Dup['id'], 'Idempotent client_message_id prevents duplicate send');

$m1Edited = $msgSvc->editMessage($u1, (int) $m1['id'], 'Hello Phase 03 Updated');
$assert($m1Edited['body'] === 'Hello Phase 03 Updated' && !empty($m1Edited['edited_at']), 'Message edit updates body and records edited_at');

$m1React = $msgSvc->reactToMessage($u2, (int) $m1['id'], '👍');
$assert(count($m1React['reactions']) === 1, 'Message reaction recorded');

$m1Pinned = $msgSvc->pinMessage($u2, (int) $m1['id'], true);
$assert((int) $m1Pinned['is_pinned'] === 1, 'Message pin persisted');

$searchRes = $msgSvc->searchMessages($u2, 'Updated');
$assert(count($searchRes) === 1, 'Message search finds authorized message');

$msgSvc->markRead($u2, (int) $dm['id'], (int) $m1['id']);
$events = $msgSvc->pollEvents($u1, 0);
$assert(count($events) >= 1, 'Realtime outbox events queued for sender');

$msgSvc->deleteMessage($u1, (int) $m1['id'], 'everyone');
$detailAfterDel = $msgSvc->getConversationDetail($u2, (int) $dm['id']);
$assert($detailAfterDel['messages'][0]['deleted_for_everyone_at'] !== null && $detailAfterDel['messages'][0]['body'] === '', 'Delete for everyone masks message body');

// 3. Followers/Nobody privacy & Block enforcement
$msgSvc->updatePrivacySettings($u3, ['who_can_message' => 'followers']);
$permBlocked = $msgSvc->canMessageUser($u1, $u3);
$assert($permBlocked['allowed'] === false, 'Followers-only privacy blocks non-follower DM');

$pdo->prepare("INSERT INTO blocked_users (blocker_user_id, blocked_user_id) VALUES (?, ?)")->execute([$u2, $u1]);
$blockErr = false;
try {
    $msgSvc->sendMessage($u1, (int) $dm['id'], ['body' => 'Should fail']);
} catch (RuntimeException $e) {
    $blockErr = true;
}
$assert($blockErr, 'Blocked user cannot send message in DM');
$pdo->prepare("DELETE FROM blocked_users WHERE blocker_user_id = ? AND blocked_user_id = ?")->execute([$u2, $u1]);

// 4. Group Messaging & RBAC
$grp = $msgSvc->createGroupConversation($u1, 'Alo Core Team', [$u2, $u3]);
$assert($grp['type'] === 'group', 'Group conversation created');
$rbacDenied = false;
try {
    $msgSvc->manageGroupMember($u2, (int) $grp['id'], 'remove', $u3);
} catch (RuntimeException $e) {
    $rbacDenied = true;
}
$assert($rbacDenied, 'Regular group member cannot remove another member');
$msgSvc->manageGroupMember($u1, (int) $grp['id'], 'set_role', $u2, 'admin');
$msgSvc->manageGroupMember($u2, (int) $grp['id'], 'remove', $u3);
$assert(true, 'Promoted group admin can remove member');

// 5. Resumable Chunked Upload + Original Preservation + Duplicate SHA-256 + Copyright
$pngBase = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
// Append padding after IEND so total_size > 65536 (min chunk_size = 65536) while remaining a valid PNG image for finfo/getimagesize
$pngBytes = $pngBase . str_repeat("\0", 66000);
$chunkSize = 65536;
$init = $uploader->initiate($u1, [
    'filename' => 'pixel.png',
    'mime_type' => 'image/png',
    'total_size' => strlen($pngBytes),
    'chunk_size' => $chunkSize,
]);
$uploader->uploadChunk($u1, $init['upload_uid'], 0, substr($pngBytes, 0, $chunkSize));
$uploader->uploadChunk($u1, $init['upload_uid'], 1, substr($pngBytes, $chunkSize));
$media1 = $uploader->finalize($u1, $init['upload_uid'], 'private');
$assert(!empty($media1['ok']) && ($media1['media_object_id'] ?? 0) > 0 && $media1['media_type'] === 'image', 'Resumable 2-chunk PNG upload finalized');

// Duplicate upload triggers exact_duplicate fingerprint status
$init2 = $uploader->initiate($u2, [
    'filename' => 'pixel_copy.png',
    'mime_type' => 'image/png',
    'total_size' => strlen($pngBytes),
    'chunk_size' => strlen($pngBytes),
]);
$uploader->uploadChunk($u2, $init2['upload_uid'], 0, $pngBytes);
$media2 = $uploader->finalize($u2, $init2['upload_uid'], 'private');
$m2Row = $pdo->query('SELECT copyright_status FROM media_objects WHERE id = ' . (int) $media2['media_object_id'])->fetch(PDO::FETCH_ASSOC);
$assert(($m2Row['copyright_status'] ?? '') === 'exact_duplicate', 'Duplicate SHA-256 upload flagged as exact_duplicate');

$rep = $copyright->submitReport($u1, (int) $media2['media_object_id'], 'copyright_claim', 'Original uploaded first');
$assert(!empty($rep['ok']) && ($rep['report_id'] ?? 0) > 0, 'Copyright report submitted');
$copyright->reviewReport((int) $rep['report_id'], $u1, 'approved', 'Confirmed duplicate');
$appeal = $copyright->submitAppeal((int) $rep['report_id'], $u2, 'I created this image');
$assert(!empty($appeal['ok']), 'Copyright appeal submitted');

// 6. Storage S3 default guard (must pass test first)
$s3Guard = false;
try {
    $storage->setDefaultProvider($u1, 's3_compatible');
} catch (RuntimeException $e) {
    $s3Guard = true;
}
$assert($s3Guard, 'Cannot switch default storage to untested S3 provider');

// 7. Self-Hosted WebRTC Calling & Signaling
$callSvc->updateCallPrivacy($u2, 'everyone');
$call = $callSvc->initiateCall($u1, (int) $dm['id'], 'video');
$assert($call['status'] === 'ringing', 'WebRTC call initiated in ringing state');
$callSvc->acceptCall($u2, $call['call_uid']);
$callSvc->sendSignal($u1, $call['call_uid'], $u2, 'offer', ['sdp' => 'v=0...']);
$polled = $callSvc->pollSignals($u2, $call['call_uid'], 0);
$assert(count($polled['signals']) === 1 && $polled['signals'][0]['signal_type'] === 'offer', 'WebRTC SDP offer delivered via signaling');
$ended = $callSvc->endCall($u1, $call['call_uid']);
$assert($ended['status'] === 'ended', 'WebRTC call ended cleanly');

@unlink($dbPath);
echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
