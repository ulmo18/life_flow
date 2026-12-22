<?php
declare(strict_types=1);

// This test writes isolated accounts to the configured local test database.
if (getenv('LIFEFLOW_HTTP_SECURITY_TEST') !== '1' || getenv('LIFEFLOW_HTTP_TEST_DATABASE') === false) {
    fwrite(STDERR, "Set LIFEFLOW_HTTP_SECURITY_TEST=1 and LIFEFLOW_HTTP_TEST_DATABASE to the exact test database name.\n");
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/config/bootstrap.php';
$config = require $root . '/config/database.php';
if (($config['driver'] ?? '') !== 'mysql' || ($config['database'] ?? '') !== getenv('LIFEFLOW_HTTP_TEST_DATABASE')) {
    throw new RuntimeException('Configured database does not match the explicitly named MySQL test database');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
require $root . '/app/Core/helpers.php';
function httpCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function request(string $path, string $jar, ?array $body = null, bool $json = false): array {
    $curl = curl_init('http://127.0.0.1' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 15]);
    if ($body !== null) curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($body)]);
    if ($json) curl_setopt($curl, CURLOPT_HTTPHEADER, ['Accept: application/json']);
    $result = curl_exec($curl);
    if (!is_string($result)) throw new RuntimeException('Local HTTP request failed');
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    return [$status, substr($result, $size)];
}
function csrf(string $html): string {
    if (!preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/', $html, $match)) throw new RuntimeException('CSRF token not found');
    return $match[1];
}
$users = new App\Models\User();
$ids = [];
$jars = [];
try {
    $nonce = bin2hex(random_bytes(8));
    $password = bin2hex(random_bytes(16));
    foreach (['owner', 'other'] as $name) {
        $email = 'http-' . $nonce . '-' . $name . '@example.invalid';
        $users->create($email, password_hash($password, PASSWORD_DEFAULT), $name, true);
        $ids[$name] = (int) $users->findByEmail($email)['id'];
        $jar = tempnam(sys_get_temp_dir(), 'lf-cookie-');
        if ($jar === false) throw new RuntimeException('Cookie jar creation failed');
        $jars[$name] = $jar;
        [$status, $html] = request('/login', $jar);
        httpCheck($status === 200, 'Login page unavailable');
        [$status] = request('/login', $jar, ['_csrf_token' => csrf($html), 'email' => $email, 'password' => $password]);
        httpCheck($status === 302, 'Login failed');
        [$status, $html] = request('/memo', $jar);
        httpCheck($status === 200, 'Authenticated memo page unavailable');
        $tokens[$name] = csrf($html);
    }
    $calendar = new App\Models\CalendarRepository();
    $memoRepo = new App\Models\MemoRepository();
    $date = '2026-11-16';
    $event = $calendar->createActualEvent($ids['owner'], $date, 'private-http-' . $nonce, 'timed', 60, 66, null, null, 'private memo');
    $memo = $memoRepo->create($ids['owner'], 'private-http-' . $nonce);
    httpCheck($event !== null && $memo !== null, 'Fixture creation failed');
    [$status, $html] = request('/calendar?date=' . $date, $jars['other']);
    httpCheck($status === 200 && !str_contains($html, 'private-http-' . $nonce), 'Other user can see event');
    [$status, $html] = request('/memo', $jars['other']);
    httpCheck($status === 200 && !str_contains($html, 'private-http-' . $nonce), 'Other user can see memo');
    [$status, $body] = request('/calendar/event/tag', $jars['other'], ['_csrf_token' => $tokens['other'], 'event_id' => $event, 'calendar_tag_id' => '']);
    httpCheck($status === 422 && (json_decode($body, true)['ok'] ?? true) === false, 'Other user can edit event tag');
    request('/calendar/event/delete', $jars['other'], ['_csrf_token' => $tokens['other'], 'event_id' => $event, 'date' => $date]);
    request('/memo/update', $jars['other'], ['_csrf_token' => $tokens['other'], 'memo_id' => $memo, 'content' => 'changed', 'type' => 'short']);
    request('/memo/delete', $jars['other'], ['_csrf_token' => $tokens['other'], 'memo_id' => $memo, 'type' => 'short']);
    $day = $calendar->findDay($ids['owner'], $date);
    httpCheck(count($calendar->getActualEvents($ids['owner'], (int) $day['id'])) === 1, 'Other user deleted event');
    httpCheck(($memoRepo->listActive($ids['owner'], 'short')[0]['content'] ?? '') === 'private-http-' . $nonce, 'Other user changed memo');
    [$status, $body] = request('/calendar/event/tag', $jars['owner'], ['_csrf_token' => 'invalid', 'event_id' => $event, 'calendar_tag_id' => '']);
    httpCheck($status === 403 && (json_decode($body, true)['ok'] ?? true) === false, 'Invalid CSRF response status ' . $status);
    foreach (['/todo/status', '/routine/toggle', '/retrospect/draft', '/goal', '/plan/block-template/update', '/plan/block-template/enabled', '/plan/block-template/delete', '/tags', '/settings/theme'] as $path) {
        [$status, $body] = request($path, $jars['owner'], ['_csrf_token' => 'invalid'], true);
        httpCheck($status === 403 && (json_decode($body, true)['ok'] ?? true) === false, 'Invalid CSRF response for ' . $path . ': ' . $status);
    }
    request('/calendar/event/delete', $jars['owner'], ['_csrf_token' => $tokens['owner'], 'event_id' => $event, 'date' => $date]);
    httpCheck($calendar->getActualEvents($ids['owner'], (int) $day['id']) === [], 'Owner cannot delete own event');
    echo "PASS MySQL HTTP account isolation and CSRF\n";
} finally {
    foreach ($ids as $id) $users->deactivateById($id);
    foreach ($jars as $jar) @unlink($jar);
}
