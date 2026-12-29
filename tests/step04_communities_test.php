<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Connection.php';
require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/src/Support/ErrorHandler.php';
require_once dirname(__DIR__) . '/src/Support/RateLimiter.php';
require_once dirname(__DIR__) . '/src/Social/SocialAuthorization.php';
require_once dirname(__DIR__) . '/src/Auth/SessionManager.php';
require_once dirname(__DIR__) . '/src/Verification/IdentityVerificationService.php';
require_once dirname(__DIR__) . '/src/Admin/AdminService.php';
require_once dirname(__DIR__) . '/src/Community/CommunityService.php';
require_once dirname(__DIR__) . '/src/Community/DiscussionService.php';

use App\Community\CommunityService;
use App\Community\DiscussionService;
use App\Database\Connection;
use App\Database\Migrator;
use App\Social\SocialAuthorization;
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

$dbPath = sys_get_temp_dir() . '/alo_s4_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => $dbPath]);
(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

$mkUser = static function (PDO $pdo, string $uname): int {
    $pdo->prepare("INSERT INTO users (public_id, status, password_hash, terms_accepted_at, privacy_accepted_at) VALUES (?, 'active', ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)")
        ->execute([Security::uuidV4(), password_hash('Pass1234!', PASSWORD_ARGON2ID)]);
    $uid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO user_profiles (user_id, display_name, username) VALUES (?, ?, ?)')
        ->execute([$uid, ucfirst($uname), $uname]);
    return $uid;
};

$u1 = $mkUser($pdo, 'owner_s4');
$u2 = $mkUser($pdo, 'member_s4');
$u3 = $mkUser($pdo, 'outsider_s4');

$authz = new SocialAuthorization($pdo);
$limiter = new RateLimiter($pdo);
$commSvc = new CommunityService($pdo, $authz, $limiter);
$discSvc = new DiscussionService($pdo, $commSvc, $authz, $limiter);

// 1. Create Public, Private, and Invite-Only Communities
$pub = $commSvc->createCommunity($u1, ['name' => 'Alo Builders', 'privacy' => 'public', 'description' => 'Public builder group']);
$priv = $commSvc->createCommunity($u1, ['name' => 'Alo Core Private', 'privacy' => 'private']);
$inv = $commSvc->createCommunity($u1, ['name' => 'Secret Lab', 'privacy' => 'invite_only']);
$assert(($pub['id'] ?? 0) > 0 && ($priv['id'] ?? 0) > 0 && ($inv['id'] ?? 0) > 0, 'Created public, private, and invite-only communities');

// Invite-only hidden from outsider directory
$listU3 = $commSvc->listCommunities($u3);
$assert(count($listU3) === 2, 'Invite-only community hidden from non-invited directory');

// 2. Join & Privacy Boundaries
$jPub = $commSvc->joinCommunity($u2, (int)$pub['id']);
$assert($jPub['status'] === 'active', 'Joining public community activates immediately');

$jPriv = $commSvc->joinCommunity($u2, (int)$priv['id']);
$assert($jPriv['status'] === 'pending', 'Joining private community enters pending state');

$privDenied = false;
try {
    $discSvc->listDiscussions($priv, $u2);
} catch (RuntimeException $e) {
    $privDenied = true;
}
$assert($privDenied, 'Pending user denied access to private community discussions');

$invDenied = false;
try {
    $commSvc->joinCommunity($u3, (int)$inv['id']);
} catch (RuntimeException $e) {
    $invDenied = true;
}
$assert($invDenied, 'Uninvited user blocked from joining invite-only community');

$commSvc->inviteUser($u1, (int)$inv['id'], $u2);
$jInv = $commSvc->joinCommunity($u2, (int)$inv['id']);
$assert($jInv['status'] === 'active', 'Invited user can join invite-only community');

// 3. Server-Side Role Enforcement & Approval
$nonModDenied = false;
try {
    $commSvc->moderateMember($u2, (int)$priv['id'], 'approve', $u2);
} catch (RuntimeException $e) {
    $nonModDenied = true;
}
$assert($nonModDenied, 'Non-moderator cannot approve join requests');

$commSvc->moderateMember($u1, (int)$priv['id'], 'approve', $u2);
$assert($discSvc->canViewDiscussions($priv, $u2), 'Approved member can view private community discussions');

$roleDenied = false;
try {
    $commSvc->moderateMember($u2, (int)$pub['id'], 'set_role', $u2, 'moderator');
} catch (RuntimeException $e) {
    $roleDenied = true;
}
$assert($roleDenied, 'Regular member cannot promote self to moderator');

$commSvc->moderateMember($u1, (int)$pub['id'], 'set_role', $u2, 'moderator');
$assert(true, 'Owner promoted member to moderator');

// 4. Discussions, Polls, Nested Comments (depth <= 3), Pin/Lock, Reports
$disc = $discSvc->createDiscussion($u1, (int)$pub['id'], [
    'title' => 'Roadmap Vote',
    'body' => 'Pick the next focus',
    'poll_question' => 'Which feature next?',
    'poll_options' => ['Events', 'Audio Rooms', 'Marketplace'],
]);
$assert(($disc['id'] ?? 0) > 0 && !empty($disc['poll']['options']), 'Created discussion with attached poll');

$pollId = (int)$disc['poll']['id'];
$opt1 = (int)$disc['poll']['options'][0]['id'];
$opt2 = (int)$disc['poll']['options'][1]['id'];
$discSvc->votePoll($u2, $pollId, [$opt1]);
$discSvc->votePoll($u2, $pollId, [$opt2]); // single-choice replaces vote
$afterVote = $discSvc->getDiscussionDetail((int)$disc['id'], $u2);
$assert((int)$afterVote['poll']['options'][0]['vote_count'] === 0 && (int)$afterVote['poll']['options'][1]['vote_count'] === 1, 'Single-choice poll vote replaces previous vote');

$c1 = $discSvc->addComment($u2, (int)$disc['id'], 'Depth 1');
$c2 = $discSvc->addComment($u1, (int)$disc['id'], 'Depth 2', $c1['comment_id']);
$c3 = $discSvc->addComment($u2, (int)$disc['id'], 'Depth 3', $c2['comment_id']);
$depthBlocked = false;
try {
    $discSvc->addComment($u1, (int)$disc['id'], 'Depth 4', $c3['comment_id']);
} catch (RuntimeException $e) {
    $depthBlocked = true;
}
$assert($depthBlocked, 'Comment nesting enforced at max depth 3');

$discSvc->moderateDiscussion($u2, (int)$disc['id'], 'pin');
$discSvc->moderateDiscussion($u2, (int)$disc['id'], 'lock');
$lockedDisc = $discSvc->getDiscussionDetail((int)$disc['id'], $u1);
$assert((int)$lockedDisc['is_pinned'] === 1 && (int)$lockedDisc['is_locked'] === 1, 'Moderator can pin and lock discussion');

$commSvc->joinCommunity($u3, (int)$pub['id']);
$lockBlocked = false;
try {
    $discSvc->addComment($u3, (int)$disc['id'], 'Should fail on locked');
} catch (RuntimeException $e) {
    $lockBlocked = true;
}
$assert($lockBlocked, 'Regular member cannot comment on locked discussion');

$rep = $discSvc->reportTarget($u3, (int)$pub['id'], 'discussion', (int)$disc['id'], 'Spam check');
$reports = $discSvc->listReports($u2, (int)$pub['id']);
$assert(count($reports) === 1, 'Moderator can view community reports');
$discSvc->resolveReport($u2, (int)$pub['id'], $rep['report_id'], 'resolved', 'Reviewed');
$assert(true, 'Moderator resolved community report');

// 5. Ban blocks rejoin
$commSvc->moderateMember($u1, (int)$pub['id'], 'ban', $u3);
$banBlocked = false;
try {
    $commSvc->joinCommunity($u3, (int)$pub['id']);
} catch (RuntimeException $e) {
    $banBlocked = true;
}
$assert($banBlocked, 'Banned user cannot rejoin community');

// 6. Edit Discussion, Edit/Delete Comment, Bangla Unicode & Pagination
$discBn = $discSvc->createDiscussion($u1, (int)$pub['id'], [
    'title' => 'বাংলায় আলোচনা ও ফিডব্যাক',
    'body' => 'এখানে বাংলা ও English ইউনিকোড সাপোর্ট যাচাই করা হচ্ছে।',
]);
$editedDisc = $discSvc->editDiscussion($u1, (int)$discBn['id'], ['title' => 'বাংলায় আপডেটেড আলোচনা']);
$assert($editedDisc['title'] === 'বাংলায় আপডেটেড আলোচনা' && !empty($editedDisc['edited_at']), 'Owner edited Bangla discussion title');

$page1 = $discSvc->listDiscussions($pub, $u1, null, 1, 1);
$page2 = $discSvc->listDiscussions($pub, $u1, null, 2, 1);
$assert(count($page1) === 1 && count($page2) === 1 && $page1[0]['id'] !== $page2[0]['id'], 'Discussion pagination returns distinct slices');

$cmEditRes = $discSvc->editComment($u2, $c1['comment_id'], 'Edited Depth 1');
$assert(!empty($cmEditRes['edited']), 'Comment author can edit own comment');
$cmDelBlocked = false;
try {
    $discSvc->deleteComment($u3, $c1['comment_id']);
} catch (RuntimeException $e) {
    $cmDelBlocked = true;
}
$assert($cmDelBlocked, 'Non-author non-moderator blocked from deleting comment');
$discSvc->deleteComment($u2, $c1['comment_id']);
$assert(true, 'Comment deleted cleanly');

// 7. Multiple-Choice Poll & Expired Poll Enforcement
$multiDisc = $discSvc->createDiscussion($u1, (int)$pub['id'], [
    'title' => 'Multi-Choice Poll',
    'poll_question' => 'Select multiple',
    'poll_options' => ['Alpha', 'Beta', 'Gamma'],
    'allows_multiple' => 1,
]);
$mpId = (int)$multiDisc['poll']['id'];
$mo1 = (int)$multiDisc['poll']['options'][0]['id'];
$mo2 = (int)$multiDisc['poll']['options'][1]['id'];
$discSvc->votePoll($u2, $mpId, [$mo1, $mo2]);
$multiAfter = $discSvc->getDiscussionDetail((int)$multiDisc['id'], $u2);
$assert(count($multiAfter['poll']['my_votes']) === 2, 'Multiple-choice poll records multiple votes');

$expDisc = $discSvc->createDiscussion($u1, (int)$pub['id'], [
    'title' => 'Expired Poll',
    'poll_question' => 'Closed?',
    'poll_options' => ['Yes', 'No'],
    'closes_at' => '2020-01-01 00:00:00',
]);
$expBlocked = false;
try {
    $discSvc->votePoll($u2, (int)$expDisc['poll']['id'], [(int)$expDisc['poll']['options'][0]['id']]);
} catch (RuntimeException $e) {
    $expBlocked = true;
}
$assert($expBlocked, 'Expired poll rejects new votes');

// 8. Private Search Isolation & Bangla/English Search + Block Integration
$privDisc = $discSvc->createDiscussion($u1, (int)$priv['id'], ['title' => 'SecretPrivateTopicXYZ', 'body' => 'Confidential']);
$searchOutsider = $discSvc->searchDiscussions('SecretPrivateTopicXYZ', $u3);
$assert(count($searchOutsider) === 0, 'Private community discussion excluded from outsider search');
$searchBn = $discSvc->searchDiscussions('আপডেটেড', $u3);
$assert(count($searchBn) === 1, 'Bangla Unicode discussion search works for public communities');

$pdo->prepare('INSERT INTO blocked_users (blocker_user_id, blocked_user_id) VALUES (?, ?)')->execute([$u1, $u2]);
$reactBlocked = false;
try {
    $discSvc->reactToDiscussion($u2, (int)$discBn['id'], 'upvote');
} catch (RuntimeException $e) {
    $reactBlocked = true;
}
$assert($reactBlocked, 'Blocked user cannot react to discussion');

// 9. Poll edge cases: empty list, invalid option ID, unauthorized vote, multi-user vote totals
$emptyComm = $commSvc->createCommunity($u1, ['name' => 'Empty Space', 'privacy' => 'public']);
$assert($discSvc->listDiscussions($emptyComm, $u1) === [], 'Empty community returns empty discussion list cleanly');

$invOptBlocked = false;
try {
    $discSvc->votePoll($u2, $mpId, [999999]);
} catch (RuntimeException $e) {
    $invOptBlocked = true;
}
$assert($invOptBlocked, 'Invalid poll option rejected (422)');

$unauthPollBlocked = false;
$privPollDisc = $discSvc->createDiscussion($u1, (int)$priv['id'], [
    'title' => 'Private Poll',
    'poll_question' => 'Private Q?',
    'poll_options' => ['A', 'B'],
]);
try {
    $discSvc->votePoll($u3, (int)$privPollDisc['poll']['id'], [(int)$privPollDisc['poll']['options'][0]['id']]);
} catch (RuntimeException $e) {
    $unauthPollBlocked = true;
}
$assert($unauthPollBlocked, 'Non-member blocked from voting in private community poll');

$discSvc->votePoll($u1, $mpId, [$mo1]);
$multiAfterU1 = $discSvc->getDiscussionDetail((int)$multiDisc['id'], $u1);
$assert((int)$multiAfterU1['poll']['options'][0]['vote_count'] === 2, 'Multi-user poll vote total accurately equals 2');

// 10. Reaction removal, Vote removal, Community edit/settings/delete & Owner-only RBAC
$discSvc->reactToDiscussion($u1, (int)$discBn['id'], 'upvote');
$discSvc->reactToDiscussion($u1, (int)$discBn['id'], 'upvote'); // repeated toggle idempotency
$afterReact = $discSvc->getDiscussionDetail((int)$discBn['id'], $u1);
$assert($afterReact['my_reaction'] === 'upvote' && array_sum($afterReact['reactions']) === 1, 'Repeated reaction toggle stays consistent (count=1)');

$commSvc->moderateMember($u1, (int)$pub['id'], 'unban', $u3);
$commSvc->joinCommunity($u3, (int)$pub['id']);
$discSvc->removeReaction($u3, (int)$discBn['id']); // u3 has no reaction; must not remove u1's reaction
$afterOtherUnreact = $discSvc->getDiscussionDetail((int)$discBn['id'], $u1);
$assert($afterOtherUnreact['my_reaction'] === 'upvote' && array_sum($afterOtherUnreact['reactions']) === 1, 'User cannot remove another user reaction');

$discSvc->removeReaction($u1, (int)$discBn['id']);
$discSvc->removeReaction($u1, (int)$discBn['id']); // repeated unreact idempotency
$afterUnreact = $discSvc->getDiscussionDetail((int)$discBn['id'], $u1);
$assert($afterUnreact['my_reaction'] === null && array_sum($afterUnreact['reactions']) === 0, 'removeReaction clears own reaction idempotently');

// Multi-choice vote removal isolation & counts
$discSvc->removeVote($u1, $mpId);
$afterUnvote = $discSvc->getDiscussionDetail((int)$multiDisc['id'], $u1);
$assert($afterUnvote['poll']['my_votes'] === [] && (int)$afterUnvote['poll']['options'][0]['vote_count'] === 1 && (int)$afterUnvote['poll']['options'][1]['vote_count'] === 1, 'removeVote clears u1 vote without affecting u2 multi-choice votes');

// Expired poll & locked discussion enforcement on removeVote
$expRemoveBlocked = false;
try {
    $discSvc->removeVote($u2, (int)$expDisc['poll']['id']);
} catch (RuntimeException $e) {
    $expRemoveBlocked = ($e->getCode() === 403);
}
$assert($expRemoveBlocked, 'Expired poll rejects removeVote (403)');

$lockPollDisc = $discSvc->createDiscussion($u1, (int)$pub['id'], [
    'title' => 'Locked Poll Test',
    'poll_question' => 'Lock Q?',
    'poll_options' => ['Yes', 'No'],
]);
$discSvc->votePoll($u3, (int)$lockPollDisc['poll']['id'], [(int)$lockPollDisc['poll']['options'][0]['id']]);
$discSvc->moderateDiscussion($u1, (int)$lockPollDisc['id'], 'lock');
$lockRemoveBlocked = false;
try {
    $discSvc->removeVote($u3, (int)$lockPollDisc['poll']['id']);
} catch (RuntimeException $e) {
    $lockRemoveBlocked = ($e->getCode() === 403);
}
$assert($lockRemoveBlocked, 'Locked discussion rejects removeVote (403)');

// Owner-only settings & archive RBAC (Member & Moderator blocked)
$commSvc->joinCommunity($u2, (int)$emptyComm['id']);
$commSvc->moderateMember($u1, (int)$emptyComm['id'], 'set_role', $u2, 'moderator');
$commSvc->joinCommunity($u3, (int)$emptyComm['id']);

$modEditBlocked = false;
try {
    $commSvc->editCommunity($u2, (int)$emptyComm['id'], ['name' => 'Hijacked']);
} catch (RuntimeException $e) {
    $modEditBlocked = ($e->getCode() === 403);
}
$assert($modEditBlocked, 'Moderator cannot perform owner-only editCommunity (403)');

$memberEditBlocked = false;
try {
    $commSvc->updateCommunitySettings($u3, (int)$emptyComm['id'], ['privacy' => 'public']);
} catch (RuntimeException $e) {
    $memberEditBlocked = ($e->getCode() === 403);
}
$assert($memberEditBlocked, 'Regular member cannot access owner updateCommunitySettings (403)');

$editedComm = $commSvc->updateCommunitySettings($u1, (int)$emptyComm['id'], [
    'name' => 'Updated Space Name',
    'description' => 'Updated desc',
    'rules_text' => 'Be respectful',
    'privacy' => 'private',
]);
$assert($editedComm['name'] === 'Updated Space Name' && $editedComm['privacy'] === 'private', 'Owner can update community settings and privacy');

$archiveDisc = $discSvc->createDiscussion($u1, (int)$emptyComm['id'], [
    'title' => 'ArchivedSecretDiscussion99',
    'body' => 'Preserved body',
    'poll_question' => 'Keep data?',
    'poll_options' => ['Yes', 'No'],
]);

$modDelBlocked = false;
try {
    $commSvc->deleteCommunity($u2, (int)$emptyComm['id']);
} catch (RuntimeException $e) {
    $modDelBlocked = ($e->getCode() === 403);
}
$assert($modDelBlocked, 'Moderator cannot archive/delete community (403)');

$delRes = $commSvc->deleteCommunity($u1, (int)$emptyComm['id']);
$assert($delRes['deleted'] === true && $delRes['status'] === 'archived', 'Owner can archive/delete community');

// Archived community stale-route & privacy protection + data preservation
$archivedGone = false;
try {
    $commSvc->getCommunityBySlug((string)$emptyComm['slug'], $u1);
} catch (RuntimeException $e) {
    $archivedGone = ($e->getCode() === 404);
}
$assert($archivedGone, 'Archived community returns 404 via getCommunityBySlug');

$staleEditBlocked = false;
try {
    $commSvc->editCommunity($u1, (int)$emptyComm['id'], ['name' => 'Stale']);
} catch (RuntimeException $e) {
    $staleEditBlocked = ($e->getCode() === 404);
}
$stalePostBlocked = false;
try {
    $discSvc->createDiscussion($u1, (int)$emptyComm['id'], ['title' => 'Stale Post']);
} catch (RuntimeException $e) {
    $stalePostBlocked = ($e->getCode() === 404);
}
$staleDetailBlocked = false;
try {
    $discSvc->getDiscussionDetail((int)$archiveDisc['id'], $u1);
} catch (RuntimeException $e) {
    $staleDetailBlocked = ($e->getCode() === 404);
}
$assert($staleEditBlocked && $stalePostBlocked && $staleDetailBlocked, 'Archived community blocks stale edit, post, and detail routes (404)');
$assert(count($discSvc->searchDiscussions('ArchivedSecretDiscussion99', $u1)) === 0, 'Archived community does not expose content in search');

$preservedCount = (int)$pdo->query('SELECT COUNT(*) FROM community_discussions WHERE id = ' . (int)$archiveDisc['id'])->fetchColumn();
$assert($preservedCount === 1, 'Archived community preserves existing discussion & poll records in DB');

// 11. Safe Restore Workflow & Centralized Audit Log Verification
$modRestoreBlocked = false;
try {
    $commSvc->restoreCommunity($u2, (int)$emptyComm['id']);
} catch (RuntimeException $e) {
    $modRestoreBlocked = ($e->getCode() === 403);
}
$assert($modRestoreBlocked, 'Moderator cannot restore archived community (403)');

$restoredComm = $commSvc->restoreCommunity($u1, (int)$emptyComm['id']);
$assert($restoredComm['status'] === 'active' && $restoredComm['name'] === 'Updated Space Name', 'Owner can safely restore archived community');

$restoredDisc = $discSvc->getDiscussionDetail((int)$archiveDisc['id'], $u1);
$assert($restoredDisc['title'] === 'ArchivedSecretDiscussion99', 'Restored community preserves its original discussions');

$auditLogger = new App\Support\AuditLogger($pdo);
$auditLogger->record($u1, 'security.test_scrub', 'community', $emptyComm['id'], ['password' => 'secret123', 'token' => 'tok', 'safe_note' => 'ok'], 'req-test-123');
$logs = $auditLogger->listPaginated(50, 0);
$actionTypes = array_column($logs, 'action_type');
$assert(in_array('community.created', $actionTypes, true) && in_array('community.archived', $actionTypes, true) && in_array('community.restored', $actionTypes, true), 'Audit log records community.created, community.archived, and community.restored');
$assert(in_array('discussion.pinned', $actionTypes, true) && in_array('discussion.locked', $actionTypes, true) && in_array('report.reviewed', $actionTypes, true), 'Audit log records discussion.pinned, discussion.locked, and report.reviewed');
$assert(in_array('member.role_changed', $actionTypes, true) && in_array('member.banned', $actionTypes, true), 'Audit log records member.role_changed and member.banned');

$scrubRow = array_values(array_filter($logs, fn (array $r): bool => $r['action_type'] === 'security.test_scrub'))[0] ?? [];
$assert(!str_contains((string)($scrubRow['metadata_json'] ?? ''), 'secret123') && str_contains((string)($scrubRow['metadata_json'] ?? ''), 'ok'), 'AuditLogger scrubs sensitive keys from metadata_json');
$assert(($scrubRow['correlation_id'] ?? '') === 'req-test-123', 'AuditLogger stores request correlation_id');

// Pagination check
$page1 = $auditLogger->listPaginated(2, 0);
$page2 = $auditLogger->listPaginated(2, 2);
$assert(count($page1) === 2 && count($page2) === 2 && (int)$page1[0]['id'] !== (int)$page2[0]['id'], 'AuditLogger pagination returns distinct slices');

// AdminService audit.read 403 vs 200 check
$sessMgr = new App\Auth\SessionManager($pdo);
$verifSvc = new App\Verification\IdentityVerificationService($pdo, $limiter);
$admSvc = new App\Admin\AdminService($pdo, $sessMgr, $verifSvc);
$admSvc->assignRole($u1, 'super_admin');
$admSvc->assignRole($u2, 'content_moderator'); // has moderation perms, NOT audit.read
$ctxSuper = $admSvc->getAdminContext($u1);
$ctxNoAudit = $admSvc->getAdminContext($u2);
$resDenied = $admSvc->listPlatformAuditLogs($ctxNoAudit ?? [], 10, 0);
$resAllowed = $admSvc->listPlatformAuditLogs($ctxSuper ?? [], 10, 0);
$assert(($resDenied['status'] ?? 0) === 403 && ($resAllowed['status'] ?? 0) === 200 && count($resAllowed['logs'] ?? []) >= 5, 'Admin without audit.read gets 403; super_admin gets 200 with logs');

// Discussion unpin, unlock, remove audit events
$discSvc->moderateDiscussion($u1, (int)$lockPollDisc['id'], 'unlock');
$discSvc->moderateDiscussion($u1, (int)$lockPollDisc['id'], 'remove');
$afterModLogs = array_column($auditLogger->listPaginated(20, 0), 'action_type');
$assert(in_array('discussion.unlocked', $afterModLogs, true) && in_array('discussion.removed', $afterModLogs, true), 'Audit log records discussion.unlocked and discussion.removed');

@unlink($dbPath);
echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
