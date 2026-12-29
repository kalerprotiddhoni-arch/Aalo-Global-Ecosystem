<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Centralized correlation ID, safe server-side error logging, and standardized JSON error responses.
 */
final class ErrorHandler
{
    public static function correlationId(): string
    {
        $hdr = trim((string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
        if ($hdr !== '' && preg_match('/^[A-Za-z0-9_-]{6,64}$/', $hdr)) {
            return $hdr;
        }
        return bin2hex(random_bytes(8));
    }

    public static function jsonError(int $status, string $message, string $code = 'ERROR', string $requestId = ''): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        if ($requestId !== '') {
            header('X-Request-Id: ' . $requestId);
        }
        echo json_encode([
            'ok' => false,
            'error' => $message,
            'code' => $code,
            'request_id' => $requestId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function logException(\Throwable $e, string $requestId = '', string $context = ''): void
    {
        try {
            $logDir = dirname(__DIR__, 2) . '/storage/logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0750, true);
            }
            $line = sprintf(
                "[%s] req=%s ctx=%s %s: %s in %s:%d\n",
                gmdate('Y-m-d\TH:i:s\Z'),
                $requestId !== '' ? $requestId : 'none',
                $context !== '' ? $context : 'app',
                $e::class,
                str_replace(["\r", "\n"], ' ', $e->getMessage()),
                basename($e->getFile()),
                $e->getLine()
            );
            @file_put_contents($logDir . '/app_errors.log', $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // Never throw from error logger
        }
    }
}
