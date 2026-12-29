<?php
declare(strict_types=1);

/**
 * Phase 01 Live HTTP API, Security & OpenAPI Parity Audit against http://127.0.0.1:8001
 */
$base = 'http://127.0.0.1:8001';
$pass = 0;
$fail = 0;

$req = static function (string $method, string $path, ?array $json = null, array $headers = []) use ($base): array {
    $ch = curl_init($base . $path);
    $hdrs = array_merge(['Accept: application/json'], $headers);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 8,
    ];
    if ($json !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($json);
        $hdrs[] = 'Content-Type: application/json';
    }
    $opts[CURLOPT_HTTPHEADER] = $hdrs;
    curl_setopt_array($ch, $opts);
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $head = substr($raw, 0, $hSize);
    $body = substr($raw, $hSize);
    return ['code' => $code, 'head' => $head, 'body' => $body, 'json' => json_decode($body, true)];
};

$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) { $pass++; echo "[PASS] {$label}\n"; }
    else { $fail++; echo "[FAIL] {$label}\n"; }
};

// 1. Unauthenticated API protection checks (must return 401)
foreach ([
    ['GET', '/api/v1/profile/me'],
    ['PATCH', '/api/v1/profile/me'],
    ['PATCH', '/api/v1/settings/privacy'],
    ['GET', '/api/v1/settings/security'],
    ['GET', '/api/v1/security/sessions'],
    ['POST', '/api/v1/verification/personal'],
    ['GET', '/api/v1/verification/status'],
    ['POST', '/api/v1/data-export'],
    ['POST', '/api/v1/account/deactivation'],
    ['POST', '/api/v1/account/deletion'],
] as [$m, $p]) {
    $r = $req($m, $p, $m === 'GET' ? null : []);
    $assert($r['code'] === 401, "Unauthenticated {$m} {$p} blocked with 401 (got {$r['code']})");
}

// 2. SQL Injection attempts on login & public profile
$sqliLogin = $req('POST', '/api/v1/auth/login', ['identifier' => "' OR '1'='1", 'password' => "' OR '1'='1"]);
$assert($sqliLogin['code'] === 401, "SQLi payload on /api/v1/auth/login safely returns 401 (got {$sqliLogin['code']})");

$sqliProf = $req('GET', "/api/v1/profile/'%20OR%201=1");
$assert($sqliProf['code'] === 404, "SQLi payload on /api/v1/profile/:username safely returns 404 (got {$sqliProf['code']})");

// 3. XSS escaping check on public profile HTML
$uidEmail = 'xss_audit_' . bin2hex(random_bytes(3)) . '@example.com';
$uname = 'xss.audit.' . bin2hex(random_bytes(2));
$reg = $req('POST', '/api/v1/auth/register', [
    'full_name' => 'Audit User',
    'email' => $uidEmail,
    'password' => 'StrongAuditPass#777',
    'confirm_password' => 'StrongAuditPass#777',
    'date_of_birth' => '1994-01-01',
    'terms_accepted' => 1,
    'privacy_accepted' => 1,
]);
$assert($reg['code'] === 201, "API registration succeeds (201)");

// Extract session cookie from registration response
preg_match('/Set-Cookie:\s*gp_session=([^;]+)/i', $reg['head'], $mCookie);
$cookie = $mCookie[1] ?? '';
$assert($cookie !== '', "Session cookie issued on registration with HttpOnly");
$assert(stripos($reg['head'], 'HttpOnly') !== false, "Session cookie has HttpOnly flag");

// Fetch /settings/profile to grab a valid CSRF token for this PHP session
preg_match('/Set-Cookie:\s*PHPSESSID=([^;]+)/i', $reg['head'], $mPhpSess);
$phpSess = $mPhpSess[1] ?? '';
$cookieHeader = "Cookie: gp_session={$cookie}" . ($phpSess ? "; PHPSESSID={$phpSess}" : '');
$profPage = $req('GET', '/settings/profile', null, [$cookieHeader]);
preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/i', $profPage['body'], $mCsrf);
if (empty($phpSess) && preg_match('/Set-Cookie:\s*PHPSESSID=([^;]+)/i', $profPage['head'], $mPhp2)) {
    $phpSess = $mPhp2[1];
    $cookieHeader = "Cookie: gp_session={$cookie}; PHPSESSID={$phpSess}";
}
$csrf = $mCsrf[1] ?? '';
$assert($csrf !== '', "CSRF token obtained for authenticated session");

// CSRF bypass test (missing X-CSRF-Token on PATCH /api/v1/profile/me)
$csrfFail = $req('PATCH', '/api/v1/profile/me', ['display_name' => 'Hacked'], [$cookieHeader]);
$assert($csrfFail['code'] === 403, "Missing CSRF token on PATCH /api/v1/profile/me blocked with 403 (got {$csrfFail['code']})");

// Save XSS payload in bio & display_name using valid CSRF
$xssSave = $req('PATCH', '/api/v1/profile/me', [
    'display_name' => 'Test <script>alert(1)</script>',
    'username' => $uname,
    'bio' => '<img src=x onerror=alert(2)>',
], [$cookieHeader, "X-CSRF-Token: {$csrf}"]);
$assert($xssSave['code'] === 200, "Profile updated with valid CSRF token (200)");

$pubHtml = $req('GET', "/profile/{$uname}");
$assert(
    $pubHtml['code'] === 200
    && !str_contains($pubHtml['body'], '<script>alert(1)</script>')
    && !str_contains($pubHtml['body'], '<img src=x onerror=alert(2)>')
    && str_contains($pubHtml['body'], '&lt;script&gt;'),
    "XSS payloads are HTML-escaped on /profile/{$uname}"
);

// Privilege escalation test on /admin and /admin/docs/1
$adm = $req('GET', '/admin', null, [$cookieHeader]);
$assert($adm['code'] === 403, "Non-admin user blocked from /admin (403)");
$admDoc = $req('GET', '/admin/docs/1', null, [$cookieHeader]);
$assert($admDoc['code'] === 403, "Non-admin user blocked from /admin/docs/1 (403)");

// OpenAPI route parity check
$openapi = file_get_contents(dirname(__DIR__) . '/docs/openapi.yaml') ?: '';
$indexPhp = (file_get_contents(dirname(__DIR__) . '/public/index.php') ?: '')
    . "\n" . (file_get_contents(dirname(__DIR__) . '/public/legacy_app.php') ?: '')
    . "\n" . (file_get_contents(dirname(__DIR__) . '/routes/web.php') ?: '');
preg_match_all('#^\s{2}(/[a-z0-9/\-{}:]+):#m', $openapi, $mPaths);
$missingRoutes = [];
foreach ($mPaths[1] ?? [] as $p) {
    $parts = array_values(array_filter(explode('/', preg_replace('/\{[^}]+\}/', '', $p))));
    $okAll = true;
    foreach ($parts as $seg) {
        if (!str_contains($indexPhp, $seg)) {
            $okAll = false;
            break;
        }
    }
    if (!$okAll) {
        $missingRoutes[] = $p;
    }
}
$assert($missingRoutes === [], 'OpenAPI paths match implemented routes in public/index.php (missing: ' . implode(',', $missingRoutes) . ')');

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
