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
require_once dirname(__DIR__) . '/src/Verification/IdentityVerificationService.php';

use App\Auth\AuthService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Profile\ProfileService;
use App\Support\Outbox;
use App\Support\RateLimiter;
use App\Support\Security;
use App\Verification\IdentityVerificationService;

$testDb = sys_get_temp_dir() . '/gp_step6_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$tmpPng = sys_get_temp_dir() . '/gp_id_doc_' . bin2hex(random_bytes(4)) . '.png';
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
    // Valid 1x1 PNG bytes for finfo MIME check
    file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

    $pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => $testDb]);
    (new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

    $outbox = new Outbox();
    $sessions = new SessionManager($pdo);
    $limiter = new RateLimiter($pdo);
    $auth = new AuthService($pdo, $sessions, $limiter, $outbox);
    $profiles = new ProfileService($pdo, $limiter);
    $verif = new IdentityVerificationService($pdo, $limiter);
    $ctx = ['ip' => '203.0.113.40', 'user_agent' => 'PHPUnit-Custom'];

    $u1 = $auth->register([
        'full_name' => 'Kamrul Islam', 'email' => 'kamrul@example.com',
        'password' => 'StrongPassphrase#808', 'confirm_password' => 'StrongPassphrase#808',
        'date_of_birth' => '1992-01-15', 'terms_accepted' => 1, 'privacy_accepted' => 1,
    ], $ctx);
    $uid = (int)$u1['user_id'];
    $profiles->updateMyProfile($uid, ['username' => 'kamrul.islam']);

    $files = [
        'doc_front' => [
            'name' => 'nid_front.png',
            'type' => 'image/png',
            'tmp_name' => $tmpPng,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmpPng),
        ],
    ];

    // Paid but unapproved verification must NOT grant badge
    $sub = $verif->submitApplication($uid, [
        'country_code' => 'BD',
        'document_type' => 'national_id',
        'legal_full_name' => 'Kamrul Islam',
        'document_number' => '1992000111222',
        'consent_given' => 1,
        'payment_reference' => 'PAY-12345',
        'payment_status' => 'paid',
    ], $files);
    $assert($sub['ok'] && $sub['status'] === 201 && $sub['verification_status'] === 'submitted', 'Verification application submitted (201)');

    $caseId = (int)$sub['case_id'];
    $sumPending = $verif->getStatusSummary($uid);
    $assert($sumPending['identity_verified'] === false && $sumPending['latest_case']['payment_status'] === 'paid', 'Paid but unapproved verification does NOT grant badge');

    // Verify encrypted private document exists and cannot be read as raw PNG
    $docRow = $pdo->query("SELECT encrypted_storage_path FROM identity_verification_documents WHERE case_id = {$caseId}")->fetch();
    $absDoc = dirname(__DIR__) . '/storage/' . $docRow['encrypted_storage_path'];
    $rawStored = file_exists($absDoc) ? file_get_contents($absDoc) : '';
    $assert($rawStored !== '' && !str_contains($rawStored, 'PNG'), 'Private identity document is AES-256-GCM encrypted at rest');
    $decrypted = Security::decrypt($rawStored);
    $assert(str_contains($decrypted, 'PNG'), 'Encrypted private document decrypts cleanly for authorized reviewer');
    @unlink($absDoc);

    // Rejection & Appeal
    $rej = $verif->reviewCase($caseId, 999, 'rejected', 'blurry_document', 'Please upload a clearer photo.');
    $assert($rej['ok'] && $rej['new_status'] === 'rejected', 'Reviewer rejects blurry application');
    $app = $verif->submitAppeal($uid, $caseId, 'Re-checked lighting and ready for review.');
    $assert($app['ok'] && $app['verification_status'] === 'submitted', 'Appeal transitions rejected case back to submitted');

    // Approval grants badge
    $okRev = $verif->reviewCase($caseId, 999, 'approved', '', 'Verified.');
    $assert($okRev['ok'] && $okRev['new_status'] === 'approved', 'Reviewer approves verification case');
    $pub = $profiles->getPublicProfile('kamrul.islam', null);
    $assert($pub['ok'] && $pub['profile']['identity_verified'] === true, 'Approved verification grants Identity Verified badge on public profile');

    // Revocation removes badge immediately
    $rev = $verif->reviewCase($caseId, 999, 'revoked', 'policy_revocation', 'Revoked.');
    $assert($rev['ok'] && $rev['new_status'] === 'revoked', 'Reviewer revokes verification badge');
    $pubRevoked = $profiles->getPublicProfile('kamrul.islam', null);
    $assert($pubRevoked['ok'] && $pubRevoked['profile']['identity_verified'] === false, 'Revoked verification immediately removes public badge');
} finally {
    if (file_exists($testDb)) { @unlink($testDb); }
    if (file_exists($tmpPng)) { @unlink($tmpPng); }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
