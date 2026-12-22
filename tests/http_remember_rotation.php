<?php
declare(strict_types=1);
if (getenv('LIFEFLOW_ROTATION_TEST_MYSQL') !== '1') throw new RuntimeException('Local MySQL test opt-in required');
$root = dirname(__DIR__);
require $root . '/config/bootstrap.php';
set_exception_handler(static function (Throwable $exception): void { fwrite(STDERR, 'FAIL: ' . $exception->getMessage() . "\n"); exit(1); });
$config = require $root . '/config/database.php';
if (($config['driver'] ?? '') !== 'mysql' || ($config['database'] ?? '') !== getenv('LIFEFLOW_HTTP_TEST_DATABASE')) throw new RuntimeException('Explicit test database name required');
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
require $root . '/app/Core/helpers.php';
function rememberCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function rememberCurl(string $path, array $options = []): CurlHandle {
    $curl = curl_init('http://127.0.0.1' . $path);
    curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10]);
    return $curl;
}
function rememberRun(CurlHandle $curl): array {
    $response = curl_exec($curl);
    if (!is_string($response)) throw new RuntimeException('HTTP request failed: ' . curl_error($curl));
    return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), substr($response, 0, (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE)), substr($response, (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE))];
}
$users = new App\Models\User();
$email = 'http-rotation-' . bin2hex(random_bytes(8)) . '@example.invalid';
$password = bin2hex(random_bytes(16));
$users->create($email, password_hash($password, PASSWORD_DEFAULT), 'Fixture', true);
$userId = (int) $users->findByEmail($email)['id'];
$jar = tempnam(sys_get_temp_dir(), 'lf-rotation-');
if ($jar === false) throw new RuntimeException('Cannot create cookie jar');
try {
    $curl = rememberCurl('/login', [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    [, , $html] = rememberRun($curl); curl_close($curl);
    rememberCheck(preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/', $html, $match) === 1, 'Missing login CSRF');
    $curl = rememberCurl('/login', [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['_csrf_token' => $match[1], 'email' => $email, 'password' => $password, 'remember_me' => '1'])]);
    [$status, $headers] = rememberRun($curl); curl_close($curl);
    rememberCheck($status === 302 && preg_match('/^Set-Cookie:\s*lf_remember=([^;\r\n]+)/mi', $headers, $match) === 1, 'Remember cookie not issued');
    $cookie = rawurldecode($match[1]);
    [$selector] = explode(':', $cookie, 2);
    $curl = rememberCurl('/memo', [CURLOPT_HTTPHEADER => ['Cookie: lf_remember=' . $selector . ':incorrect']]);
    [$status] = rememberRun($curl); curl_close($curl);
    rememberCheck($status === 302, 'Invalid validator authenticated');
    $multi = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < 2; $i++) {
        $handles[$i] = rememberCurl('/memo', [CURLOPT_HTTPHEADER => ['Cookie: lf_remember=' . rawurlencode($cookie)]]);
        curl_multi_add_handle($multi, $handles[$i]);
    }
    do {
        do { $result = curl_multi_exec($multi, $active); } while ($result === CURLM_CALL_MULTI_PERFORM);
        if ($active) curl_multi_select($multi, 1.0);
    } while ($active && $result === CURLM_OK);
    $statuses = [];
    $rotatedCookie = '';
    foreach ($handles as $handle) {
        $response = curl_multi_getcontent($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $headers = substr($response, 0, (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE));
        $statuses[] = $status;
        if ($status === 302) rememberCheck(preg_match('/^Set-Cookie:\s*lf_remember=/mi', $headers) !== 1, 'Losing response clears rotated cookie');
        if ($status === 200) {
            rememberCheck(preg_match('/^Set-Cookie:\s*lf_remember=([^;\r\n]+)/mi', $headers, $match) === 1 && rawurldecode($match[1]) !== $cookie, 'Winning response must rotate cookie');
            $rotatedCookie = rawurldecode($match[1]);
        }
        curl_multi_remove_handle($multi, $handle); curl_close($handle);
    }
    curl_multi_close($multi);
    sort($statuses);
    rememberCheck($statuses === [200, 302], 'Concurrent reuse must authenticate exactly once: ' . implode(',', $statuses));
    $curl = rememberCurl('/memo', [CURLOPT_HTTPHEADER => ['Cookie: lf_remember=' . rawurlencode($rotatedCookie)]]);
    [$status] = rememberRun($curl); curl_close($curl);
    rememberCheck($status === 200, 'Rotated cookie must authenticate');
    echo "PASS MySQL HTTP remember-cookie concurrent reuse and invalid validator\n";
} finally {
    $users->deactivateById($userId);
    unlink($jar);
}
