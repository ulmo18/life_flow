<?php
declare(strict_types=1);

// Run only against a local test server whose document root is this checkout.
if (getenv('LIFEFLOW_PUBLIC_FILE_TEST') !== '1') {
    fwrite(STDERR, "Set LIFEFLOW_PUBLIC_FILE_TEST=1 for the local test server.\n");
    exit(1);
}
$root = dirname(__DIR__) . '/public';
$nonce = bin2hex(random_bytes(8));
$envName = '.env.security-test-' . $nonce;
$sqlName = 'security-test-' . $nonce . '.sql';
$backupName = 'security-test-' . $nonce . '.php.bak';
$paths = [$root . '/' . $envName, $root . '/' . $sqlName, $root . '/' . $backupName];
$gitDir = $root . '/.git';
foreach ($paths as $path) if (file_exists($path)) throw new RuntimeException('Fixture path already exists');
if (file_exists($gitDir)) throw new RuntimeException('Fixture path already exists');
function publicFileStatus(string $path): int {
    $curl = curl_init('http://127.0.0.1' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10]);
    if (curl_exec($curl) === false) throw new RuntimeException('Local HTTP request failed');
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    return $status;
}
try {
    foreach ($paths as $path) if (file_put_contents($path, 'test fixture', LOCK_EX) === false) throw new RuntimeException('Cannot create fixture');
    if (!mkdir($gitDir, 0700) || file_put_contents($gitDir . '/config', 'test fixture', LOCK_EX) === false) throw new RuntimeException('Cannot create Git fixture');
    foreach (['/' . $envName, '/' . $sqlName, '/' . $backupName, '/.git/config'] as $url) {
        if (publicFileStatus($url) !== 403) throw new RuntimeException('Sensitive fixture was not denied: ' . $url);
    }
    foreach (['/login', '/assets/css/pages/calendar.css'] as $url) {
        if (publicFileStatus($url) !== 200) throw new RuntimeException('Public page or asset unavailable: ' . $url);
    }
    echo "PASS sensitive file denial and public page/asset access\n";
} finally {
    foreach ($paths as $path) if (is_file($path)) unlink($path);
    if (is_file($gitDir . '/config')) unlink($gitDir . '/config');
    if (is_dir($gitDir)) rmdir($gitDir);
}
