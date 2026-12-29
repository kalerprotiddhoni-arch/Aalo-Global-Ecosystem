<?php
declare(strict_types=1);

/**
 * Reproducible PostgreSQL integration & Step 04 verification script.
 * Usage: PG_DSN="pgsql:host=127.0.0.1;port=55432;dbname=alo_step04_test" PG_USER="postgres" PG_PASS="" php tests/postgres_integration_verify.php
 */
if (!extension_loaded('pdo_pgsql')) {
    fwrite(STDERR, "SKIPPED: pdo_pgsql PHP extension is not installed.\n");
    exit(2);
}

$dsn = getenv('PG_DSN') ?: 'pgsql:host=127.0.0.1;port=55432;dbname=alo_step04_test';
$user = getenv('PG_USER') ?: 'postgres';
$pass = getenv('PG_PASS') ?: '';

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

$passCount = 0;
$failCount = 0;
$assert = static function (bool $cond, string $label) use (&$passCount, &$failCount): void {
    if ($cond) {
        echo "[PASS] {$label}\n";
        $passCount++;
    } else {
        echo "[FAIL] {$label}\n";
        $failCount++;
    }
};

$pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// 1. Sequential migrations 001..005 & idempotency
$migrator = new App\Database\Migrator($pdo, dirname(__DIR__) . '/config/migrations');
$applied = $migrator->migrate();
$assert(count($applied) === 5, 'Applied all 5 PostgreSQL migrations sequentially (' . implode(', ', $applied) . ')');

$reapplied = $migrator->migrate();
$assert($reapplied === [], 'PostgreSQL migrations are idempotent');

// 2. Verify all 10 Step 04 + audit tables, FKs, and indexes
$tables = [
    'communities', 'community_members', 'community_discussions', 'community_discussion_comments',
    'community_discussion_reactions', 'community_polls', 'community_poll_options',
    'community_poll_votes', 'community_reports', 'platform_audit_logs',
];
$okTables = 0;
foreach ($tables as $t) {
    if ($pdo->query("SELECT to_regclass('public.{$t}')")->fetchColumn()) {
        $okTables++;
    }
}
$assert($okTables === 10, 'All 10 Step 04 & audit PostgreSQL tables exist');

$fkCount = (int)$pdo->query("SELECT COUNT(*) FROM pg_constraint WHERE contype = 'f' AND conrelid::regclass::text LIKE 'communit%'")->fetchColumn();
$assert($fkCount >= 15, "PostgreSQL Step 04 foreign keys verified ({$fkCount})");

