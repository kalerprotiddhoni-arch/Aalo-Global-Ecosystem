<?php
declare(strict_types=1);

$base = 'http://127.0.0.1:8001';
$pass = 0;
$fail = 0;

$req = static function (string $method, string $path, ?string $body = null, array $headers = []) use ($base): array {
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'raw' => $raw];
};

$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) {
        echo "[PASS] {$label}\n";
        $pass++;
    } else {
        echo "[FAIL] {$label}\n";
        $fail++;
    }
};

$rHome = $req('GET', '/');
$assert($rHome['code'] === 200 && str_contains($rHome['raw'], 'Connect. Share. Grow.'), 'GET / returns 200 with upgraded Alo landing page');

$rMsgRedir = $req('GET', '/messages');
$assert($rMsgRedir['code'] === 302, 'Unauthenticated GET /messages redirects (302) to login');

$rApiUnauth = $req('GET', '/api/v1/messages/events');
$assert($rApiUnauth['code'] === 401, 'Unauthenticated GET /api/v1/messages/events returns 401');

$rApiCallUnauth = $req('POST', '/api/v1/calls/initiate', '{}', ['Content-Type: application/json']);
$assert($rApiCallUnauth['code'] === 401, 'Unauthenticated POST /api/v1/calls/initiate returns 401');

$rAdminStorage = $req('GET', '/admin/settings/storage');
$assert($rAdminStorage['code'] === 302, 'Unauthenticated GET /admin/settings/storage redirects (302)');

$rAdminMedia = $req('GET', '/admin/media');
$assert($rAdminMedia['code'] === 302, 'Unauthenticated GET /admin/media redirects (302)');

$rAdminCopy = $req('GET', '/admin/copyright');
$assert($rAdminCopy['code'] === 302, 'Unauthenticated GET /admin/copyright redirects (302)');

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
