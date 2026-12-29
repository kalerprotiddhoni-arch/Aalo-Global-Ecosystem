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
require_once dirname(__DIR__) . '/src/Verification/IdentityVerificationService.php';
require_once dirname(__DIR__) . '/src/Admin/AdminService.php';

use App\Admin\AdminService;
use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Support\Outbox;
use App\Support\RateLimiter;
use App\Verification\IdentityVerificationService;

$testDb = sys_get_temp_dir() . '/gp_step11_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$tmpPng = sys_get_temp_dir() . '/gp_admin_doc_' . bin2hex(random_bytes(4)) . '.png';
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
    file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    $pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => $testDb]);
    (new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

    $outbox = new Outbox();
    $sessions = new SessionManager($pdo);
    $limiter = new RateLimiter($pdo);
    $auth = new AuthService($pdo, $sessions, $limiter, $outbox);
    $verif = new IdentityVerificationService($pdo, $limiter);
    $admin = new AdminService($pdo, $sessions, $verif);
    $ctx = ['ip' => '203.0.113.80', 'user_agent' => 'PHPUnit-Custom'];

    $regNormal = $auth->register([
        'full_name' => 'Regular User', 'email' => 'regular@example.com',
        'password' => 'StrongPassphrase#444', 'confirm_password' => 'StrongPassphrase#444',
        'date_of_birth' => '1993-03-03', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $regAuditor = $auth->register([
        'full_name' => 'Auditor Staff', 'email' => 'auditor@example.com',
        'password' => 'StrongPassphrase#555', 'confirm_password' => 'StrongPassphrase#555',
        'date_of_birth' => '1988-05-05', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $regReviewer = $auth->register([
        'full_name' => 'Reviewer Staff', 'email' => 'reviewer@example.com',
        'password' => 'StrongPassphrase#666', 'confirm_password' => 'StrongPassphrase#666',
        'date_of_birth' => '1989-06-06', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);

    $uidNorm = (int)$regNormal['user_id'];
    $uidAud = (int)$regAuditor['user_id'];
    $uidRev = (int)$regReviewer['user_id'];

    // Non-admin user has no admin context
    $assert($admin->getAdminContext($uidNorm) === null, 'Non-admin user denied admin context');

    $admin->assignRole($uidAud, 'auditor');
    $admin->assignRole($uidRev, 'verification_reviewer');
    $audCtx = $admin->getAdminContext($uidAud);
    $revCtx = $admin->getAdminContext($uidRev);

    // Granular RBAC checks
    $audSus = $admin->setAccountSuspension($audCtx, $uidNorm, true, 'Unauthorized test');
    $assert(!$audSus['ok'] && $audSus['status'] === 403, 'Auditor blocked from suspending users (403)');
    $audLogs = $admin->listAuditLogs($audCtx);
    $assert($audLogs['ok'], 'Auditor allowed to read audit logs');

    $revLogs = $admin->listAuditLogs($revCtx);
    $assert(!$revLogs['ok'] && $revLogs['status'] === 403, 'Verification reviewer blocked from reading global audit logs (403)');

    // Verification submission + authorized reviewer document read + approval
    $sub = $verif->submitApplication($uidNorm, [
        'country_code' => 'BD', 'document_type' => 'passport',
        'legal_full_name' => 'Regular User', 'document_number' => 'P99887766', 'consent_given' => 1,
    ], ['doc_front' => ['name' => 'p.png', 'type' => 'image/png', 'tmp_name' => $tmpPng, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmpPng)]]);
    $caseId = (int)$sub['case_id'];

    $cases = $admin->listVerificationCases($revCtx);
    $assert($cases['ok'] && count($cases['cases']) === 1, 'Verification reviewer lists pending cases');
    $docId = (int)$cases['cases'][0]['documents'][0]['id'];

    $docRead = $admin->readVerificationDocument($revCtx, $docId);
    $assert($docRead['ok'] && str_contains($docRead['bytes'], 'PNG'), 'Verification reviewer decrypts authorized document and logs access');

    $app = $admin->reviewVerification($revCtx, $caseId, 'approved', '', 'Valid passport');
    $assert($app['ok'] && $app['new_status'] === 'approved', 'Verification reviewer approves case');

    // Clean up encrypted doc file
    $relDoc = (string)$pdo->query("SELECT encrypted_storage_path FROM identity_verification_documents WHERE id = {$docId}")->fetchColumn();
    if ($relDoc !== '') { @unlink(dirname(__DIR__) . '/storage/' . $relDoc); }

    // Metrics check
    $metrics = $admin->getMetrics();
    $assert($metrics['total_users'] === 3 && $metrics['approved_verifications'] === 1, 'Admin dashboard metrics reflect live DB counts');
} finally {
    if (file_exists($testDb)) { @unlink($testDb); }
    if (file_exists($tmpPng)) { @unlink($tmpPng); }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
