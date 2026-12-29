<?php
declare(strict_types=1);

/**
 * Local Static Security & SBOM Generator for Alo Global Ecosystem.
 * Scans src/, app/, routes/, public/ for unsafe sinks & hardcoded secrets,
 * and generates a CycloneDX-style dependency SBOM summary from composer.lock & package-lock.json.
 */
$root = dirname(__DIR__);
$scanDirs = ['src', 'app', 'routes', 'public'];
$findings = [];

$patterns = [
    'unsafe_sink' => '/(?<!->|::)\b(eval|exec|shell_exec|system|passthru|proc_open|unserialize)\s*\(/i',
    'hardcoded_secret' => '/(BEGIN\s+RSA\s+PRIVATE\s+KEY|sk_live_[A-Za-z0-9]{16,}|AIza[0-9A-Za-z\-_]{35})/i',
    'raw_superglobal_sql' => '/->query\s*\([^)]*\$_(GET|POST|REQUEST|COOKIE)/i',
];

$scannedFiles = 0;
foreach ($scanDirs as $dir) {
    $full = $root . DIRECTORY_SEPARATOR . $dir;
    if (!is_dir($full)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        $scannedFiles++;
        $lines = file($path) ?: [];
        foreach ($lines as $idx => $line) {
            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                continue;
            }
            foreach ($patterns as $type => $regex) {
                if (preg_match($regex, $line)) {
                    $findings[] = [
                        'type' => $type,
                        'file' => str_replace($root . DIRECTORY_SEPARATOR, '', $path),
                        'line' => $idx + 1,
                    ];
                }
            }
        }
    }
}

$composerLock = json_decode((string)@file_get_contents($root . '/composer.lock'), true) ?: [];
$pkgLock = json_decode((string)@file_get_contents($root . '/package-lock.json'), true) ?: [];

$sbomDir = $root . '/storage/sbom';
if (!is_dir($sbomDir)) {
    @mkdir($sbomDir, 0750, true);
}
$sbom = [
    'bomFormat' => 'CycloneDX-Summary',
    'generatedAt' => gmdate('c'),
    'phpPackages' => count($composerLock['packages'] ?? []),
    'phpDevPackages' => count($composerLock['packages-dev'] ?? []),
    'npmPackages' => max(0, count($pkgLock['packages'] ?? []) - 1),
];
file_put_contents($sbomDir . '/sbom_summary.json', json_encode($sbom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo sprintf(
    "SAST_FILES=%d FINDINGS=%d PHP_PKGS=%d PHP_DEV_PKGS=%d NPM_PKGS=%d\n",
    $scannedFiles,
    count($findings),
    $sbom['phpPackages'],
    $sbom['phpDevPackages'],
    $sbom['npmPackages']
);
foreach ($findings as $f) {
    echo "FINDING [{$f['type']}] {$f['file']}:{$f['line']}\n";
}
exit(count($findings) > 0 ? 1 : 0);
