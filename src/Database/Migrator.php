<?php
declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

/**
 * Idempotent SQL migration runner with schema_migrations tracking and default RBAC seeding.
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $migrationsDir)
    {
    }

    public function migrate(): array
    {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version TEXT PRIMARY KEY,
                applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $applied = $this->pdo->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN);
        $appliedMap = array_flip($applied ?: []);
        $newlyApplied = [];

        $files = glob(rtrim($this->migrationsDir, '/\\') . '/*.sql') ?: [];
        sort($files);
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        foreach ($files as $file) {
            $base = basename($file);
            if ($driver === 'sqlite' && str_ends_with($base, '_postgres.sql')) {
                continue;
            }
            if ($driver === 'pgsql' && !str_ends_with($base, '_postgres.sql')) {
                continue;
            }
            if (isset($appliedMap[$base])) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException("Unable to read migration: {$base}");
            }

            $this->pdo->beginTransaction();
            try {
                foreach ($this->splitStatements($sql) as $stmt) {
                    $this->pdo->exec($stmt);
                }
                $ins = $this->pdo->prepare("INSERT INTO schema_migrations (version) VALUES (?)");
                $ins->execute([$base]);
                $this->pdo->commit();
                $newlyApplied[] = $base;
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }

        $this->seedAdminRoles();
        return $newlyApplied;
    }

    private function splitStatements(string $sql): array
    {
        $lines = preg_split('/\R/', $sql) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $clean[] = $line;
        }
        $joined = implode("\n", $clean);
        return array_values(array_filter(array_map('trim', explode(';', $joined)), static fn(string $s): bool => $s !== ''));
    }

    private function seedAdminRoles(): void
    {
        $roles = [
            ['super_admin', 'Super Admin', 'Full platform administration and role assignment'],
            ['user_support', 'User Support', 'Search users, view authorized metadata, handle support tickets'],
            ['verification_reviewer', 'Verification Reviewer', 'Review identity verification cases and authorized documents'],
            ['security_admin', 'Security Admin', 'Review suspicious logins, incidents, and account suspensions'],
            ['privacy_officer', 'Privacy Officer', 'Handle data export and account deletion workflows'],
            ['auditor', 'Auditor', 'Read-only access to audit logs and compliance reports'],
        ];

        $perms = [
            'super_admin' => ['users.read', 'users.suspend', 'verification.review', 'verification.docs.read', 'security.incidents.read', 'privacy.requests.manage', 'audit.read', 'roles.manage'],
            'user_support' => ['users.read', 'users.suspend'],
            'verification_reviewer' => ['users.read', 'verification.review', 'verification.docs.read'],
            'security_admin' => ['users.read', 'users.suspend', 'security.incidents.read', 'audit.read'],
            'privacy_officer' => ['users.read', 'privacy.requests.manage', 'audit.read'],
            'auditor' => ['audit.read', 'security.incidents.read'],
        ];

        $insRole = $this->pdo->prepare("INSERT INTO admin_roles (role_key, role_name, description) VALUES (?, ?, ?) ON CONFLICT (role_key) DO NOTHING");
        $selRole = $this->pdo->prepare("SELECT id FROM admin_roles WHERE role_key = ?");
        $insPerm = $this->pdo->prepare("INSERT INTO admin_permissions (role_id, permission_key) VALUES (?, ?) ON CONFLICT (role_id, permission_key) DO NOTHING");

        foreach ($roles as [$key, $name, $desc]) {
            $insRole->execute([$key, $name, $desc]);
            $selRole->execute([$key]);
            $roleId = (int)$selRole->fetchColumn();
            foreach ($perms[$key] ?? [] as $perm) {
                $insPerm->execute([$roleId, $perm]);
            }
        }
    }
}