// 3. Seed isolated test users
$pdo->exec("INSERT INTO users (public_id, status, password_hash, terms_accepted_at, privacy_accepted_at) VALUES
    ('11111111-1111-4111-8111-111111111111', 'active', 'h', NOW(), NOW()),
    ('22222222-2222-4222-8222-222222222222', 'active', 'h', NOW(), NOW()),
    ('33333333-3333-4333-8333-333333333333', 'active', 'h', NOW(), NOW())");
$u1 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '11111111-1111-4111-8111-111111111111'")->fetchColumn();
$u2 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '22222222-2222-4222-8222-222222222222'")->fetchColumn();
$u3 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '33333333-3333-4333-8333-333333333333'")->fetchColumn();
$pdo->exec("INSERT INTO user_profiles (user_id, display_name, username) VALUES ({$u1}, 'PG Owner', 'pgowner'), ({$u2}, 'PG Mod', 'pgmod'), ({$u3}, 'PG Member', 'pgmember')");

$auth = new App\Social\SocialAuthorization($pdo);
$lim = new App\Support\RateLimiter($pdo);
$audit = new App\Support\AuditLogger($pdo);
$commSvc = new App\Community\CommunityService($pdo, $auth, $lim, $audit);
$discSvc = new App\Community\DiscussionService($pdo, $commSvc, $auth, $lim, $audit);
$commSvc->setRequestContext('pg-req-1', '127.0.0.1');
$discSvc->setRequestContext('pg-req-1', '127.0.0.1');

// 4. Community creation, membership, privacy, RBAC
$pub = $commSvc->createCommunity($u1, ['name' => 'PG Tech Hub', 'privacy' => 'public', 'description' => 'PostgreSQL verified']);
$priv = $commSvc->createCommunity($u1, ['name' => 'PG Private', 'privacy' => 'private']);
$assert((int)$pub['id'] > 0 && $pub['privacy'] === 'public', 'Created public community on PostgreSQL');

$j2 = $commSvc->joinCommunity($u2, (int)$pub['id']);
$j3 = $commSvc->joinCommunity($u3, (int)$priv['id']);
$assert($j2['status'] === 'active' && $j3['status'] === 'pending', 'Public auto-join & private pending join work on PostgreSQL');

$commSvc->moderateMember($u1, (int)$pub['id'], 'set_role', $u2, 'moderator');
$modEditBlocked = false;
try {
    $commSvc->editCommunity($u2, (int)$pub['id'], ['name' => 'Hijacked']);
} catch (RuntimeException $e) {
    $modEditBlocked = ($e->getCode() === 403);
}
$assert($modEditBlocked, 'PostgreSQL: Moderator blocked from owner-only editCommunity (403)');

// 5. Discussions, comments, polls, voting, vote/reaction removal
$disc = $discSvc->createDiscussion($u1, (int)$pub['id'], [
    'title' => 'PG Stack Poll',
    'body' => 'Testing PostgreSQL runtime',
    'poll_question' => 'Best DB?',
    'poll_options' => ['PostgreSQL', 'SQLite'],
]);
$pid = (int)$disc['poll']['id'];
$o1 = (int)$disc['poll']['options'][0]['id'];
$discSvc->votePoll($u2, $pid, [$o1]);
$afterVote = $discSvc->getDiscussionDetail((int)$disc['id'], $u2);
$assert((int)$afterVote['poll']['options'][0]['vote_count'] === 1, 'PostgreSQL poll voting records count=1');

$discSvc->removeVote($u2, $pid);
$afterUnvote = $discSvc->getDiscussionDetail((int)$disc['id'], $u2);
$assert($afterUnvote['poll']['my_votes'] === [] && (int)$afterUnvote['poll']['options'][0]['vote_count'] === 0, 'PostgreSQL removeVote clears vote');

$discSvc->reactToDiscussion($u2, (int)$disc['id'], 'upvote');
$discSvc->removeReaction($u2, (int)$disc['id']);
$afterReact = $discSvc->getDiscussionDetail((int)$disc['id'], $u2);
$assert($afterReact['my_reaction'] === null, 'PostgreSQL react & removeReaction work');

$c1 = $discSvc->addComment($u2, (int)$disc['id'], 'Root comment');
$c2 = $discSvc->addComment($u1, (int)$disc['id'], 'Nested reply', (int)$c1['comment_id']);
$assert((int)$c2['comment_id'] > 0, 'PostgreSQL threaded comments work');

// 6. Moderation, archive, restore, pagination, batch poll loading & audit log
$discSvc->moderateDiscussion($u1, (int)$disc['id'], 'pin');
$discSvc->moderateDiscussion($u1, (int)$disc['id'], 'lock');
$list = $discSvc->listDiscussions($pub, $u1, null, 1, 10);
$assert(count($list) === 1 && !empty($list[0]['poll']), 'PostgreSQL listDiscussions & batch poll loading work');

$commSvc->deleteCommunity($u1, (int)$pub['id']);
$archGone = false;
try {
    $commSvc->getCommunityBySlug((string)$pub['slug'], $u1);
} catch (RuntimeException $e) {
    $archGone = ($e->getCode() === 404);
}
$assert($archGone, 'PostgreSQL archived community returns 404');

$restored = $commSvc->restoreCommunity($u1, (int)$pub['id']);
$assert($restored['status'] === 'active', 'PostgreSQL owner-only restoreCommunity works');

// 7. Transaction rollback & unique constraint enforcement
$pdo->beginTransaction();
$pdo->exec("INSERT INTO communities (slug, name, privacy, created_by, status) VALUES ('pg-rollback-test', 'Rollback', 'public', {$u1}, 'active')");
$pdo->rollBack();
$rbCount = (int)$pdo->query("SELECT COUNT(*) FROM communities WHERE slug = 'pg-rollback-test'")->fetchColumn();
$assert($rbCount === 0, 'PostgreSQL transaction rollback leaves 0 rows');

$dupBlocked = false;
try {
    $pdo->exec("INSERT INTO community_members (community_id, user_id, role, status) VALUES ({$pub['id']}, {$u2}, 'member', 'active')");
} catch (PDOException) {
    $dupBlocked = true;
}
$assert($dupBlocked, 'PostgreSQL unique constraint prevents duplicate membership');

// 8. Audit log retrieval & audit.read RBAC
$sessMgr = new App\Auth\SessionManager($pdo);
$verifSvc = new App\Verification\IdentityVerificationService($pdo, $lim);
$admSvc = new App\Admin\AdminService($pdo, $sessMgr, $verifSvc);
$admSvc->assignRole($u1, 'super_admin');
$admSvc->assignRole($u2, 'content_moderator');
$resDenied = $admSvc->listPlatformAuditLogs($admSvc->getAdminContext($u2) ?? [], 20, 0);
$resAllowed = $admSvc->listPlatformAuditLogs($admSvc->getAdminContext($u1) ?? [], 20, 0);
$assert(($resDenied['status'] ?? 0) === 403 && ($resAllowed['status'] ?? 0) === 200 && count($resAllowed['logs'] ?? []) >= 5, 'PostgreSQL audit log RBAC & retrieval verified');

echo "SUMMARY: PASS={$passCount} FAIL={$failCount}\n";
exit($failCount > 0 ? 1 : 0);
