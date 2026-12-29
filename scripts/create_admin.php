<?php
declare(strict_types=1);

/**
 * CLI helper to promote an existing active user to an Admin RBAC role.
 * Usage: php scripts/create_admin.php <email> [role_key]
 */
require_once dirname(__DIR__) . '/src/Database/Connection.php';
require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Auth/SessionManager.php';
require_once dirname(__DIR__) . '/src/Support/RateLimiter.php';
require_once dirname(__DIR__) . '/src/Verification/IdentityVerificationService.php';
require_once dirname(__DIR__) . '/src/Admin/AdminService.php';

use App\Admin\AdminService;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Support\RateLimiter;
use App\Verification\IdentityVerificationService;

$email = strtolower(trim((string)($argv[1] ?? '')));
$roleKey = trim((string)($argv[2] ?? 'super_admin'));
if ($email === '') {
    fwrite(STDERR, "Usage: php scripts/create_admin.php <email> [role_key]\n");
    exit(1);
}

$pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => dirname(__DIR__) . '/storage/platform.sqlite']);
(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

$st = $pdo->prepare("SELECT user_id FROM user_contacts WHERE contact_type = 'email' AND contact_value = ? LIMIT 1");
$st->execute([$email]);
$uid = (int)$st->fetchColumn();
if (!$uid) {
    fwrite(STDERR, "User not found for email: {$email}\n");
    exit(1);
}

$admin = new AdminService($pdo, new SessionManager($pdo), new IdentityVerificationService($pdo, new RateLimiter($pdo)));
if (!$admin->assignRole($uid, $roleKey)) {
    fwrite(STDERR, "Invalid role key: {$roleKey}\n");
    exit(1);
}

echo "Assigned role '{$roleKey}' to user_id={$uid}\n";
