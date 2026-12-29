<?php
declare(strict_types=1);

$base = 'http://127.0.0.1:8001';
$pass = 0; $fail = 0;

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
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'raw' => $raw];
};

$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) { echo "[PASS] {$label}\n"; $pass++; }
    else { echo "[FAIL] {$label}\n"; $fail++; }
};

$rDir = $req('GET', '/marketplace');
$assert($rDir['code'] === 200 && str_contains($rDir['raw'], 'Alo Marketplace'), 'GET /marketplace returns 200');

$rApi = $req('GET', '/api/v1/marketplace/products');
$assert($rApi['code'] === 200 && str_contains($rApi['raw'], 'X-Request-Id:'), 'GET /api/v1/marketplace/products returns 200 with X-Request-Id');

$rUnauthStore = $req('POST', '/api/v1/marketplace/stores', '{"name":"Hack"}', ['Content-Type: application/json']);
$assert($rUnauthStore['code'] === 401, 'Unauthenticated POST /api/v1/marketplace/stores returns 401');

$rOrders = $req('GET', '/orders');
$assert($rOrders['code'] === 302, 'Unauthenticated GET /orders redirects to /login (302)');

$rSqli = $req('GET', '/api/v1/marketplace/products?q=' . urlencode("' OR 1=1 --"));
$assert($rSqli['code'] === 200, 'SQLi payload on /api/v1/marketplace/products handled safely (200)');

echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
