<?php
declare(strict_types=1);

$root = dirname(__DIR__);
if (($argv[1] ?? '') === 'uncaught') {
    require $root . '/config/bootstrap.php';
    ini_set('error_log', $argv[2]);
    throw new RuntimeException('private-uncaught-content-627');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
require $root . '/app/Core/helpers.php';
putenv('DB_CONNECTION=sqlite');
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec((string) file_get_contents($root . '/sql/schema.sqlite.sql'));
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
$user = new App\Models\User();
$user->create('redaction@example.invalid', password_hash('fixture', PASSWORD_DEFAULT), 'Fixture', true);
$userId = (int) $user->findByEmail('redaction@example.invalid')['id'];
$log = tempnam(sys_get_temp_dir(), 'lf-redact-');
if ($log === false) throw new RuntimeException('Could not create test log');
try {
    ini_set('log_errors', '1');
    ini_set('error_log', $log);
    $db->exec("CREATE TRIGGER test_redaction BEFORE INSERT ON calendar_events BEGIN SELECT RAISE(ABORT, 'private-schedule-content-627'); END");
    $event = (new App\Models\CalendarRepository())->createActualEvent($userId, '2026-11-16', 'test', 'timed', 60, 66, null, null, '');
    $logged = (string) file_get_contents($log);
    if ($event !== null || str_contains($logged, 'private-schedule-content-627') || !str_contains($logged, 'database error')) throw new RuntimeException('Caught database error was not safely logged');
    file_put_contents($log, '');
    $process = proc_open([PHP_BINARY, __FILE__, 'uncaught', $log], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not run exception test');
    $response = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    proc_close($process);
    $logged = (string) file_get_contents($log);
    if (str_contains($response . $stderr . $logged, 'private-uncaught-content-627') || !str_contains($logged, '[application] uncaught exception') || trim($response) === '') throw new RuntimeException('Uncaught exception was not safely handled');
    echo "PASS caught database and uncaught exception redaction\n";
} finally {
    @unlink($log);
}
