<?php
declare(strict_types=1);

$base = 'http://127.0.0.1:8001';
$pass = 0; $fail = 0;
$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) { echo "[PASS] {$label}\n"; $pass++; }
    else { echo "[FAIL] {$label}\n"; $fail++; }
};

$req = static function (string $method, string $path, ?string $body = null) use ($base): array {
    $ctx = stream_context_create([
        'http' => [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Content-Type: application/json\r\n",
            'content' => $body ?? '',
        ],
    ]);
    $res = @file_get_contents($base . $path, false, $ctx);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
        $status = (int)$m[1];
    }
    return ['status' => $status, 'body' => (string)$res];
};

$r1 = $req('GET', '/jobs');
$assert($r1['status'] === 200 && str_contains($r1['body'], 'Alo Job Portal'), 'GET /jobs returns 200');

$r2 = $req('GET', '/api/v1/jobs');
$assert($r2['status'] === 200 && str_contains($r2['body'], '"jobs"'), 'GET /api/v1/jobs returns 200 JSON');

$r3 = $req('POST', '/api/v1/jobs', '{"title":"Unauth"}');
$assert($r3['status'] === 401, 'POST /api/v1/jobs unauthenticated returns 401');

$r4 = $req('GET', '/applications');
$assert($r4['status'] === 302, 'GET /applications unauthenticated redirects (302)');

$r5 = $req('POST', '/jobs/nonexistent/apply', 'cover_note=test');
$assert($r5['status'] === 302, 'POST /jobs/nonexistent/apply unauthenticated redirects (302)');

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
