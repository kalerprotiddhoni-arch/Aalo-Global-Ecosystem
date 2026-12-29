<?php
declare(strict_types=1);

/**
 * Independent Phase 02 Live HTTP API, Security, Upload & IDOR Audit against http://127.0.0.1:8001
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
    return ['code' => $code, 'head' => substr($raw, 0, $hSize), 'body' => substr($raw, $hSize), 'json' => json_decode(substr($raw, $hSize), true)];
};

$registerAndAuth = static function (string $prefix) use ($req): array {
    $email = $prefix . '_' . bin2hex(random_bytes(3)) . '@example.com';
    $r = $req('POST', '/api/v1/auth/register', [
        'full_name' => ucfirst($prefix) . ' Audit',
        'email' => $email,
        'password' => 'StrongPhase2Audit#99',
        'confirm_password' => 'StrongPhase2Audit#99',
        'date_of_birth' => '1994-05-05',
        'terms_accepted' => 1,
        'privacy_accepted' => 1,
    ]);
    preg_match('/Set-Cookie:\s*gp_session=([^;]+)/i', $r['head'], $mc);
    $gp = $mc[1] ?? '';
    $cookie = "Cookie: gp_session={$gp}";
    $prof = $req('GET', '/settings/profile', null, [$cookie]);
    preg_match('/Set-Cookie:\s*PHPSESSID=([^;]+)/i', $prof['head'], $mp);
    if (!empty($mp[1])) { $cookie .= '; PHPSESSID=' . $mp[1]; }
    preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/i', $prof['body'], $mcsrf);
    return ['cookie' => $cookie, 'csrf' => $mcsrf[1] ?? '', 'user_id' => (int)($r['json']['user_id'] ?? 0)];
};

$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) { $pass++; echo "[PASS] {$label}\n"; }
    else { $fail++; echo "[FAIL] {$label}\n"; }
};

// 1. Unauthenticated 401 checks
foreach ([
    ['GET', '/api/v1/feed/following'],
    ['POST', '/api/v1/feed/refresh'],
    ['POST', '/api/v1/posts'],
    ['PATCH', '/api/v1/posts/1'],
    ['DELETE', '/api/v1/posts/1'],
    ['PUT', '/api/v1/posts/1/reaction'],
    ['POST', '/api/v1/posts/1/comments'],
    ['POST', '/api/v1/posts/1/save'],
    ['GET', '/api/v1/saved-posts'],
    ['POST', '/api/v1/posts/1/hide'],
    ['POST', '/api/v1/posts/1/report'],
    ['POST', '/api/v1/users/1/mute'],
] as [$m, $p]) {
    $res = $req($m, $p, $m === 'GET' ? null : []);
    $assert($res['code'] === 401, "Unauthenticated {$m} {$p} => 401 (got {$res['code']})");
}

// 2. Register two isolated audit users
$uA = $registerAndAuth('usera');
$uB = $registerAndAuth('userb');
$assert($uA['csrf'] !== '' && $uB['csrf'] !== '', 'Authenticated sessions & CSRF tokens initialized');

// 3. CSRF protection on Phase 02 mutations
$noCsrf = $req('POST', '/api/v1/posts', ['content' => 'No CSRF', 'visibility' => 'public'], [$uA['cookie']]);
$assert($noCsrf['code'] === 403, "Missing CSRF on POST /api/v1/posts => 403 (got {$noCsrf['code']})");

// 4. Create XSS + Only-Me posts as User A
$pPublic = $req('POST', '/api/v1/posts', ['content' => 'Audit XSS <script>alert(9)</script> #AuditTag', 'visibility' => 'public'], [$uA['cookie'], 'X-CSRF-Token: ' . $uA['csrf']]);
$assert($pPublic['code'] === 201, "User A created public post (201)");
$pubId = (int)($pPublic['json']['post_id'] ?? 0);

$pPriv = $req('POST', '/api/v1/posts', ['content' => 'Secret OnlyMe Post', 'visibility' => 'only_me'], [$uA['cookie'], 'X-CSRF-Token: ' . $uA['csrf']]);
$assert($pPriv['code'] === 201, "User A created only_me post (201)");
$privId = (int)($pPriv['json']['post_id'] ?? 0);

// 5. Stored XSS escaping check on /post/{id}
$htmlPost = $req('GET', "/post/{$pubId}", null, [$uB['cookie']]);
$assert($htmlPost['code'] === 200 && !str_contains($htmlPost['body'], '<script>alert(9)</script>') && str_contains($htmlPost['body'], '&lt;script&gt;'), "Stored XSS escaped on /post/{$pubId}");

// 6. IDOR & Privacy enforcement over HTTP
$idorPriv = $req('GET', "/api/v1/posts/{$privId}", null, [$uB['cookie']]);
$assert($idorPriv['code'] === 404, "User B denied GET on User A only_me post (404)");

$idorEdit = $req('PATCH', "/api/v1/posts/{$pubId}", ['content' => 'Tampered'], [$uB['cookie'], 'X-CSRF-Token: ' . $uB['csrf']]);
$assert($idorEdit['code'] === 403, "User B denied PATCH on User A post (403)");

$idorDel = $req('DELETE', "/api/v1/posts/{$pubId}", null, [$uB['cookie'], 'X-CSRF-Token: ' . $uB['csrf']]);
$assert($idorDel['code'] === 403, "User B denied DELETE on User A post (403)");

// 7. SQLi safety on search & hashtag
$sqliSearch = $req('GET', "/api/v1/search?q='OR%201=1--", null, [$uB['cookie']]);
$assert($sqliSearch['code'] === 200 && !empty($sqliSearch['json']['ok']), "SQLi payload on /api/v1/search handled safely (200)");

// 8. Malicious MIME spoofed upload test (PHP code disguised as .png)
$tmpSpoof = sys_get_temp_dir() . '/spoof_' . bin2hex(random_bytes(3)) . '.png';
file_put_contents($tmpSpoof, "<?php echo 'hacked'; ?>");
$ch = curl_init($base . '/api/v1/posts');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Accept: application/json', $uA['cookie'], 'X-CSRF-Token: ' . $uA['csrf']],
    CURLOPT_POSTFIELDS => [
        'content' => 'Malicious upload',
        'visibility' => 'public',
        'media[]' => new CURLFile($tmpSpoof, 'image/png', '../../evil.php'),
    ],
]);
$upRaw = (string)curl_exec($ch);
$upCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
@unlink($tmpSpoof);
$assert($upCode === 422, "MIME-spoofed PHP upload with traversal filename rejected (422, got {$upCode})");

// 9. Clean up User A's test posts
$req('DELETE', "/api/v1/posts/{$pubId}", null, [$uA['cookie'], 'X-CSRF-Token: ' . $uA['csrf']]);
$req('DELETE', "/api/v1/posts/{$privId}", null, [$uA['cookie'], 'X-CSRF-Token: ' . $uA['csrf']]);

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
