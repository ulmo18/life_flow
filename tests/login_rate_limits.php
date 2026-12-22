<?php

declare(strict_types=1);

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec((string) file_get_contents($root . '/sql/migration.login_rate_limits.sqlite.sql'));
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
function checkLimit(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$limiter = new App\Services\LoginRateLimitService();
$time = 100000;
for ($i = 0; $i < 5; $i++) checkLimit($limiter->allowAttempt('Case@example.invalid', '192.0.2.1', $time), 'First five pair attempts allowed.');
checkLimit(!$limiter->allowAttempt('case@example.invalid', '192.0.2.1', $time), 'Sixth pair attempt blocked regardless of email case.');
checkLimit($limiter->allowAttempt('case@example.invalid', '192.0.2.1', $time + 900), 'Window expires after 15 minutes.');
$limiter->clearSuccessfulLogin('case@example.invalid', '192.0.2.1');
checkLimit($limiter->allowAttempt('case@example.invalid', '192.0.2.1', $time + 901), 'Successful login clears account and pair buckets.');
$ipKey = hash('sha256', 'ip:192.0.2.1');
$stmt = $db->prepare('SELECT attempt_count FROM login_rate_limits WHERE bucket_key=?');
$stmt->execute([$ipKey]);
checkLimit((int) $stmt->fetchColumn() === 2, 'Successful login does not reset the IP bucket.');
for ($i = 1; $i <= 10; $i++) checkLimit($limiter->allowAttempt('distributed@example.invalid', '198.51.100.' . $i, $time), 'Distributed account attempts up to limit allowed.');
checkLimit(!$limiter->allowAttempt('distributed@example.invalid', '198.51.100.11', $time), 'Account limit spans addresses.');
for ($i = 0; $i < 100; $i++) checkLimit($limiter->allowAttempt('user' . $i . '@example.invalid', '203.0.113.1', $time), 'First 100 address attempts allowed.');
checkLimit(!$limiter->allowAttempt('another@example.invalid', '203.0.113.1', $time), 'Address limit spans accounts.');
checkLimit((int) $db->query("SELECT COUNT(*) FROM login_rate_limits WHERE bucket_key LIKE '%example%'")->fetchColumn() === 0, 'Raw email addresses are not stored.');
$db->exec((string) file_get_contents($root . '/sql/migration.login_rate_limits.sqlite.sql'));
checkLimit((int) $db->query('SELECT COUNT(*) FROM login_rate_limits')->fetchColumn() > 0, 'Repeated migration preserves existing rate-limit state.');
$broken = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $broken);
$failedClosed = false;
try { (new App\Services\LoginRateLimitService())->allowAttempt('missing@example.invalid', '192.0.2.1', $time); }
catch (PDOException $exception) { $failedClosed = true; }
checkLimit($failedClosed, 'Unavailable rate-limit storage must not allow a login attempt.');
echo "PASS login rate limits, expiry, reset and account/address isolation\n";
