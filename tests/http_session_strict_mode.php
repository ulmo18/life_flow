<?php
declare(strict_types=1);

if (getenv('LIFEFLOW_HTTP_SECURITY_TEST') !== '1') {
    fwrite(STDERR, "Set LIFEFLOW_HTTP_SECURITY_TEST=1 for the local test server.\n");
    exit(1);
}
function sessionRequest(string $path, ?string $sessionId = null): array {
    $curl = curl_init('http://127.0.0.1' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10]);
    if ($sessionId !== null) curl_setopt($curl, CURLOPT_HTTPHEADER, ['Cookie: PHPSESSID=' . $sessionId]);
    $response = curl_exec($curl);
    if (!is_string($response)) throw new RuntimeException('Local HTTP request failed');
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    return [$status, substr($response, 0, $headerSize), substr($response, $headerSize)];
}
function checkSessionHttp(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach (['/login', '/auth/google/login.php', '/auth/google/callback.php'] as $path) {
    $supplied = 'unissued' . bin2hex(random_bytes(16));
    [$status, $headers] = sessionRequest($path, $supplied);
    checkSessionHttp(in_array($status, [200, 302], true), 'Unexpected response at ' . $path);
    checkSessionHttp(preg_match('/^Set-Cookie:\s*PHPSESSID=([^;\r\n]+)/mi', $headers, $match) === 1 && $match[1] !== $supplied, 'Unissued session ID accepted at ' . $path);
    checkSessionHttp(stripos($headers, 'HttpOnly') !== false && stripos($headers, 'SameSite=Lax') !== false, 'Cookie attributes missing');
    if ($path === '/login') {
        $valid = $match[1];
        [$nextStatus, $nextHeaders] = sessionRequest('/login', $valid);
        checkSessionHttp($nextStatus === 200 && preg_match('/^Set-Cookie:\s*PHPSESSID=/mi', $nextHeaders) !== 1, 'Issued session did not persist');
        $urlId = 'urlonly' . bin2hex(random_bytes(16));
        [, $urlHeaders] = sessionRequest('/login?PHPSESSID=' . $urlId);
        checkSessionHttp(preg_match('/^Set-Cookie:\s*PHPSESSID=([^;\r\n]+)/mi', $urlHeaders, $urlMatch) === 1 && $urlMatch[1] !== $urlId, 'URL session ID accepted');
    }
}
echo "PASS unissued session rejection, issued session continuity and cookie-only sessions\n";
