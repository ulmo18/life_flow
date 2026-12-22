<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$mysql = getenv('LIFEFLOW_ROTATION_TEST_MYSQL') === '1';
if ($mysql) {
    require $root . '/config/bootstrap.php';
    $config = require $root . '/config/database.php';
    if (($config['driver'] ?? '') !== 'mysql' || ($config['database'] ?? '') !== getenv('LIFEFLOW_HTTP_TEST_DATABASE')) throw new RuntimeException('Explicit test database name required');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
if (!$mysql) {
    putenv('DB_CONNECTION=sqlite');
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec((string) file_get_contents($root . '/sql/schema.sqlite.sql'));
    (new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
}
function checkRotation(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$users = new App\Models\User();
$email = 'rotation-' . bin2hex(random_bytes(8)) . '@example.invalid';
$users->create($email, password_hash('fixture', PASSWORD_DEFAULT), 'Fixture', true);
$userId = (int) $users->findByEmail($email)['id'];
try {
    $repo = new App\Models\RememberToken();
    $oldSelector = bin2hex(random_bytes(9));
    $collisionSelector = bin2hex(random_bytes(9));
    $nextSelector = bin2hex(random_bytes(9));
    $token = hash('sha256', 'correct');
    $new = hash('sha256', 'replacement');
    checkRotation($repo->create($userId, $oldSelector, $token, '2099-01-01 00:00:00', 0), 'Create token');
    checkRotation(!$repo->deleteIfMatches($oldSelector, hash('sha256', 'wrong')), 'Wrong validator cannot revoke');
    checkRotation(!$repo->consumeAndReplace($userId, 0, $oldSelector, hash('sha256', 'wrong'), '2026-01-01 00:00:00', bin2hex(random_bytes(9)), $new, '2099-01-01 00:00:00'), 'Wrong validator cannot rotate');
    checkRotation($repo->findBySelector($oldSelector) !== null, 'Original survives invalid validator');
    checkRotation($repo->create($userId, $collisionSelector, $new, '2099-01-01 00:00:00', 0), 'Create collision fixture');
    checkRotation(!$repo->consumeAndReplace($userId, 0, $oldSelector, $token, '2026-01-01 00:00:00', $collisionSelector, $new, '2099-01-01 00:00:00'), 'Replacement collision fails');
    checkRotation($repo->findBySelector($oldSelector) !== null, 'Failure rolls back token consumption');
    checkRotation(!$repo->consumeAndReplace($userId, 0, $oldSelector, $token, '2099-01-01 00:00:00', bin2hex(random_bytes(9)), $new, '2100-01-01 00:00:00'), 'Expired token cannot rotate');
    checkRotation($repo->consumeAndReplace($userId, 0, $oldSelector, $token, '2026-01-01 00:00:00', $nextSelector, $new, '2099-01-01 00:00:00'), 'Valid token rotates');
    checkRotation(!$repo->consumeAndReplace($userId, 0, $oldSelector, $token, '2026-01-01 00:00:00', bin2hex(random_bytes(9)), $new, '2099-01-01 00:00:00'), 'Consumed token cannot replay');
    checkRotation($repo->findBySelector($nextSelector) !== null && $repo->findBySelector($oldSelector) === null, 'Replacement persists');
    checkRotation(!$repo->consumeAndReplace($userId, 1, $nextSelector, $new, '2026-01-01 00:00:00', bin2hex(random_bytes(9)), $token, '2099-01-01 00:00:00'), 'Wrong session version rejected');
    checkRotation($repo->findBySelector($nextSelector) !== null, 'Version mismatch rolls back');
    echo 'PASS remember token rotation (' . ($mysql ? 'MySQL' : 'SQLite') . ")\n";
} finally {
    if ($mysql) $users->deactivateById($userId);
}
