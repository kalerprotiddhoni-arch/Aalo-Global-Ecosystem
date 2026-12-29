<?php
declare(strict_types=1);

namespace App\Database;

use PDO;

/**
 * Manages relational database connections (SQLite for local dev, PostgreSQL/MySQL ready).
 */
final class Connection
{
    public static function fromEnv(string $baseDir): PDO
    {
        $driver = strtolower((string)($_ENV['DB_CONNECTION'] ?? getenv('DB_CONNECTION') ?: 'sqlite'));
        if ($driver === 'pgsql') {
            return self::make([
                'driver' => 'pgsql',
                'host' => (string)($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1'),
                'port' => (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 5432),
                'database' => (string)($_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: 'alo_global'),
                'username' => (string)($_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: 'postgres'),
                'password' => (string)($_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: ''),
            ]);
        }
        $dbPath = (string)($_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: '');
        if ($dbPath === '' || $dbPath === ':memory:') {
            $dbPath = $dbPath === ':memory:' ? ':memory:' : rtrim($baseDir, '/\\') . '/storage/platform.sqlite';
        } elseif (!preg_match('#^([A-Za-z]:[/\\\\]|/)#', $dbPath)) {
            $dbPath = rtrim($baseDir, '/\\') . '/' . ltrim($dbPath, '/\\');
        }
        return self::make(['driver' => 'sqlite', 'sqlite_path' => $dbPath]);
    }

    public static function make(array $config): PDO
    {
        $driver = $config['driver'] ?? 'sqlite';
        if ($driver === 'pgsql') {
            $dsn = sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                $config['host'] ?? '127.0.0.1',
                (int)($config['port'] ?? 5432),
                $config['database'] ?? 'global_platform'
            );
            $pdo = new PDO($dsn, $config['username'] ?? '', $config['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            return $pdo;
        }

        $sqlitePath = $config['sqlite_path'] ?? dirname(__DIR__, 2) . '/storage/platform.sqlite';
        $dir = dirname($sqlitePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        return $pdo;
    }
}
