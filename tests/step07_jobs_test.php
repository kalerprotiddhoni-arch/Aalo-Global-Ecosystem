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
require_once dirname(__DIR__) . '/src/Jobs/JobPortalService.php';

use App\Business\BusinessPageService;
use App\Database\Migrator;
use App\Jobs\JobPortalService;
use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;

$pass = 0; $fail = 0;
$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) { echo "[PASS] {$label}\n"; $pass++; }
    else { echo "[FAIL] {$label}\n"; $fail++; }
};

$pgDsn = getenv('PG_DSN') ?: '';
$dbPath = null;
if ($pgDsn !== '') {
    $pdo = new PDO($pgDsn, getenv('PG_USER') ?: 'postgres', getenv('PG_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} else {
    $dbPath = sys_get_temp_dir() . '/step07_test_' . bin2hex(random_bytes(4)) . '.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
}

(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

$sfx = bin2hex(random_bytes(4));
$u1Uuid = '4444aaaa-' . substr($sfx, 0, 4) . '-4444-8444-' . $sfx . '1111';
$u2Uuid = '5555bbbb-' . substr($sfx, 0, 4) . '-4555-8555-' . $sfx . '2222';
$u3Uuid = '6666cccc-' . substr($sfx, 0, 4) . '-4666-8666-' . $sfx . '3333';
$pdo->exec("INSERT INTO users (public_id, status, password_hash, terms_accepted_at, privacy_accepted_at) VALUES
    ('{$u1Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('{$u2Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('{$u3Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
$u1 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u1Uuid}'")->fetchColumn();
$u2 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u2Uuid}'")->fetchColumn();
$u3 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u3Uuid}'")->fetchColumn();
$pdo->exec("INSERT INTO user_profiles (user_id, display_name, username) VALUES ({$u1}, 'Employer One', 'emp1_{$sfx}'), ({$u2}, 'Candidate Two', 'cand2_{$sfx}'), ({$u3}, 'Stranger Three', 'stranger3_{$sfx}')");

$auth = new SocialAuthorization($pdo);
$lim = new RateLimiter($pdo);
$audit = new AuditLogger($pdo);
$bp = new BusinessPageService($pdo, $auth, $lim, $audit);
$jobs = new JobPortalService($pdo, $auth, $lim, $audit);
$jobs->setRequestContext('step07-req-1', '127.0.0.1');

// 1. Business Page RBAC & Salary Validation
$page = $bp->createPage($u1, ['name' => 'Alo Careers Org ' . $sfx, 'page_type' => 'business']);
$unauthPageLink = false;
try {
    $jobs->createJob($u2, ['title' => 'Fake Job', 'company_name' => 'X', 'business_page_id' => (int)$page['id']]);
} catch (RuntimeException $e) {
    $unauthPageLink = ($e->getCode() === 403);
}
$assert($unauthPageLink, 'Non-admin blocked from linking job to another user business page (403)');

$badSalary = false;
try {
    $jobs->createJob($u1, ['title' => 'Bad Salary', 'company_name' => 'Alo', 'salary_min_cents' => 500000, 'salary_max_cents' => 100000]);
} catch (RuntimeException $e) {
    $badSalary = ($e->getCode() === 422);
}
$assert($badSalary, 'Salary max < min rejected (422)');

// 2. Job Creation & Bangla/English Search
$job = $jobs->createJob($u1, [
    'title' => 'Senior Backend Engineer (বাংলা)',
    'company_name' => 'Alo Labs ' . $sfx,
    'business_page_id' => (int)$page['id'],
    'location' => 'Dhaka / Remote',
    'work_mode' => 'remote',
    'employment_type' => 'full_time',
    'salary_min_cents' => 120000,
    'salary_max_cents' => 240000,
    'currency' => 'USD',
    'description' => 'Build distributed PHP & PostgreSQL systems.',
]);
$assert((int)$job['id'] > 0 && $job['status'] === 'open', 'Employer created open job posting');
$foundBangla = array_filter($jobs->listJobs('বাংলা', 'remote'), static fn($r) => (int)$r['id'] === (int)$job['id']);
$assert(count($foundBangla) === 1, 'Bangla Unicode + work_mode job search works');

// 3. Save/Unsave & Self-Apply & XSS URL Block
$s1 = $jobs->toggleSaveJob($u2, (int)$job['id']);
$assert($s1['saved'] === true && count($jobs->listSavedJobs($u2)) >= 1, 'Candidate saved job posting');

$selfApplyBlocked = false;
try {
    $jobs->applyToJob($u1, (int)$job['id'], ['cover_note' => 'Me']);
} catch (RuntimeException $e) {
    $selfApplyBlocked = ($e->getCode() === 422);
}
$assert($selfApplyBlocked, 'Employer blocked from applying to own job (422)');

$xssUrlBlocked = false;
try {
    $jobs->applyToJob($u2, (int)$job['id'], ['cover_note' => 'Hi', 'portfolio_url' => 'javascript:alert(1)']);
} catch (RuntimeException $e) {
    $xssUrlBlocked = ($e->getCode() === 422);
}
$assert($xssUrlBlocked, 'javascript: portfolio URL rejected (422)');

// 4. Application Submission, Duplicate Block & IDOR
$app = $jobs->applyToJob($u2, (int)$job['id'], ['cover_note' => '7 years PHP experience', 'portfolio_url' => 'https://example.com/cv']);
$assert((int)$app['id'] > 0 && $app['status'] === 'submitted', 'Candidate submitted job application');

$dupBlocked = false;
try {
    $jobs->applyToJob($u2, (int)$job['id'], ['cover_note' => 'Again']);
} catch (RuntimeException $e) {
    $dupBlocked = ($e->getCode() === 409);
}
$assert($dupBlocked, 'Duplicate application rejected (409)');

$dashIdor = false;
try {
    $jobs->getEmployerDashboard($u3, (int)$job['id']);
} catch (RuntimeException $e) {
    $dashIdor = ($e->getCode() === 403);
}
$assert($dashIdor, 'Non-employer blocked from applicant dashboard (403 IDOR)');

$candStatusBlocked = false;
try {
    $jobs->updateApplicationStatus($u2, (int)$app['id'], 'offered');
} catch (RuntimeException $e) {
    $candStatusBlocked = ($e->getCode() === 403);
}
$assert($candStatusBlocked, 'Applicant blocked from self-updating status to offered (403)');

$updApp = $jobs->updateApplicationStatus($u1, (int)$app['id'], 'shortlisted');
$assert($updApp['status'] === 'shortlisted', 'Employer shortlisted applicant');

$dash = $jobs->getEmployerDashboard($u1, (int)$job['id']);
$assert($dash['metrics']['total_applications'] === 1 && $dash['metrics']['shortlisted_or_beyond'] === 1, 'Employer dashboard metrics accurate');

// 5. Withdraw & Close Job & Audit Logs
$w = $jobs->withdrawApplication($u2, (int)$app['id']);
$assert($w['status'] === 'withdrawn', 'Applicant withdrew application');

$closed = $jobs->updateJob($u1, (int)$job['id'], ['status' => 'closed']);
$assert($closed['status'] === 'closed', 'Employer closed job posting');

$closedHidden = false;
try {
    $jobs->getJobBySlug((string)$job['slug'], $u3);
} catch (RuntimeException $e) {
    $closedHidden = ($e->getCode() === 404);
}
$assert($closedHidden, 'Closed job returns 404 to non-owners');

$logs = array_column($audit->listPaginated(30, 0), 'action_type');
$assert(in_array('jobs.job_created', $logs, true) && in_array('jobs.application_submitted', $logs, true) && in_array('jobs.application_status_updated', $logs, true), 'Step 07 actions recorded in platform_audit_logs');

if ($dbPath !== null) {
    @unlink($dbPath);
}
echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
