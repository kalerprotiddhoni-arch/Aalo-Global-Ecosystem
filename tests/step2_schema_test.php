<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Connection.php';
require_once dirname(__DIR__) . '/src/Database/Migrator.php';

use App\Database\Connection;
use App\Database\Migrator;

$testDb = sys_get_temp_dir() . '/gp_step2_test_' . bin2hex(random_bytes(4)) . '.sqlite';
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
    $migrator = new Migrator($pdo, dirname(__DIR__) . '/config/migrations');

    $applied1 = $migrator->migrate();
    $assert(in_array('001_phase01_foundation.sql', $applied1, true) && in_array('002_phase02_social_core.sql', $applied1, true) && in_array('003_phase03_messaging_media_calling.sql', $applied1, true), 'Initial migration applies Phase 01, Phase 02, and Phase 03 SQL files');

    $applied2 = $migrator->migrate();
    $assert($applied2 === [], 'Migration runner is idempotent on re-run');

    $requiredTables = [
        'users', 'user_profiles', 'user_usernames', 'user_contacts', 'contact_verifications',
        'user_password_history', 'user_sessions', 'user_devices', 'user_passkeys',
        'user_two_factor', 'user_recovery_codes', 'user_privacy_settings', 'user_notification_settings',
        'identity_verification_cases', 'identity_verification_documents', 'identity_verification_events',
        'account_recovery_requests', 'data_export_requests', 'account_deletion_requests',
        'blocked_users', 'security_events', 'admin_users', 'admin_roles', 'admin_permissions',
        'admin_audit_logs', 'notifications', 'user_follows', 'media_files', 'rate_limits',
    ];

    $existing = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff($requiredTables, $existing);
    $assert($missing === [], 'All 29 Phase 01 tables exist (missing: ' . implode(',', $missing) . ')');

    $rolesCount = (int)$pdo->query("SELECT COUNT(*) FROM admin_roles")->fetchColumn();
    $assert($rolesCount === 6, '6 Admin RBAC roles seeded');

    $permsCount = (int)$pdo->query("SELECT COUNT(*) FROM admin_permissions")->fetchColumn();
    $assert($permsCount >= 18, 'Granular admin permissions seeded');

    // Foreign key enforcement check
    $fkFailed = false;
    try {
        $pdo->exec("INSERT INTO user_profiles (user_id, display_name) VALUES (99999, 'Orphan')");
    } catch (Throwable $e) {
        $fkFailed = true;
    }
    $assert($fkFailed, 'Foreign key constraint blocks orphan user_profiles row');

    // Argon2id check
    $assert(defined('PASSWORD_ARGON2ID'), 'PHP PASSWORD_ARGON2ID constant is available');
} finally {
    if (file_exists($testDb)) {
        @unlink($testDb);
    }
}

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
