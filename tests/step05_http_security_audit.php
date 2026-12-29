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
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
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

$rDir = $req('GET', '/pages');
$assert($rDir['code'] === 200 && str_contains($rDir['raw'], 'Business Pages'), 'GET /pages returns 200 with Business Pages UI');

$rApiList = $req('GET', '/api/v1/business-pages');
$assert($rApiList['code'] === 200 && str_contains($rApiList['raw'], 'X-Request-Id:'), 'GET /api/v1/business-pages returns 200 with X-Request-Id');

$rApiCreate = $req('POST', '/api/v1/business-pages', '{"name":"Hack"}', ['Content-Type: application/json']);
$assert($rApiCreate['code'] === 401, 'Unauthenticated POST /api/v1/business-pages returns 401');

$rApiUpdate = $req('POST', '/api/v1/business-pages/1/update', '{"name":"Hack"}', ['Content-Type: application/json']);
$assert($rApiUpdate['code'] === 401, 'Unauthenticated POST /api/v1/business-pages/1/update returns 401');

$rApiArchive = $req('POST', '/api/v1/business-pages/1/archive', '{}', ['Content-Type: application/json']);
$assert($rApiArchive['code'] === 401, 'Unauthenticated POST /api/v1/business-pages/1/archive returns 401');

$rApiVerif = $req('POST', '/api/v1/admin/business-verifications/1/review', '{"decision":"approved"}', ['Content-Type: application/json']);
$assert($rApiVerif['code'] === 401, 'Unauthenticated admin business verification review returns 401');

$rSqli = $req('GET', '/api/v1/business-pages?q=' . urlencode("' OR 1=1 --"));
$assert($rSqli['code'] === 200, 'SQLi payload on /api/v1/business-pages handled safely (200)');

$rPrivDoc = $req('GET', '/admin/business-docs/1');
$assert(in_array($rPrivDoc['code'], [302, 401, 403], true), 'Unauthenticated access to /admin/business-docs/1 blocked');

$rDashUnauth = $req('GET', '/api/v1/business-pages/1/dashboard');
$assert($rDashUnauth['code'] === 401, 'Unauthenticated GET /api/v1/business-pages/1/dashboard returns 401');

$rEditPostUnauth = $req('POST', '/api/v1/business-pages/posts/1/edit', '{"body":"X"}', ['Content-Type: application/json']);
$assert($rEditPostUnauth['code'] === 401, 'Unauthenticated POST /api/v1/business-pages/posts/1/edit returns 401');

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
