<?php
declare(strict_types=1);

$uri = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$publicRoot = realpath(__DIR__);
$relPath = ltrim(str_replace(["\0", '\\'], ['', '/'], $uri), '/');
$realFile = ($relPath !== '' && $publicRoot !== false) ? realpath($publicRoot . DIRECTORY_SEPARATOR . $relPath) : false;
if ($realFile !== false && $publicRoot !== false && str_starts_with($realFile, $publicRoot . DIRECTORY_SEPARATOR) && is_file($realFile)) {
    return false;
}
require __DIR__ . '/index.php';
