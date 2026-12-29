<?php
declare(strict_types=1);

namespace App\Support;

use PDO;

/**
 * Database-backed sliding/fixed-window rate limiter.
 */
final class RateLimiter
{
    public function __construct(private PDO $pdo)
    {
    }

    public function allow(string $bucketKey, int $maxHits, int $windowSeconds): bool
    {
        $now = time();
        $stmt = $this->pdo->prepare("SELECT hits, window_reset_at FROM rate_limits WHERE bucket_key = ?");
        $stmt->execute([$bucketKey]);
        $row = $stmt->fetch();

        if (!$row || (int)$row['window_reset_at'] <= $now) {
            $up = $this->pdo->prepare(
                "INSERT INTO rate_limits (bucket_key, hits, window_reset_at) VALUES (?, 1, ?)
                 ON CONFLICT(bucket_key) DO UPDATE SET hits = 1, window_reset_at = excluded.window_reset_at"
            );
            $up->execute([$bucketKey, $now + $windowSeconds]);
            return true;
        }

        if ((int)$row['hits'] >= $maxHits) {
            return false;
        }

        $inc = $this->pdo->prepare("UPDATE rate_limits SET hits = hits + 1 WHERE bucket_key = ?");
        $inc->execute([$bucketKey]);
        return true;
    }
}
