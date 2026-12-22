<?php

declare(strict_types=1);

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) require $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
});
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec((string) file_get_contents($root . '/sql/schema.sqlite.sql'));
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
function checkSession(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
session_start();
$users = new App\Models\User();
$users->create('session-a@example.invalid', password_hash('test-password', PASSWORD_DEFAULT), 'A', true);
$users->create('session-b@example.invalid', password_hash('test-password', PASSWORD_DEFAULT), 'B', true);
$user = $users->findByEmail('session-a@example.invalid');
$other = $users->findByEmail('session-b@example.invalid');
$tokens = new App\Models\RememberToken();
$tokens->create((int) $user['id'], 'selector-a', hash('sha256', 'validator'), '2099-01-01 00:00:00', 0);
$tokens->create((int) $user['id'], 'selector-b', hash('sha256', 'validator'), '2099-01-01 00:00:00', 0);
$tokens->create((int) $other['id'], 'selector-other', hash('sha256', 'validator'), '2099-01-01 00:00:00', 0);
$service = new App\Services\AuthSessionService();
$_SESSION = ['user_id' => (int) $user['id'], 'session_version' => 0];
checkSession($service->validate(), 'Active session must remain valid.');
checkSession($users->deactivateById((int) $user['id']), 'Deactivation succeeds.');
checkSession($tokens->findBySelector('selector-a') === null && $tokens->findBySelector('selector-b') === null, 'All remembered sessions must be revoked.');
checkSession($tokens->findBySelector('selector-other') !== null, 'Other users must be unaffected.');
checkSession(!$tokens->create((int) $user['id'], 'selector-disabled', hash('sha256', 'validator'), '2099-01-01 00:00:00', 1), 'A disabled account cannot issue a remember token.');
checkSession(!$service->validate() && !isset($_SESSION['user_id']), 'Other session must be invalidated.');
$_SESSION = ['user_id' => (int) $other['id'], 'session_version' => 0];
checkSession($service->validate(), 'Another user session must remain valid.');
$db->prepare('UPDATE user SET is_active = 1 WHERE id = ?')->execute([(int) $user['id']]);
checkSession(!$tokens->create((int) $user['id'], 'selector-stale', hash('sha256', 'validator'), '2099-01-01 00:00:00', 0), 'A stale login cannot issue a new remember token after deactivation.');
$_SESSION = ['user_id' => (int) $user['id'], 'session_version' => 0];
checkSession(!$service->validate(), 'Old sessions must remain invalid after reactivation.');
$_SESSION = ['user_id' => (int) $user['id'], 'session_version' => 1];
checkSession($service->validate(), 'New session remains valid after reactivation.');
$_SESSION = ['user_id' => (int) $other['id']];
checkSession(!$service->validate(), 'Legacy sessions without a version must fail closed.');
$_SESSION = ['user_id' => 999999, 'session_version' => 0];
checkSession(!$service->validate(), 'Deleted users must be rejected.');
$db->exec("CREATE TRIGGER reject_token_revoke BEFORE DELETE ON remember_tokens BEGIN SELECT RAISE(ABORT, 'test failure'); END");
checkSession(!$users->deactivateById((int) $other['id']), 'Token revocation failure must fail deactivation.');
$otherState = $users->sessionState((int) $other['id']);
checkSession((int) $otherState['is_active'] === 1 && (int) $otherState['session_version'] === 0, 'Failed deactivation must roll back account changes.');
checkSession($tokens->findBySelector('selector-other') !== null, 'Failed deactivation must preserve remembered tokens.');
$legacy = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$legacy->exec('CREATE TABLE user (id INTEGER PRIMARY KEY, is_active INTEGER NOT NULL); INSERT INTO user VALUES (1, 1)');
$upgrade = new ReflectionMethod(App\Core\Database::class, 'ensureSqliteUserSessionVersion');
$upgrade->invoke(null, $legacy);
$upgrade->invoke(null, $legacy);
checkSession((int) $legacy->query('SELECT session_version FROM user WHERE id = 1')->fetchColumn() === 0, 'Legacy SQLite users upgrade without losing data; repeated bootstrap is safe.');
echo "PASS session invalidation, remembered tokens, reactivation and account isolation\n";
