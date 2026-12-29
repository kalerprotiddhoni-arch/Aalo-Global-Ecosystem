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

$rDir = $req('GET', '/communities');
$assert($rDir['code'] === 200 && str_contains($rDir['raw'], 'Communities'), 'GET /communities returns 200');

$rApiList = $req('GET', '/api/v1/communities');
$assert($rApiList['code'] === 200, 'GET /api/v1/communities returns 200');

$rApiCreate = $req('POST', '/api/v1/communities', '{"name":"Hack"}', ['Content-Type: application/json']);
$assert($rApiCreate['code'] === 401, 'Unauthenticated POST /api/v1/communities returns 401');

$rApiDisc = $req('POST', '/api/v1/communities/1/discussions', '{"title":"Hack"}', ['Content-Type: application/json']);
$assert($rApiDisc['code'] === 401, 'Unauthenticated POST /api/v1/communities/1/discussions returns 401');

$rMod = $req('GET', '/c/missing-comm/moderation');
$assert(in_array($rMod['code'], [302, 403, 404], true), 'Unauthenticated GET /c/missing-comm/moderation blocked');

$rSearchSqli = $req('GET', '/api/v1/communities/search?q=' . urlencode("' OR 1=1 --"));
$assert($rSearchSqli['code'] === 200, 'SQLi payload on /api/v1/communities/search handled safely (200)');

$rEditUnauth = $req('POST', '/api/v1/communities/discussions/1/edit', '{"title":"X"}', ['Content-Type: application/json']);
$assert($rEditUnauth['code'] === 401, 'Unauthenticated POST /api/v1/communities/discussions/1/edit returns 401');

$rSettingsWeb = $req('GET', '/c/alo-tech-community/settings');
$assert(in_array($rSettingsWeb['code'], [302, 401, 403], true), 'Anonymous GET /c/alo-tech-community/settings blocked');

$rCommEditUnauth = $req('POST', '/api/v1/communities/1/edit', '{"name":"X"}', ['Content-Type: application/json']);
$assert($rCommEditUnauth['code'] === 401, 'Unauthenticated POST /api/v1/communities/1/edit returns 401');

$rCommSettingsUnauth = $req('POST', '/api/v1/communities/1/settings', '{"privacy":"private"}', ['Content-Type: application/json']);
$assert($rCommSettingsUnauth['code'] === 401, 'Unauthenticated POST /api/v1/communities/1/settings returns 401');

$rCommDelUnauth = $req('POST', '/api/v1/communities/1/delete', '{}', ['Content-Type: application/json']);
$assert($rCommDelUnauth['code'] === 401, 'Unauthenticated POST /api/v1/communities/1/delete returns 401');

$rUnreactUnauth = $req('POST', '/api/v1/communities/discussions/1/unreact', '{}', ['Content-Type: application/json']);
$assert($rUnreactUnauth['code'] === 401, 'Unauthenticated POST /api/v1/communities/discussions/1/unreact returns 401');

$rUnvoteUnauth = $req('POST', '/api/v1/communities/polls/1/unvote', '{}', ['Content-Type: application/json']);
$assert($rUnvoteUnauth['code'] === 401, 'Unauthenticated POST /api/v1/communities/polls/1/unvote returns 401');

$rRestoreUnauth = $req('POST', '/api/v1/communities/1/restore', '{}', ['Content-Type: application/json']);
$assert($rRestoreUnauth['code'] === 401, 'Unauthenticated POST /api/v1/communities/1/restore returns 401');

$rAuditUnauth = $req('GET', '/api/v1/admin/platform-audit-logs');
$assert($rAuditUnauth['code'] === 401, 'Unauthenticated GET /api/v1/admin/platform-audit-logs returns 401');

$rNotFound = $req('GET', '/api/v1/nonexistent-step04-check');
$assert($rNotFound['code'] === 404 && str_contains($rNotFound['raw'], '"code":"NOT_FOUND"') && str_contains($rNotFound['raw'], '"request_id":'), 'Standardized JSON 404 includes error code and request_id');

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
