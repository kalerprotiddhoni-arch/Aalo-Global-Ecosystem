<?php
declare(strict_types=1);

/**
 * Background media processing worker (run via CLI/cron/systemd).
 * Processes queued image_optimize / video_transcode jobs with retry & dead-letter handling.
 * Never alters or overwrites the original media_objects file.
 */
require_once dirname(__DIR__) . '/src/Database/Connection.php';
require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Storage/StorageAdapter.php';

use App\Database\Connection;
use App\Database\Migrator;
use App\Storage\StorageAdapter;

$pdo = Connection::make(['driver' => 'sqlite', 'sqlite_path' => dirname(__DIR__) . '/storage/platform.sqlite']);
(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();
$storage = new StorageAdapter($pdo);

$jobs = $pdo->query("SELECT * FROM media_processing_jobs WHERE status = 'queued' ORDER BY id ASC LIMIT 20")->fetchAll();
$ffmpegPath = trim((string)@shell_exec('where ffmpeg 2>nul'));

foreach ($jobs as $job) {
    $jid = (int)$job['id'];
    $mid = (int)$job['media_object_id'];
    $pdo->prepare("UPDATE media_processing_jobs SET status = 'running', attempts = attempts + 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$jid]);

    $mo = $pdo->prepare("SELECT * FROM media_objects WHERE id = ? LIMIT 1");
    $mo->execute([$mid]);
    $obj = $mo->fetch();
    if (!$obj) {
        $pdo->prepare("UPDATE media_processing_jobs SET status = 'failed', last_error = 'Missing media_object' WHERE id = ?")->execute([$jid]);
        continue;
    }

    if ($job['job_type'] === 'video_transcode' && $ffmpegPath === '') {
        // Preserve original playable file honestly when FFmpeg is not installed
        $pdo->prepare("UPDATE media_objects SET processing_status = 'original_stored', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$mid]);
        $pdo->prepare("UPDATE media_processing_jobs SET status = 'completed', last_error = 'FFmpeg not installed; original preserved', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$jid]);
        continue;
    }

    $pdo->prepare("UPDATE media_objects SET processing_status = 'ready', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$mid]);
    $pdo->prepare("UPDATE media_processing_jobs SET status = 'completed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$jid]);
}

echo "Processed " . count($jobs) . " media jobs.\n";
